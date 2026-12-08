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
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\MessageCatalogue;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Lexer;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Source;
use Twig\Token;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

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

    public function testResolvesRendererCallablesWithoutExecutingThem(): void
    {
        $container = self::getContainer();
        // Build the extraction services first to exercise their dependency on the renderer.
        self::assertInstanceOf(MailThemeExtractor::class, $container->get('prestashop.translation.extractor.mail_theme'));
        /** @var Environment $sharedTwig */
        $sharedTwig = $container->get('twig');
        $calls = 0;
        $sharedTwig->addFunction(new TwigFunction('mail_extraction_function', static function () use (&$calls): string {
            ++$calls;

            return 'renderer';
        }));
        $sharedTwig->addFilter(new TwigFilter('mail_extraction_filter', static function (string $value) use (&$calls): string {
            ++$calls;

            return $value . ' filter';
        }));
        $sharedTwig->addTest(new TwigTest('mail_extraction_test', static function (string $value) use (&$calls): bool {
            ++$calls;

            return 'renderer filter' === $value;
        }));

        $directory = sys_get_temp_dir() . '/ps-mail-callables-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mirror($this->fixtures . '/themes', $directory);
        $this->fixtureLoader->prependPath($directory, 'MailThemes');
        try {
            $filesystem->dumpFile($directory . '/custom/core/callbacks.html.twig', <<<'TWIG'
{{ mail_extraction_function()|mail_extraction_filter is mail_extraction_test }}
{{ path('admin_mail_theme_index') }}
{{ asset('test.css') }}
{{ 'Renderer callable wording'|trans({}, 'Emails.Body') }}
{% include '@MailThemes/custom/components/callbacks.html.twig' %}
TWIG
            );
            $filesystem->dumpFile($directory . '/custom/components/callbacks.html.twig', "{{ 'Renderer dependency wording'|trans({}, 'Emails.Body') }}\n");

            /** @var Environment $twig */
            $twig = $container->get('prestashop.translation.extractor.mail_theme.twig');
            self::assertSame($sharedTwig->getFunction('mail_extraction_function'), $twig->getFunction('mail_extraction_function'));
            self::assertSame($sharedTwig->getFilter('mail_extraction_filter'), $twig->getFilter('mail_extraction_filter'));
            self::assertSame($sharedTwig->getTest('mail_extraction_test'), $twig->getTest('mail_extraction_test'));
            self::assertNotSame($sharedTwig->getFilter('trans'), $twig->getFilter('trans'));
            self::assertNotNull($sharedTwig->getTokenParser('form_theme'));
            self::assertNull($twig->getTokenParser('form_theme'));

            $catalogue = $this->createExtractor(true, $directory)->extract('fr-FR');
            self::assertTrue($catalogue->defines('Renderer callable wording', 'Emails.Body'));
            self::assertTrue($catalogue->defines('Renderer dependency wording', 'Emails.Body'));
            self::assertSame('Custom theme comment', $catalogue->getMetadata('Custom theme commented wording', 'Emails.Body')['comment']);
            self::assertSame('Module theme comment', $catalogue->getMetadata('Module theme commented wording', 'Emails.Body')['comment']);
            self::assertSame(0, $calls);
            self::assertSame('yes', $sharedTwig->createTemplate('{% if mail_extraction_function()|mail_extraction_filter is mail_extraction_test %}yes{% endif %}')->render());
            self::assertSame(3, $calls);
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testExtractionServicesKeepIndependentParsingState(): void
    {
        $container = self::getContainer();
        $first = $container->get('prestashop.translation.extractor.mail_theme.twig');
        $second = $container->get('prestashop.translation.extractor.mail_theme.twig');
        $renderer = $container->get('twig');
        self::assertInstanceOf(Environment::class, $first);
        self::assertInstanceOf(Environment::class, $second);
        self::assertInstanceOf(Environment::class, $renderer);
        self::assertNotSame($first, $second);
        self::assertNotSame($renderer, $first);
        self::assertNotSame($first->getExtension(TranslationExtension::class), $second->getExtension(TranslationExtension::class));
        self::assertNotSame($renderer->getExtension(TranslationExtension::class), $first->getExtension(TranslationExtension::class));
        self::assertNotSame(
            $container->get('prestashop.translation.extractor.mail_theme.twig_extractor'),
            $container->get('prestashop.translation.extractor.mail_theme.twig_extractor')
        );
    }

    /**
     * @dataProvider getUnsupportedSyntax
     */
    public function testUnknownDefinitionsStillFailWithoutBlockingValidResources(string $syntax): void
    {
        $directory = sys_get_temp_dir() . '/ps-mail-unknown-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        $this->fixtureLoader->addPath($directory, 'UnsupportedMailSyntax');
        try {
            $filesystem->dumpFile($directory . '/valid.twig', "{{ 'Valid wording'|trans({}, 'Emails.Body') }}");
            $filesystem->dumpFile($directory . '/invalid.twig', $syntax);
            $container = self::getContainer();
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('warning')->with(
                'Cannot resolve a Twig template for translation extraction.',
                self::callback(static fn (array $context): bool => $context['exception'] instanceof SyntaxError)
            );
            $resolver = new TwigTemplateResourcesResolver($container->get('prestashop.translation.extractor.mail_theme.twig'), $logger);
            self::assertSame([realpath($directory . '/valid.twig')], $resolver->resolve([
                '@UnsupportedMailSyntax/valid.twig', '@UnsupportedMailSyntax/invalid.twig',
            ]));
            self::assertSame([], $resolver->resolve(['@UnsupportedMailSyntax/invalid.twig']));

            /** @var TwigExtractor $extractor */
            $extractor = $container->get('prestashop.translation.extractor.mail_theme.twig_extractor');
            $this->expectException(SyntaxError::class);
            $extractor->extract($directory . '/invalid.twig', new MessageCatalogue('fr-FR'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getUnsupportedSyntax(): iterable
    {
        yield 'function' => ['{{ mail_extraction_unknown_function() }}'];
        yield 'filter' => ["{{ 'value'|mail_extraction_unknown_filter }}"];
        yield 'test' => ["{{ 'value' is mail_extraction_unknown_test }}"];
        yield 'renderer tag' => ["{% form_theme form 'form.html.twig' %}"];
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
