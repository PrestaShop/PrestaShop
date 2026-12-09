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
    ) {
    }

    public function getChoices(): array
    {
        if (null !== $this->choices) {
            return $this->choices;
        }

        $modules = [];
        foreach ($this->moduleRepository->getInstalledModules() as $module) {
            if (!$module instanceof Module) {
                continue;
            }
            $moduleId = (int) $module->database->get('id');
            $modules[] = [
                'id_module' => $moduleId,
                'name' => $module->get('displayName') ?: $module->get('name'),
            ];
            $this->logos[$moduleId] = (string) $module->get('img');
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
