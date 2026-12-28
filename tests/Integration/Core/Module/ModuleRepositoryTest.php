<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Module;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataProvider;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Translation\Translator;

class ModuleRepositoryTest extends TestCase
{
    /**
     * @var ModuleRepository
     */
    private $moduleRepository;

    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->moduleRepository = $this->buildModuleRepository(false);
    }

    /**
     * @param bool $mainClassIsValid whether the module main classes can be instantiated, which is
     *                               what decides if the repository reads the modules' own attributes
     */
    private function buildModuleRepository(bool $mainClassIsValid): ModuleRepository
    {
        $mockModuleDataProvider = $this->createMock(ModuleDataProvider::class);
        $mockModuleDataProvider->method('isModuleMainClassValid')->willReturn($mainClassIsValid);
        $mockModuleDataProvider->method('findByName')->willReturn([
            'installed' => 0,
            'active' => true,
        ]);
        $mockModuleDataProvider->method('can')->willReturn(true);

        $translator = $this->createMock(Translator::class);
        $translator->method('trans')->willReturnArgument(0);

        $hookManager = $this->createMock(HookManager::class);
        // cf. HookManager::exec() method signature
        $hookExecMethodMock = function (
            $hook_name,
            $hook_args,
            $id_module,
            $array_return,
            $check_exceptions,
            $use_push,
            $id_shop
        ) {
            // This mock represents a module that :
            // - overrides `dummy_payment` module `fullDescription` attributes
            // - adds `testAttribute` attributes to `dummy_payment` module
            // when 'actionListModules' hook called
            if ($hook_name === 'actionListModules') {
                return [
                    'ps_distributionapiclient' => [
                        [
                            'name' => 'dummy_payment',
                            'fullDescription' => 'overridden full description',
                            'testAttribute' => 'added value',
                        ],
                    ],
                ];
            } else {
                return [];
            }
        };

        $hookManager->method('exec')->willReturn(
            $this->returnCallback($hookExecMethodMock)
        );

        return new ModuleRepository(
            $mockModuleDataProvider,
            $this->createMock(AdminModuleDataProvider::class),
            $this->cache = new ArrayAdapter(),
            $hookManager,
            dirname(__DIR__, 3) . '/Resources/modules/',
            new LanguageContext(
                1,
                'English',
                'en',
                'en-US',
                'en-us',
                false,
                'm/d/Y',
                'm/d/Y H:i:s',
                $this->createMock(LocaleInterface::class),
            ),
        );
    }

    public function testGetListReturnsWellEnrichedModule(): void
    {
        $moduleList = iterator_to_array($this->moduleRepository->getList());
        $filteredModules = array_filter($moduleList, function ($module, $key) {
            return $module->get('name') === 'dummy_payment';
        }, ARRAY_FILTER_USE_BOTH);

        $this->assertEquals(1, count($filteredModules), 'Returned module list may contain at least "dummy_payment" module.');
        $dummy_module = array_shift($filteredModules);

        $this->assertEquals('overridden full description', $dummy_module->get('fullDescription'));
        $this->assertEquals('added value', $dummy_module->get('testAttribute'));
    }

    public function testGetModuleWellEnrichedByModules(): void
    {
        $dummy_module = $this->moduleRepository->getModule('dummy_payment');

        $this->assertEquals('overridden full description', $dummy_module->get('fullDescription'));
        $this->assertEquals('added value', $dummy_module->get('testAttribute'));
    }

    public function testGetModuleIsCachedUntilTheCacheIsCleared(): void
    {
        $this->moduleRepository->getModule('dummy_payment');
        $this->moduleRepository->getModule('bankwire');
        $this->assertCount(2, $this->cache->getValues());

        $this->assertTrue($this->moduleRepository->clearCache('dummy_payment'));
        $this->assertCount(1, $this->cache->getValues());

        $this->assertTrue($this->moduleRepository->clearCache());
        $this->assertCount(0, $this->cache->getValues());
    }

    public function testModuleAttributesCarryTheUpdateConfirmationMessage(): void
    {
        $moduleRepository = $this->buildModuleRepository(true);

        $this->assertEquals(
            'Your dummy payment settings will be reset by this update.',
            $moduleRepository->getModule('dummy_payment')->get('confirmUpgrade')
        );
    }

    public function testUpdateConfirmationMessageIsEmptyForAModuleThatSetsNone(): void
    {
        $moduleRepository = $this->buildModuleRepository(true);

        $this->assertSame('', $moduleRepository->getModule('bankwire')->get('confirmUpgrade'));
    }
}
