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
use PrestaShopBundle\Entity\Repository\ModuleRepository as InstalledModuleRepository;

class ModuleByIdChoiceProviderTest extends TestCase
{
    public function testModulesAreSortedByNameAndDuplicateNamesKeptApart(): void
    {
        $this->assertSame(
            [
                'apple pay' => 9,
                'nodisplayname' => 5,
                'Wishlist (7)' => 7,
                'Wishlist (12)' => 12,
                'Zip code' => 3,
            ],
            $this->buildChoiceProvider(
                [3 => 'zipcode', 5 => 'nodisplayname', 7 => 'blockwishlist', 9 => 'apple', 12 => 'my_wishlist'],
                [
                    $this->createModule('zipcode', 'Zip code'),
                    $this->createModule('blockwishlist', 'Wishlist'),
                    $this->createModule('my_wishlist', 'Wishlist'),
                    $this->createModule('nodisplayname', ''),
                    $this->createModule('apple', 'apple pay'),
                ]
            )->getChoices()
        );
    }

    public function testChoicesAttributesHoldTheModuleLogos(): void
    {
        $this->assertSame(
            [
                'Wishlist (7)' => ['data-logo' => '/modules/blockwishlist/logo.png'],
                'Wishlist (12)' => ['data-logo' => '/modules/my_wishlist/logo.png'],
            ],
            $this->buildChoiceProvider(
                [7 => 'blockwishlist', 12 => 'my_wishlist'],
                [$this->createModule('blockwishlist', 'Wishlist'), $this->createModule('my_wishlist', 'Wishlist')]
            )->getChoicesAttributes()
        );
    }

    public function testModulesTheEmployeeCannotViewOrMissingFromTheDiskAreListedByTheirTechnicalName(): void
    {
        $choiceProvider = $this->buildChoiceProvider(
            [7 => 'blockwishlist', 8 => 'hidden_module'],
            [$this->createModule('blockwishlist', 'Wishlist')]
        );

        $this->assertSame(['hidden_module' => 8, 'Wishlist' => 7], $choiceProvider->getChoices());
        $this->assertSame(
            ['hidden_module' => ['data-logo' => ''], 'Wishlist' => ['data-logo' => '/modules/blockwishlist/logo.png']],
            $choiceProvider->getChoicesAttributes()
        );
    }

    /**
     * @param array<int, string> $installedModuleNames
     * @param Module[] $presentModules
     */
    private function buildChoiceProvider(array $installedModuleNames, array $presentModules): ModuleByIdChoiceProvider
    {
        $moduleRepository = $this->createMock(ModuleRepositoryInterface::class);
        $moduleRepository->method('getInstalledModules')->willReturn(ModuleCollection::createFrom($presentModules));
        $installedModuleRepository = $this->createMock(InstalledModuleRepository::class);
        $installedModuleRepository->method('getInstalledModuleNames')->willReturn($installedModuleNames);

        return new ModuleByIdChoiceProvider($moduleRepository, $installedModuleRepository);
    }

    private function createModule(string $name, string $displayName): Module
    {
        $module = $this->createMock(Module::class);
        $module->method('get')->willReturnMap([
            ['name', $name],
            ['displayName', $displayName],
            ['img', '/modules/' . $name . '/logo.png'],
        ]);

        return $module;
    }
}
