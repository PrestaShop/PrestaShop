<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Core\Form\FormChoiceAttributeProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceFormatter;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShop\PrestaShop\Core\Module\ModuleRepositoryInterface;
use PrestaShopBundle\Entity\Repository\ModuleRepository as InstalledModuleRepository;

/**
 * Installed modules as display name => module ID choices, sorted by name, with their logo as choice attribute.
 */
final class ModuleByIdChoiceProvider implements FormChoiceProviderInterface, FormChoiceAttributeProviderInterface
{
    /**
     * @var array<string, int>|null
     */
    private ?array $choices = null;

    /**
     * @var array<int, string>
     */
    private array $logos = [];

    public function __construct(
        private readonly ModuleRepositoryInterface $moduleRepository,
        private readonly InstalledModuleRepository $installedModuleRepository,
    ) {
    }

    public function getChoices(): array
    {
        if (null !== $this->choices) {
            return $this->choices;
        }

        $presentModules = [];
        foreach ($this->moduleRepository->getInstalledModules() as $module) {
            if ($module instanceof Module) {
                $presentModules[$module->get('name')] = $module;
            }
        }

        // Every installed module, like the legacy page: the modules the employee cannot view, or missing from the disk,
        // would otherwise be removed from the group on save
        $modules = [];
        foreach ($this->installedModuleRepository->getInstalledModuleNames() as $moduleId => $technicalName) {
            $module = $presentModules[$technicalName] ?? null;
            $modules[] = [
                'id_module' => $moduleId,
                'name' => $module?->get('displayName') ?: $technicalName,
            ];
            if (null !== $module) {
                $this->logos[$moduleId] = (string) $module->get('img');
            }
        }

        $this->choices = FormChoiceFormatter::formatFormChoices($modules, 'id_module', 'name', false);
        ksort($this->choices, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->choices;
    }

    /**
     * @return array<string, array{'data-logo': string}>
     */
    public function getChoicesAttributes(): array
    {
        $attributes = [];
        foreach ($this->getChoices() as $label => $moduleId) {
            $attributes[$label] = ['data-logo' => $this->logos[$moduleId] ?? ''];
        }

        return $attributes;
    }
}
