<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer;

use Customer;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Shop;

final class LoginAsCustomerUrlProvider
{
    public function __construct(
        private readonly LoginAsCustomer $loginAsCustomer,
        private readonly EmployeeContext $employeeContext,
        private readonly ShopConfigurationInterface $configuration,
        private readonly LegacyContext $legacyContext,
    ) {
    }

    /**
     * Checks whether the employee can open the selected customer's account.
     */
    public function isBackofficeLoginAvailable(int $customerId): bool
    {
        return null !== $this->getCustomerForLogin($customerId);
    }

    /**
     * Creates a link to log in as a customer.
     */
    public function getUrl(int $customerId): ?string
    {
        $customerToLoginAs = $this->getCustomerForLogin($customerId);
        if (!$customerToLoginAs) {
            return null;
        }

        // Use the default language of the customer's shop
        $shopId = (int) $customerToLoginAs->id_shop;
        $languageId = (int) $this->configuration->get('PS_LANG_DEFAULT', null, ShopConstraint::shop($shopId));

        return $this->legacyContext->getContext()->link->getPageLink('my-account', true, $languageId, [
            'login_as_customer' => $this->loginAsCustomer->createToken($customerToLoginAs, $this->employeeContext->getEmployee()->getId()),
        ], false, $shopId);
    }

    /**
     * Finds an eligible customer whose shop the employee can access.
     */
    private function getCustomerForLogin(int $customerId): ?Customer
    {
        $customer = $this->loginAsCustomer->getEligibleCustomer($customerId);
        if (!$customer) {
            return null;
        }

        // The customer's shop must be active and accessible to the employee
        $shopId = (int) $customer->id_shop;
        if (!$this->employeeContext->hasAuthorizationOnShop($shopId) || empty(Shop::getShop($shopId)['active'])) {
            return null;
        }

        return $customer;
    }
}
