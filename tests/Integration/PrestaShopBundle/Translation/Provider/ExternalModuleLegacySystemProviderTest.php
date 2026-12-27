<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\PrestaShopBundle\Translation\Provider;

use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShopBundle\Translation\Extractor\LegacyModuleExtractor;
use PrestaShopBundle\Translation\Provider\ExternalModuleLegacySystemProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Tests\Integration\PrestaShopBundle\Translation\CatalogueVerifier;

/**
 * ./vendor/bin/phpunit -c tests/Integration/phpunit.xml --filter="ExternalModuleLegacySystemProviderTest"
 */
class ExternalModuleLegacySystemProviderTest extends KernelTestCase
{
    public const MODULE_NAME = 'translationtest';

    /**
     * @var ExternalModuleLegacySystemProvider
     */
    private $provider;

    /**
     * @var CatalogueVerifier
     */
    private $catalogueVerifier;

    public function __construct($name = null)
    {
        parent::__construct($name);

        $this->catalogueVerifier = new CatalogueVerifier($this);
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::$kernel->getContainer();
        $databaseLoader = $container->get('prestashop.translation.database_loader');
        $legacyFileLoader = $container->get('prestashop.translation.legacy_file_loader');
        $phpExtractor = $container->get('prestashop.translation.extractor.php');
        $moduleProvider = $container->get('prestashop.translation.module_provider');
        $smartyExtractor = $container->get('prestashop.translation.extractor.smarty.legacy');
        $twigExtractor = $container->get('prestashop.translation.extractor.twig');

        $extractor = new LegacyModuleExtractor(
            $phpExtractor,
            $smartyExtractor,
            $twigExtractor,
            $this->getModuleDirectory()
        );

        $this->provider = new ExternalModuleLegacySystemProvider(
            $databaseLoader,
            $this->getModuleDirectory(),
            $legacyFileLoader,
            $extractor,
            $moduleProvider
        );

        $this->provider
            ->setModuleName(self::MODULE_NAME)
        ;
    }

    /**
     * @param string $locale
     * @param array $expected
     */
    #[DataProvider('provideTestCases')]
    public function testTranslationsCatalogueIsBuiltFromKeysFoundInSourceAndTranslationsInLegacyFiles(
        $locale,
        array $expected
    ) {
        $this->provider->setLocale($locale);
        $legacyCatalogue = $this->provider->getXliffCatalogue();

        $this->assertInstanceOf(MessageCatalogueInterface::class, $legacyCatalogue);

        $this->catalogueVerifier->assertCataloguesMatch($legacyCatalogue, $expected);
    }

    public static function provideTestCases()
    {
        return [
            'French' => [
                'fr-FR',
                [
                    'ModulesTranslationtestAdmin' => [
                        'Modern controller' => 'Contrôleur moderne',
                    ],
                    'ModulesTranslationtestTranslationtest' => [
                        'Hello World' => 'Bonjour le monde',
                    ],
                    'ModulesTranslationtestSomefile.with-things' => [
                        'Smarty template' => 'Le template Smarty',
                    ],
                ],
            ],
            'Spanish' => [
                'es-ES',
                [
                    'ModulesTranslationtestTranslationtest' => [
                        'Hello World' => 'Hola mundo',
                    ],
                ],
            ],
            'Italian' => [
                'it-IT',
                [
                    'ModulesTranslationtestTranslationtest' => [
                        'Hello World' => 'Ciao mondo',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return string
     */
    private function getModuleDirectory()
    {
        return __DIR__ . '/../../../../Resources/modules';
    }
}
