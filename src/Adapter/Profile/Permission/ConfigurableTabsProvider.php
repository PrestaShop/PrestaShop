<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission;

use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagStateCheckerInterface;
use PrestaShopBundle\Entity\Repository\TabRepository;
use PrestaShopBundle\Entity\Tab;
use PrestaShopBundle\Service\Form\ImprovedB2bTabsToggler;

/**
 * Provides the tabs whose permissions can be configured
 */
final class ConfigurableTabsProvider
{
    private const NON_CONFIGURABLE_TABS = ['AdminLogin', 'AdminQuickAccesses', 'AdminTabs'];

    public function __construct(
        private readonly TabRepository $tabRepository,
        private readonly FeatureFlagStateCheckerInterface $featureFlagStateChecker,
    ) {
    }

    /**
     * @return array<int, Tab> indexed by tab ID, in the menu order
     */
    public function getTabs(): array
    {
        $excludedTabs = self::NON_CONFIGURABLE_TABS;
        if (!$this->featureFlagStateChecker->isEnabled(FeatureFlagSettings::FEATURE_FLAG_IMPROVED_B2B)) {
            $excludedTabs = array_merge($excludedTabs, ImprovedB2bTabsToggler::TAB_CLASS_NAMES);
        }

        $tabs = [];
        foreach ($this->tabRepository->findMenuTabs() as $tab) {
            if (!in_array($tab->getClassName(), $excludedTabs, true)) {
                $tabs[$tab->getId()] = $tab;
            }
        }

        return $tabs;
    }
}
