<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Form\ChoiceProvider;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\ModuleByIdChoiceProvider;
use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Core\Module\ModuleCollection;
use PrestaShop\PrestaShop\Core\Module\ModuleRepositoryInterface;
use Symfony\Component\HttpFoundation\ParameterBag;

class ModuleByIdChoiceProviderTest extends TestCase
{
    public function testModulesAreSortedByNameAndDuplicateNamesKeptApart(): void
    {
        $moduleRepository = $this->createMock(ModuleRepositoryInterface::class);
        $moduleRepository->method('getInstalledModules')->willReturn(ModuleCollection::createFrom([
            $this->createModule(3, 'zipcode', 'Zip code'),
            $this->createModule(7, 'blockwishlist', 'Wishlist'),
            $this->createModule(12, 'my_wishlist', 'Wishlist'),
            $this->createModule(5, 'nodisplayname', ''),
            $this->createModule(9, 'apple', 'apple pay'),
        ]));

        $this->assertSame(
            [
                'apple pay' => 9,
                'nodisplayname' => 5,
                'Wishlist (7)' => 7,
                'Wishlist (12)' => 12,
                'Zip code' => 3,
            ],
            (new ModuleByIdChoiceProvider($moduleRepository))->getChoices()
        );
    }

    public function testChoicesAttributesHoldTheModuleLogos(): void
    {
        $moduleRepository = $this->createMock(ModuleRepositoryInterface::class);
        $moduleRepository->method('getInstalledModules')->willReturn(ModuleCollection::createFrom([
            $this->createModule(7, 'blockwishlist', 'Wishlist'),
            $this->createModule(12, 'my_wishlist', 'Wishlist'),
        ]));

        $this->assertSame(
            [
                'Wishlist (7)' => ['data-logo' => '/modules/blockwishlist/logo.png'],
                'Wishlist (12)' => ['data-logo' => '/modules/my_wishlist/logo.png'],
            ],
            (new ModuleByIdChoiceProvider($moduleRepository))->getChoicesAttributes()
        );
    }

    private function createModule(int $id, string $name, string $displayName): Module
    {
        $module = $this->createMock(Module::class);
        $module->method('get')->willReturnMap([
            ['name', $name],
            ['displayName', $displayName],
            ['img', '/modules/' . $name . '/logo.png'],
        ]);
        $module->database = new ParameterBag(['id' => $id]);

        return $module;
    }
}
