<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission;

use Module;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShopBundle\Entity\Repository\ModuleRepository;

/**
 * Provides what the permission form displays, in the context language: names, and menu hierarchy of the tabs
 */
final class PermissionLabelsProvider
{
    public function __construct(
        private readonly ConfigurableTabsProvider $configurableTabsProvider,
        private readonly ModuleRepository $moduleRepository,
        private readonly LanguageContext $languageContext,
    ) {
    }

    /**
     * @return array<array{id: int, parentId: int|null, level: int, label: string}> each tab is followed by its children
     */
    public function getTabs(): array
    {
        $tabs = $this->configurableTabsProvider->getTabs();
        $languageId = $this->languageContext->getId();

        $childrenIds = [];
        foreach ($tabs as $tabId => $tab) {
            $childrenIds[$tab->getIdParent()][] = $tabId;
        }

        $rows = [];
        $addChildren = static function (int $parentId, int $level) use (&$addChildren, &$rows, $childrenIds, $tabs, $languageId): void {
            foreach ($childrenIds[$parentId] ?? [] as $tabId) {
                $rows[] = [
                    'id' => $tabId,
                    'parentId' => $parentId ?: null,
                    'level' => $level,
                    'label' => $tabs[$tabId]->getTabLangByLanguageId($languageId)?->getName() ?: $tabs[$tabId]->getClassName(),
                ];
                $addChildren($tabId, $level + 1);
            }
        };
        $addChildren(0, 0);

        return $rows;
    }

    /**
     * @return array<int, string> display names indexed by module ID, in alphabetical order
     */
    public function getModules(): array
    {
        $names = [];
        foreach ($this->moduleRepository->getInstalledModuleNames() as $moduleId => $technicalName) {
            $module = Module::getInstanceByName($technicalName);
            $names[$moduleId] = $module && $module->displayName ? $module->displayName : $technicalName;
        }
        uasort($names, 'strnatcasecmp');

        return $names;
    }
}
