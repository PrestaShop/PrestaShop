<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Translation\Storage\Extractor;

use Error;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\FolderThemeCatalog;
use PrestaShop\PrestaShop\Core\MailTemplate\FolderThemeScanner;
use PrestaShop\PrestaShop\Core\MailTemplate\Layout\LayoutCollection;
use PrestaShop\PrestaShop\Core\MailTemplate\Layout\LayoutInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCatalogInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCollection;
use PrestaShop\PrestaShop\Core\MailTemplate\ThemeInterface;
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
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\MessageCatalogue;
use Throwable;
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
        $this->fixtures = dirname(__DIR__, 5) . '/Resources/mail_themes/translation_extraction';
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
        self::assertTrue($catalogue->defines('Mail theme shop wording', 'Shop.Theme.Customeraccount'));
        self::assertTrue($catalogue->defines('Mail theme module wording', 'Modules.Translationmodule.Shop'));
        self::assertTrue($catalogue->defines('Mail theme subject wording', 'Emails.Subject'));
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

    public function testDedicatedDefinitionsTakePrecedenceOverRendererDefinitions(): void
    {
        $container = self::getContainer();
        /** @var Environment $renderer */
        $renderer = $container->get('twig');
        /** @var Environment $twig */
        $twig = $container->get('prestashop.translation.extractor.mail_theme.twig');
        $calls = 0;
        $callable = static function () use (&$calls): bool {
            ++$calls;

            return true;
        };
        $function = new TwigFunction('mail_precedence', $callable);
        $filter = new TwigFilter('mail_precedence', $callable);
        $test = new TwigTest('mail_precedence', $callable);
        $renderer->addFunction(clone $function);
        $renderer->addFilter(clone $filter);
        $renderer->addTest(clone $test);
        $twig->addFunction($function);
        $twig->addFilter($filter);
        $twig->addTest($test);

        self::assertSame($function, $twig->getFunction('mail_precedence'));
        self::assertSame($filter, $twig->getFilter('mail_precedence'));
        self::assertSame($test, $twig->getTest('mail_precedence'));
        $twig->parse($twig->tokenize(new Source('{{ mail_precedence()|mail_precedence is mail_precedence }}', 'precedence.twig')));
        self::assertSame(0, $calls);
    }

    /**
     * @dataProvider getRendererCallableSources
     */
    public function testResolvesWildcardAndUndefinedRendererCallablesWithoutExecutingThem(bool $wildcard): void
    {
        $container = self::getContainer();
        /** @var Environment $renderer */
        $renderer = $container->get('twig');
        $calls = [];
        $function = new TwigFunction($wildcard ? 'mail_extraction_*' : 'mail_extraction_function', static function (string ...$arguments) use (&$calls): string {
            $calls[] = $arguments;

            return 'renderer';
        });
        $filter = new TwigFilter($wildcard ? 'mail_extraction_*' : 'mail_extraction_filter', static function (string ...$arguments) use (&$calls): string {
            $calls[] = $arguments;

            return 'filtered';
        });
        $test = new TwigTest($wildcard ? 'mail_extraction_*' : 'mail_extraction_test', static function (string ...$arguments) use (&$calls): bool {
            $calls[] = $arguments;

            return true;
        });
        if ($wildcard) {
            $renderer->addFunction($function);
            $renderer->addFilter($filter);
            $renderer->addTest($test);
        } else {
            $renderer->registerUndefinedFunctionCallback(static fn (string $name): TwigFunction|false => 'mail_extraction_function' === $name ? $function : false);
            $renderer->registerUndefinedFilterCallback(static fn (string $name): TwigFilter|false => 'mail_extraction_filter' === $name ? $filter : false);
            $renderer->registerUndefinedTestCallback(static fn (string $name): TwigTest|false => 'mail_extraction_test' === $name ? $test : false);
        }

        $directory = sys_get_temp_dir() . '/ps-mail-renderer-callables-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        $this->fixtureLoader->addPath($directory, 'RendererCallables');
        try {
            $filesystem->dumpFile($directory . '/callables.twig', <<<'TWIG'
{{ mail_extraction_function()|mail_extraction_filter is mail_extraction_test }}
{{ 'Renderer resolved wording'|trans({}, 'Emails.Body') }}
TWIG
            );
            /** @var TwigTemplateResourcesResolver $resolver */
            $resolver = $container->get('prestashop.translation.extractor.twig_template_resources_resolver');
            self::assertSame([realpath($directory . '/callables.twig')], $resolver->resolve(['@RendererCallables/callables.twig']));
            /** @var TwigExtractor $extractor */
            $extractor = $container->get('prestashop.translation.extractor.mail_theme.twig_extractor');
            $catalogue = new MessageCatalogue('fr-FR');
            $extractor->extract($directory . '/callables.twig', $catalogue);
            self::assertTrue($catalogue->defines('Renderer resolved wording', 'Emails.Body'));
            self::assertSame([], $calls);
            $template = $renderer->createTemplate(
                '{% if mail_extraction_function()|mail_extraction_filter is mail_extraction_test %}yes{% endif %}',
                $wildcard ? 'mail-wildcard-callables' : 'mail-undefined-callables'
            );
            self::assertSame('yes', $template->render());
            self::assertSame($wildcard ? [['function'], ['filter', 'renderer'], ['test', 'filtered']] : [[], ['renderer'], ['filtered']], $calls);
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function getRendererCallableSources(): iterable
    {
        yield 'wildcard definitions' => [true];
        yield 'undefined callbacks' => [false];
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
    public function testProviderFiltersDomainsBeforeExtraction(string $domain, bool $body, bool $custom, bool $subject, bool $expectScan): void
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
            $this->createExtractor($expectScan),
            $domain,
        );

        $catalogue = $provider->getDefaultCatalogue('fr-FR');
        self::assertSame($body, $catalogue->defines('Mail theme new wording', 'EmailsBody'));
        self::assertSame($custom, $catalogue->defines('Mail theme custom wording', 'EmailsBodyCustom'));
        self::assertSame($subject, $catalogue->defines('Mail theme subject wording', 'EmailsSubject'));
        self::assertFalse($catalogue->defines('Mail theme shop wording', 'ShopThemeCustomeraccount'));
        self::assertFalse($catalogue->defines('Mail theme module wording', 'ModulesTranslationmoduleShop'));
    }

    /**
     * @return iterable<string, array{string, bool, bool, bool, bool}>
     */
    public static function getDomains(): iterable
    {
        yield 'body and descendants' => ['EmailsBody', true, true, false, true];
        yield 'subdomain' => ['EmailsBodyCustom', false, true, false, true];
        yield 'ancestor' => ['Emails', true, true, true, true];
        yield 'back office' => ['AdminGlobal', false, false, false, false];
        yield 'shop' => ['ShopThemeCustomeraccount', false, false, false, false];
        yield 'module' => ['ModulesTranslationmoduleShop', false, false, false, false];
        yield 'subjects' => ['EmailsSubject', false, false, false, false];
        yield 'unrelated prefix' => ['AdminEmailsBody', false, false, false, false];
        yield 'numeric suffix' => ['EmailsBody1', false, false, false, false];
        yield 'underscore suffix' => ['EmailsBody_Foo', false, false, false, false];
        yield 'numeric suffix after a letter' => ['EmailsBodyCustom1', false, false, false, true];
        yield 'underscore suffix after a letter' => ['EmailsBodyCustom_Foo', false, false, false, true];
        yield 'dot after the prefix' => ['EmailsBody.Custom', false, false, false, true];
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
     * @dataProvider getDiscoveryFailures
     */
    public function testThemeDiscoveryFailuresPreserveExistingTranslationsAndAllowRetry(Throwable $failure): void
    {
        $attempts = 0;
        $dispatcher = $this->createMock(HookDispatcherInterface::class);
        $dispatcher->expects(self::exactly(2))->method('dispatchWithParameters')
            ->with(ThemeCatalogInterface::LIST_MAIL_THEMES_HOOK, self::isType('array'))
            ->willReturnCallback(static function () use (&$attempts, $failure): void {
                if (1 === ++$attempts) {
                    throw $failure;
                }
            });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'Cannot discover mail themes and layouts for translation extraction.',
            ['exception' => $failure]
        );
        $container = self::getContainer();
        $extractor = new MailThemeExtractor(
            new FolderThemeCatalog($this->fixtures . '/themes', new FolderThemeScanner($this->fixtures . '/modules/'), $dispatcher),
            new TwigTemplateResourcesResolver($container->get('prestashop.translation.extractor.mail_theme.twig'), new NullLogger()),
            static fn (): TwigExtractor => $container->get('prestashop.translation.extractor.mail_theme.twig_extractor'),
            $logger,
        );
        $definition = new MailsBodyProviderDefinition();
        $databaseLoader = $this->createMock(DatabaseTranslationLoader::class);
        $databaseLoader->expects(self::once())->method('load')->with('fr-FR', 'EmailsBody*', null)
            ->willReturn(new MessageCatalogue('fr-FR', ['EmailsBody' => ['Mail theme existing wording' => 'Personnalisation']]));
        $extraProperties = $this->createMock(ExtraPropertyTranslationExtractor::class);
        $extraProperties->method('extract')->willReturn(new MessageCatalogue('fr-FR'));
        $provider = new CoreCatalogueLayersProvider(
            $databaseLoader,
            $this->fixtures . '/translations',
            $definition->getFilenameFilters(),
            $definition->getTranslationDomains(),
            $extraProperties,
            $extractor,
        );

        $default = $provider->getDefaultCatalogue('fr-FR');
        self::assertSame('', $default->get('Mail theme existing wording', 'EmailsBody'));
        self::assertTrue($default->defines('Mail theme dictionary-only wording', 'EmailsBody'));
        self::assertFalse($default->defines('Mail theme new wording', 'EmailsBody'));
        self::assertSame('Traduction du fichier', $provider->getFileTranslatedCatalogue('fr-FR')->get('Mail theme existing wording', 'EmailsBody'));
        self::assertSame('Personnalisation', $provider->getUserTranslatedCatalogue('fr-FR')->get('Mail theme existing wording', 'EmailsBody'));

        $recovered = $provider->getDefaultCatalogue('fr-FR');
        self::assertTrue($recovered->defines('Mail theme new wording', 'EmailsBody'));
        self::assertSame('', $recovered->get('Mail theme existing wording', 'EmailsBody'));
        self::assertTrue($extractor->extract('it-IT')->defines('Mail theme new wording', 'Emails.Body'));
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function getDiscoveryFailures(): iterable
    {
        yield 'module exception' => [new RuntimeException('Module theme discovery failed.')];
        yield 'module error' => [new Error('Module theme discovery failed.')];
    }

    /**
     * @dataProvider getFailingLayoutMethods
     */
    public function testLayoutDiscoveryFailuresDiscardPartialResultsAndAllowRetry(string $method): void
    {
        $failure = new RuntimeException('Module layout discovery failed.');
        $failingTheme = $this->createMock(ThemeInterface::class);
        if ('getLayouts' === $method) {
            $failingTheme->method($method)->willThrowException($failure);
        } else {
            $layout = $this->createMock(LayoutInterface::class);
            $layout->method($method)->willThrowException($failure);
            $failingTheme->method('getLayouts')->willReturn(new LayoutCollection([$layout]));
        }
        $scanner = new FolderThemeScanner($this->fixtures . '/modules/');
        $validTheme = $scanner->scan($this->fixtures . '/themes/custom');
        $catalog = $this->createMock(ThemeCatalogInterface::class);
        $catalog->expects(self::exactly(2))->method('listThemes')->willReturnOnConsecutiveCalls(
            new ThemeCollection([$validTheme, $failingTheme]),
            new ThemeCollection([$validTheme])
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'Cannot discover mail themes and layouts for translation extraction.',
            ['exception' => $failure]
        );
        $container = self::getContainer();
        $extractor = new MailThemeExtractor(
            $catalog,
            new TwigTemplateResourcesResolver($container->get('prestashop.translation.extractor.mail_theme.twig'), new NullLogger()),
            static fn (): TwigExtractor => $container->get('prestashop.translation.extractor.mail_theme.twig_extractor'),
            $logger,
        );

        $failed = $extractor->extract('fr-FR');
        self::assertSame('fr-FR', $failed->getLocale());
        self::assertSame([], $failed->all());
        $recovered = $extractor->extract('it-IT');
        self::assertSame('it-IT', $recovered->getLocale());
        self::assertTrue($recovered->defines('Mail theme new wording', 'Emails.Body'));
        self::assertTrue($extractor->extract('fr-FR')->defines('Mail theme new wording', 'Emails.Body'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getFailingLayoutMethods(): iterable
    {
        yield 'layout collection' => ['getLayouts'];
        yield 'HTML path' => ['getHtmlPath'];
        yield 'text path' => ['getTxtPath'];
    }

    public function testSuccessfulEmptyDiscoveryIsMemoized(): void
    {
        $catalog = $this->createMock(ThemeCatalogInterface::class);
        $catalog->expects(self::once())->method('listThemes')->willReturn(new ThemeCollection());
        $container = self::getContainer();
        $extractor = new MailThemeExtractor(
            $catalog,
            new TwigTemplateResourcesResolver($container->get('prestashop.translation.extractor.mail_theme.twig'), new NullLogger()),
            static function (): TwigExtractor {
                self::fail('An empty theme catalog must not create a Twig extractor.');
            },
            new NullLogger(),
        );

        self::assertSame([], $extractor->extract('fr-FR')->all());
        self::assertSame([], $extractor->extract('it-IT')->all());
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
