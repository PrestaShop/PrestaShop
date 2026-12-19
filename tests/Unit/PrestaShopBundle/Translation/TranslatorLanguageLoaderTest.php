<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Translation;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Module\Repository\ModuleRepository;
use PrestaShopBundle\Translation\DataCollectorTranslator;
use PrestaShopBundle\Translation\Translator;
use PrestaShopBundle\Translation\TranslatorComponent;
use PrestaShopBundle\Translation\TranslatorLanguageLoader;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Formatter\MessageFormatter;

class TranslatorLanguageLoaderTest extends TestCase
{
    /**
     * @dataProvider getTranslatorConfigurations
     */
    public function testLanguagePackReloadReplacesAnAlreadyLoadedCatalogue(string $type, bool $withCache): void
    {
        $directory = sys_get_temp_dir() . '/prestashop-language-reload-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory . '/translations');

        try {
            $cacheDirectory = $withCache ? $directory . '/cache' : null;
            $translator = $type === 'component'
                ? new TranslatorComponent('it-IT', null, $cacheDirectory)
                : new Translator(new Container(), new MessageFormatter(), 'it-IT', [], ['cache_dir' => $cacheDirectory]);
            if ($type === 'debug') {
                $translator = new DataCollectorTranslator($translator);
            }

            $moduleRepository = $this->createMock(ModuleRepository::class);
            $moduleRepository->method('getPresentModulesPaths')->willReturn([]);
            $loader = $this->getMockBuilder(TranslatorLanguageLoader::class)
                ->setConstructorArgs([$moduleRepository])
                ->onlyMethods(['getTranslationResourcesDirectories'])
                ->getMock();
            $loader->method('getTranslationResourcesDirectories')->willReturn(['core' => $directory . '/translations']);
            $loader->setIsAdminContext(true);

            // The language exists, but its downloaded dictionaries are not present yet.
            $loader->loadLanguage($translator, 'it-IT', false);
            $this->assertSame('Orders', $translator->trans('Orders', [], 'Admin.Navigation.Menu', 'it-IT'));
            $otherCatalogue = $translator->getCatalogue('fr-FR');

            $filesystem->dumpFile($directory . '/translations/AdminNavigationMenu.it-IT.xlf', <<<'XLIFF'
<?xml version="1.0" encoding="UTF-8"?>
<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">
  <file source-language="en-US" target-language="it-IT" datatype="plaintext" original="file.ext">
    <body>
      <trans-unit id="orders"><source>Orders</source><target>Ordini</target></trans-unit>
    </body>
  </file>
</xliff>
XLIFF
            );

            $loader->loadLanguage($translator, 'it-IT', false, null, true);

            $this->assertSame('Ordini', $translator->trans('Orders', [], 'Admin.Navigation.Menu', 'it-IT'));
            $this->assertSame($otherCatalogue, $translator->getCatalogue('fr-FR'), 'Reloading Italian must preserve other loaded locales');
            $this->assertSame('Ordini', $translator->trans('Orders', [], 'Admin.Navigation.Menu', 'it-IT'), 'The rebuilt catalogue remains available');
        } finally {
            $filesystem->remove($directory);
        }
    }

    public static function getTranslatorConfigurations(): iterable
    {
        foreach (['component', 'framework', 'debug'] as $type) {
            yield $type . ' without cache' => [$type, false];
            yield $type . ' with compiled cache' => [$type, true];
        }
    }
}
