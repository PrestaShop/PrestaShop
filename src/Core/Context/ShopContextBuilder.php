<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Context;

use PrestaShop\PrestaShop\Adapter\ContextStateManager;
use PrestaShop\PrestaShop\Adapter\Feature\MultistoreFeature;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Exception\InvalidArgumentException;
use Shop as LegacyShop;

/**
 * @experimental Depends on ADR https://github.com/PrestaShop/ADR/pull/36
 */
class ShopContextBuilder implements LegacyContextBuilderInterface
{
    use LegacyObjectCheckerTrait;

    private ?ShopConstraint $shopConstraint = null;
    private ?int $shopId = null;
    private ?LegacyShop $legacyShop = null;
    private bool $secureMode = false;

    public function __construct(
        private readonly ShopRepository $shopRepository,
        private readonly ContextStateManager $contextStateManager,
        private readonly MultistoreFeature $multistoreFeature
    ) {
    }

    public function build(): ShopContext
    {
        $this->assertArguments();
        $legacyShop = $this->getLegacyShop();

        return new ShopContext(
            shopConstraint: $this->shopConstraint,
            id: (int) $legacyShop->id,
            name: $legacyShop->name,
            shopGroupId: (int) $legacyShop->id_shop_group,
            categoryId: (int) $legacyShop->id_category,
            themeName: $legacyShop->theme_name,
            color: $legacyShop->color,
            physicalUri: $legacyShop->physical_uri ?? '',
            virtualUri: $legacyShop->virtual_uri ?? '',
            domain: $legacyShop->domain ?? '',
            domainSSL: $legacyShop->domain_ssl ?? '',
            active: (bool) $legacyShop->active,
            secured: $this->secureMode,
            associatedShopIds: $this->shopRepository->getAssociatedShopIds($this->shopConstraint),
            isMultiShopEnabled: $this->multistoreFeature->isActive(),
            isMultiShopUsed: $this->multistoreFeature->isUsed(),
            groupSharingStocks: (bool) $legacyShop->getGroup()->share_stock,
            groupSharingCustomers: (bool) $legacyShop->getGroup()->share_customer,
            groupSharingOrders: (bool) $legacyShop->getGroup()->share_order,
        );
    }

    public function buildLegacyContext(): void
    {
        $this->assertArguments();
        // It is very important to start by setting the shop, because the ContextStateManager forcefully sets the Context shop to single shop when setShop
        // is called. If we set it first we can then correctly set the appropriate shop context based on the shop constraint
        // But only update the legacy context when the shop is not the expected one, if not leave the context entity unchanged
        if ($this->legacyObjectNeedsUpdate($this->contextStateManager->getContext()->shop, (int) $this->getLegacyShop()->id)) {
            $this->contextStateManager->setShop($this->getLegacyShop());
        }

        // Now we properly set the context
        if ($this->shopConstraint->forAllShops()) {
            $this->contextStateManager->setShopContext(ShopConstraint::ALL_SHOPS);
        } elseif (!empty($this->shopConstraint->getShopGroupId())) {
            $this->contextStateManager->setShopContext(ShopConstraint::SHOP_GROUP, $this->shopConstraint->getShopGroupId()->getValue());
        } else {
            // The legacy context cannot target a list of shops (ShopCollection): use the context shop, which is part of the list
            $this->contextStateManager->setShopContext(ShopConstraint::SHOP, $this->shopConstraint->getShopId()?->getValue() ?? $this->shopId);
        }
    }

    public function setShopId(int $shopId): self
    {
        $this->shopId = $shopId;

        return $this;
    }

    public function setShopConstraint(ShopConstraint $shopConstraint): self
    {
        $this->shopConstraint = $shopConstraint;

        return $this;
    }

    public function setSecureMode(bool $canUseSecureMode): void
    {
        $this->secureMode = $canUseSecureMode;
    }

    private function assertArguments(): void
    {
        if (null === $this->shopConstraint) {
            throw new InvalidArgumentException(sprintf(
                'Cannot build shop context as no shopConstraint has been defined you need to call %s::setShopConstraint to define it before building the shop context',
                self::class
            ));
        }

        if (null === $this->shopId) {
            throw new InvalidArgumentException(sprintf(
                'Cannot build shop context as no shopId has been defined you need to call %s::setShopId to define it before building the shop context',
                self::class
            ));
        }
    }

    private function getLegacyShop(): LegacyShop
    {
        if ($this->legacyObjectNeedsUpdate($this->legacyShop, $this->shopId)) {
            $this->legacyShop = $this->shopRepository->get(new ShopId($this->shopId));
        }

        return $this->legacyShop;
    }
}
