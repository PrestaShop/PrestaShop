<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group;

use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\DefaultCustomerGroupsRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShop\PrestaShop\Core\Configuration\AbstractMultistoreConfiguration;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Feature\FeatureInterface;
use PrestaShopBundle\Service\Form\MultistoreCheckboxEnabler;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * "Default groups options" of the customer groups page, with the per shop override of each field.
 */
final class DefaultCustomerGroupsConfiguration extends AbstractMultistoreConfiguration
{
    public const FIELD_CUSTOMERS_GROUP = 'customers_group';
    public const FIELD_GUESTS_GROUP = 'guests_group';
    public const FIELD_VISITORS_GROUP = 'visitors_group';

    public const CONFIGURATION_KEYS = [
        self::FIELD_VISITORS_GROUP => DefaultCustomerGroupsRepository::VISITORS_GROUP_KEY,
        self::FIELD_GUESTS_GROUP => DefaultCustomerGroupsRepository::GUESTS_GROUP_KEY,
        self::FIELD_CUSTOMERS_GROUP => DefaultCustomerGroupsRepository::CUSTOMERS_GROUP_KEY,
    ];

    public function __construct(
        Configuration $configuration,
        Context $shopContext,
        FeatureInterface $multistoreFeature,
        private readonly CustomerGroupValidator $customerGroupValidator,
    ) {
        parent::__construct($configuration, $shopContext, $multistoreFeature);
    }

    public function getConfiguration(): array
    {
        $shopConstraint = $this->getShopConstraint();

        $configuration = [];
        foreach (self::CONFIGURATION_KEYS as $field => $configurationKey) {
            $configuration[$field] = (int) $this->configuration->get($configurationKey, null, $shopConstraint);
        }

        return $configuration;
    }

    public function updateConfiguration(array $configuration): array
    {
        $this->validateConfiguration($configuration);
        $shopConstraint = $this->getShopConstraint();

        foreach (self::CONFIGURATION_KEYS as $field => $configurationKey) {
            if (!$this->isWritten($field, $configuration)) {
                continue;
            }

            $error = $this->getDefaultGroupError((int) $configuration[$field], $shopConstraint ?? ShopConstraint::allShops());
            if (null !== $error) {
                return [$error];
            }
        }

        foreach (self::CONFIGURATION_KEYS as $field => $configurationKey) {
            $this->updateConfigurationValue($configurationKey, $field, $configuration, $shopConstraint);
        }

        return [];
    }

    protected function buildResolver(): OptionsResolver
    {
        $resolver = (new OptionsResolver())->setDefined(array_keys(self::CONFIGURATION_KEYS));
        foreach (array_keys(self::CONFIGURATION_KEYS) as $field) {
            // A field whose shop override is unchecked is disabled, so it is submitted as null
            $resolver->setAllowedTypes($field, ['int', 'null']);
        }

        return $resolver;
    }

    /**
     * Mirrors updateConfigurationValue(): the value is set unless its shop override was unchecked.
     */
    private function isWritten(string $field, array $configuration): bool
    {
        if (!array_key_exists($field, $configuration)) {
            return false;
        }

        return !$this->multistoreFeature->isUsed()
            || $this->shopContext->isAllShopContext()
            || isset($configuration[MultistoreCheckboxEnabler::MULTISTORE_FIELD_PREFIX . $field]);
    }

    /**
     * @return array{key: string, parameters: array, domain: string}|null
     */
    private function getDefaultGroupError(int $groupId, ShopConstraint $shopConstraint): ?array
    {
        try {
            $this->customerGroupValidator->assertCanBeDefaultGroup(new GroupId($groupId), $shopConstraint);
        } catch (GroupNotFoundException) {
            return ['key' => 'The object cannot be loaded (or found).', 'parameters' => [], 'domain' => 'Admin.Notifications.Error'];
        } catch (GroupConstraintException $e) {
            if (GroupConstraintException::GROUP_NOT_ASSOCIATED_TO_SHOP === $e->getCode()) {
                return ['key' => 'The selected group is not associated to the current store.', 'parameters' => [], 'domain' => 'Admin.Shopparameters.Notification'];
            }

            return ['key' => 'The object cannot be loaded (the identifier is missing or invalid)', 'parameters' => [], 'domain' => 'Admin.Notifications.Error'];
        } catch (GroupException) {
            return ['key' => 'An unexpected error occurred.', 'parameters' => [], 'domain' => 'Admin.Notifications.Error'];
        }

        return null;
    }
}
