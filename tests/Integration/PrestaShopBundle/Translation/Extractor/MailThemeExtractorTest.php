<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Translation\Extractor;

use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\FolderThemeCatalog;
use PrestaShop\PrestaShop\Core\MailTemplate\FolderThemeScanner;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCatalogInterface;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\ExtraPropertyTranslationExtractor;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\MailThemeExtractor;
use PrestaShop\PrestaShop\Core\Translation\Storage\Extractor\TwigTemplateResourcesResolver;
use PrestaShop\PrestaShop\Core\Translation\Storage\Loader\DatabaseTranslationLoader;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\CoreCatalogueLayersProvider;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Definition\CoreDomainProviderDefinition;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\Definition\MailsBodyProviderDefinition;
use PrestaShop\TranslationToolsBundle\Translation\Extractor\TwigExtractor;
use PrestaShop\TranslationToolsBundle\Twig\Extension\TranslationExtension;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\MessageCatalogue;
use Twig\Environment;
use Twig\Lexer;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Source;
use Twig\Token;

final class MailThemeExtractorTest extends KernelTestCase
{
    private string $fixtures;
    private FilesystemLoader $fixtureLoader;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->fixtures = dirname(__DIR__, 4) . '/Resources/mail_themes/translation_extraction';
        $this->fixtureLoader = new FilesystemLoader();
        $this->fixtureLoader->addPath($this->fixtures . '/themes', 'MailThemes');
        $this->fixtureLoader->addPath($this->fixtures . '/modules', 'Modules');
        $loader = self::getContainer()->get('twig.loader');
        if ($loader instanceof ChainLoader) {
            $loader->addLoader($this->fixtureLoader);
        } else {
            self::assertInstanceOf(FilesystemLoader::class, $loader);
            $loader->addPath($this->fixtures . '/themes', 'MailThemes');
            $loader->addPath($this->fixtures . '/modules', 'Modules');
            $this->fixtureLoader = $loader;
        }
    }

    public function testExtractsThemesComponentsAndIndependentComments(): void
    {
        $extractor = $this->createExtractor();
        $catalogue = $extractor->extract('fr-FR');
        foreach ([
            'Mail theme new wording', 'Mail theme existing wording', 'Mail theme text wording',
            'Mail theme component wording', 'Custom theme commented wording', 'Module theme commented wording',
        ] as $wording) {
            self::assertTrue($catalogue->defines($wording, 'Emails.Body'), $wording);
        }
        self::assertTrue($catalogue->defines('Mail theme custom wording', 'Emails.Body.Custom'));
        self::assertSame('Custom theme comment', $catalogue->getMetadata('Custom theme commented wording', 'Emails.Body')['comment']);
        self::assertSame('Module theme comment', $catalogue->getMetadata('Module theme commented wording', 'Emails.Body')['comment']);

        $catalogue->set('Injected wording', 'Injected', 'Emails.Body');
        $catalogue->setMetadata('Custom theme commented wording', ['comment' => 'Changed'], 'Emails.Body');
        $second = $extractor->extract('it-IT');
        self::assertSame('it-IT', $second->getLocale());
        self::assertFalse($second->defines('Injected wording', 'Emails.Body'));
        self::assertSame('Custom theme comment', $second->getMetadata('Custom theme commented wording', 'Emails.Body')['comment']);
    }

    public function testExtractionDoesNotChangeTheSharedLexerOrVisitor(): void
    {
        /** @var Environment $sharedTwig */
        $sharedTwig = self::getContainer()->get('twig');
        $sharedTwig->setLexer(new Lexer($sharedTwig, ['tag_variable' => ['[[', ']]']]));
        $visitor = $sharedTwig->getExtension(TranslationExtension::class)->getTranslationNodeVisitor();
        $visitor->enable();
        try {
            $sharedTwig->parse($sharedTwig->tokenize(new Source("[[ 'Shared wording'|trans({}, 'Emails.Body') ]]", 'shared.twig')));
            $messages = $visitor->getMessages();
            self::assertNotEmpty($messages);
            $this->createExtractor()->extract('fr-FR');
            self::assertSame($messages, $visitor->getMessages());
            self::assertSame(Token::VAR_START_TYPE, $sharedTwig->tokenize(new Source('[[ 1 ]]', 'shared.twig'))->getCurrent()->getType());
        } finally {
            $visitor->disable();
        }
    }

    public function testANewInstanceDiscoversAddedTemplates(): void
    {
        $directory = sys_get_temp_dir() . '/ps-mail-extractor-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mirror($this->fixtures . '/themes', $directory);
        $this->fixtureLoader->prependPath($directory, 'MailThemes');
        try {
            $extractor = $this->createExtractor(true, $directory);
            self::assertFalse($extractor->extract('fr-FR')->defines('Added wording', 'Emails.Body'));
            $filesystem->dumpFile($directory . '/custom/core/added.html.twig', "{{ 'Added wording'|trans({}, 'Emails.Body') }}\n");
            $filesystem->dumpFile($directory . '/custom/core/message.txt.twig', "{{ 'Modified wording'|trans({}, 'Emails.Body') }}\n");
            self::assertFalse($extractor->extract('fr-FR')->defines('Added wording', 'Emails.Body'));
            self::assertTrue($extractor->extract('fr-FR')->defines('Mail theme text wording', 'Emails.Body'));
            $freshCatalogue = $this->createExtractor(true, $directory)->extract('fr-FR');
            self::assertTrue($freshCatalogue->defines('Added wording', 'Emails.Body'));
            self::assertTrue($freshCatalogue->defines('Modified wording', 'Emails.Body'));
            self::assertFalse($freshCatalogue->defines('Mail theme text wording', 'Emails.Body'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @dataProvider getDomains
     */
    public function testProviderFiltersDomainsBeforeExtraction(string $domain, bool $body, bool $custom): void
    {
        $definition = new CoreDomainProviderDefinition($domain);
        $databaseLoader = $this->createMock(DatabaseTranslationLoader::class);
        $extraProperties = $this->createMock(ExtraPropertyTranslationExtractor::class);
        $extraProperties->method('extract')->willReturn(new MessageCatalogue('fr-FR'));
        $provider = new CoreCatalogueLayersProvider(
            $databaseLoader,
            $this->fixtures . '/translations',
            $definition->getFilenameFilters(),
            $definition->getTranslationDomains(),
            $extraProperties,
            $this->createExtractor($body || $custom),
            $domain,
        );

        $catalogue = $provider->getDefaultCatalogue('fr-FR');
        self::assertSame($body, $catalogue->defines('Mail theme new wording', 'EmailsBody'));
        self::assertSame($custom, $catalogue->defines('Mail theme custom wording', 'EmailsBodyCustom'));
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function getDomains(): iterable
    {
        yield 'body and descendants' => ['EmailsBody', true, true];
        yield 'subdomain' => ['EmailsBodyCustom', false, true];
        yield 'ancestor' => ['Emails', true, true];
        yield 'back office' => ['AdminGlobal', false, false];
        yield 'subjects' => ['EmailsSubject', false, false];
        yield 'unrelated prefix' => ['AdminEmailsBody', false, false];
    }

    public function testPreservesDictionaryAndTranslatedLayersAndOldConstructor(): void
    {
        $definition = new MailsBodyProviderDefinition();
        $databaseLoader = $this->createMock(DatabaseTranslationLoader::class);
        $databaseLoader->expects(self::once())->method('load')->with('fr-FR', 'EmailsBody*', null)
            ->willReturn(new MessageCatalogue('fr-FR', ['EmailsBody' => ['Mail theme existing wording' => 'Personnalisation']]));
        $extraProperties = $this->createMock(ExtraPropertyTranslationExtractor::class);
        $extraProperties->method('extract')->willReturn(new MessageCatalogue('fr-FR'));
        $arguments = [
            $databaseLoader, $this->fixtures . '/translations', $definition->getFilenameFilters(),
            $definition->getTranslationDomains(), $extraProperties,
        ];
        $legacy = new CoreCatalogueLayersProvider(...$arguments);
        self::assertFalse($legacy->getDefaultCatalogue('fr-FR')->defines('Mail theme new wording', 'EmailsBody'));

        $provider = new CoreCatalogueLayersProvider(...[...$arguments, $this->createExtractor()]);
        $default = $provider->getDefaultCatalogue('fr-FR');
        self::assertSame('', $default->get('Mail theme existing wording', 'EmailsBody'));
        self::assertTrue($default->defines('Mail theme dictionary-only wording', 'EmailsBody'));
        self::assertTrue($default->defines('Mail theme new wording', 'EmailsBody'));
        self::assertSame('Traduction du fichier', $provider->getFileTranslatedCatalogue('fr-FR')->get('Mail theme existing wording', 'EmailsBody'));
        self::assertSame('Personnalisation', $provider->getUserTranslatedCatalogue('fr-FR')->get('Mail theme existing wording', 'EmailsBody'));
    }

    /**
     * A real catalogue exercises the module hook; service prototypes supply fresh parsing state.
     */
    private function createExtractor(bool $expectScan = true, ?string $themesDirectory = null): MailThemeExtractor
    {
        $scanner = new FolderThemeScanner($this->fixtures . '/modules/');
        $moduleTheme = $scanner->scan($this->fixtures . '/modules/translation_module/themes/module_theme');
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects($expectScan ? self::once() : self::never())->method('dispatchWithParameters')
            ->with(ThemeCatalogInterface::LIST_MAIL_THEMES_HOOK, self::isType('array'))
            ->willReturnCallback(static function (string $name, array $parameters) use ($moduleTheme): void {
                $parameters['mailThemes'][] = $moduleTheme;
            });
        $container = self::getContainer();

        return new MailThemeExtractor(
            new FolderThemeCatalog($themesDirectory ?? $this->fixtures . '/themes', $scanner, $dispatcher),
            new TwigTemplateResourcesResolver($container->get('prestashop.translation.extractor.mail_theme.twig'), new NullLogger()),
            static fn (): TwigExtractor => $container->get('prestashop.translation.extractor.mail_theme.twig_extractor'),
            new NullLogger(),
        );
    }
}
