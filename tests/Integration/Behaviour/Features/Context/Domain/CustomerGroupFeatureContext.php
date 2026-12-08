<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Exception;
use PHPUnit\Framework\Assert;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\BulkDeleteCustomerGroupsCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\DeleteCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\BulkCustomerGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetDefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\DefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;
use Throwable;

class CustomerGroupFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @When I create a customer group :customerGroupReference with the following details:
     *
     * @param string $customerGroupReference
     * @param TableNode $tableNode
     *
     * @throws Exception
     */
    public function createCustomerGroupUsingCommand(string $customerGroupReference, TableNode $tableNode)
    {
        $data = $this->localizeByRows($tableNode);

        try {
            $command = new AddCustomerGroupCommand(
                $data['name'],
                new DecimalNumber($data['reduction']),
                PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']),
                PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrice']),
                $this->referencesToIds($data['shopIds'])
            );

            /** @var GroupId $id */
            $id = $this->getCommandBus()->handle($command);
            $this->getSharedStorage()->set($customerGroupReference, $id->getValue());
        } catch (GroupConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I update customer group :customerGroupReference with the following details:
     *
     * @param string $customerGroupReference
     * @param TableNode $tableNode
     *
     * @throws Exception
     */
    public function updateCustomerGroupUsingCommand(string $customerGroupReference, TableNode $tableNode)
    {
        $data = $this->localizeByRows($tableNode);

        try {
            $command = new EditCustomerGroupCommand($this->referenceToId($customerGroupReference));
            if (!empty($data['name'])) {
                $command->setLocalizedNames($data['name']);
            }
            if (!empty($data['reduction'])) {
                $command->setReductionPercent(new DecimalNumber($data['reduction']));
            }
            if (!empty($data['displayPriceTaxExcluded'])) {
                $command->setDisplayPriceTaxExcluded(PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']));
            }
            if (!empty($data['showPrice'])) {
                $command->setShowPrice(PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrice']));
            }
            if (!empty($data['shopIds'])) {
                $command->setShopIds($this->referencesToIds($data['shopIds']));
            }

            $this->getCommandBus()->handle($command);
        } catch (GroupConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get an error that the customer group reduction is invalid
     */
    public function assertLastErrorIsInvalidReduction(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_REDUCTION);
    }

    /**
     * @When I delete customer group :customerGroupReference
     *
     * @param string $customerGroupReference
     */
    public function deleteCustomerGroupUsingCommand(string $customerGroupReference)
    {
        try {
            $this->getCommandBus()->handle(new DeleteCustomerGroupCommand($this->referenceToId($customerGroupReference)));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete customer groups :customerGroupReferences
     */
    public function bulkDeleteCustomerGroups(string $customerGroupReferences): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteCustomerGroupsCommand($this->referencesToIds($customerGroupReferences)));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete an empty list of customer groups
     */
    public function bulkDeleteEmptyListOfCustomerGroups(): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteCustomerGroupsCommand([]));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Given the default customer groups for all shops are referenced as :visitorsReference, :guestsReference and :customersReference
     */
    public function referenceDefaultCustomerGroups(string $visitorsReference, string $guestsReference, string $customersReference): void
    {
        $defaultGroups = $this->getQueryBus()->handle(new GetDefaultCustomerGroups(ShopConstraint::allShops(), $this->getDefaultLangId()));

        $this->getSharedStorage()->set($visitorsReference, $defaultGroups->getVisitorsGroupId());
        $this->getSharedStorage()->set($guestsReference, $defaultGroups->getGuestsGroupId());
        $this->getSharedStorage()->set($customersReference, $defaultGroups->getCustomersGroupId());
    }

    /**
     * @Given the default customer groups for shop :shopReference are :visitorsReference, :guestsReference and :customersReference
     */
    public function setShopDefaultCustomerGroups(
        string $shopReference,
        string $visitorsReference,
        string $guestsReference,
        string $customersReference
    ): void {
        $configuration = $this->getContainer()->get('prestashop.adapter.legacy.configuration');
        $shopConstraint = ShopConstraint::shop($this->referenceToId($shopReference));

        $configuration->set('PS_UNIDENTIFIED_GROUP', $this->referenceToId($visitorsReference), $shopConstraint);
        $configuration->set('PS_GUEST_GROUP', $this->referenceToId($guestsReference), $shopConstraint);
        $configuration->set('PS_CUSTOMER_GROUP', $this->referenceToId($customersReference), $shopConstraint);
    }

    /**
     * @Given the default customer groups for shop group :shopGroupReference are :visitorsReference, :guestsReference and :customersReference
     */
    public function setShopGroupDefaultCustomerGroups(
        string $shopGroupReference,
        string $visitorsReference,
        string $guestsReference,
        string $customersReference
    ): void {
        $configuration = $this->getContainer()->get('prestashop.adapter.legacy.configuration');
        $shopConstraint = ShopConstraint::shopGroup($this->referenceToId($shopGroupReference));

        $configuration->set('PS_UNIDENTIFIED_GROUP', $this->referenceToId($visitorsReference), $shopConstraint);
        $configuration->set('PS_GUEST_GROUP', $this->referenceToId($guestsReference), $shopConstraint);
        $configuration->set('PS_CUSTOMER_GROUP', $this->referenceToId($customersReference), $shopConstraint);
    }

    /**
     * @Then the default customer groups for shop :shopReference should be named :visitorsName, :guestsName and :customersName
     */
    public function assertShopDefaultCustomerGroupNames(
        string $shopReference,
        string $visitorsName,
        string $guestsName,
        string $customersName
    ): void {
        /** @var DefaultCustomerGroups $defaultGroups */
        $defaultGroups = $this->getQueryBus()->handle(new GetDefaultCustomerGroups(
            ShopConstraint::shop($this->referenceToId($shopReference)),
            $this->getDefaultLangId()
        ));

        Assert::assertSame($visitorsName, $defaultGroups->getVisitorsGroupName());
        Assert::assertSame($guestsName, $defaultGroups->getGuestsGroupName());
        Assert::assertSame($customersName, $defaultGroups->getCustomersGroupName());
    }

    /**
     * @Then I should get an error that a default customer group cannot be deleted
     */
    public function assertDefaultCustomerGroupCannotBeDeleted(): void
    {
        $this->assertLastErrorIs(CannotDeleteGroupException::class, CannotDeleteGroupException::GROUP_USED_AS_DEFAULT);
    }

    /**
     * @Then I should get a bulk customer group exception refusing :expectedErrorsCount default group(s)
     */
    public function assertBulkExceptionRefusingDefaultGroups(int $expectedErrorsCount): void
    {
        /** @var BulkCustomerGroupException $lastError */
        $lastError = $this->assertLastErrorIs(BulkCustomerGroupException::class, BulkCustomerGroupException::FAILED_BULK_DELETE);
        $errorsSummary = implode(' | ', array_map(fn (Throwable $e) => $e::class . ': ' . $e->getMessage(), $lastError->getExceptions()));

        Assert::assertCount($expectedErrorsCount, $lastError->getExceptions(), $errorsSummary);
        foreach ($lastError->getExceptions() as $exception) {
            Assert::assertInstanceOf(CannotDeleteGroupException::class, $exception, $errorsSummary);
            Assert::assertSame(CannotDeleteGroupException::GROUP_USED_AS_DEFAULT, $exception->getCode(), $errorsSummary);
        }
    }

    /**
     * @Then I should get an error that the customer group id is invalid
     */
    public function assertLastErrorIsInvalidId(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_ID);
    }

    /**
     * @Then customer group :customerGroupReference have the following values:
     */
    public function assertQueryCustomerGroupProperties($customerGroupReference, EditableCustomerGroup $expectedGroup)
    {
        Assert::assertEquals($expectedGroup, $this->getCustomerGroupForEditing($customerGroupReference));
    }

    /**
     * @Given customer group :customerGroupReference exists
     */
    public function assertCustomerGroupExists(string $customerGroupReference): void
    {
        $caughtException = null;
        try {
            $this->getCustomerGroupForEditing($customerGroupReference);
        } catch (GroupNotFoundException $e) {
            $caughtException = $e;
        }
        Assert::assertNull($caughtException, sprintf('Customer group %s was not found', $customerGroupReference));
    }

    /**
     * @Then customer group :customerGroupReference does not exist
     */
    public function assertCustomerGroupDoesNotExist(string $customerGroupReference): void
    {
        $caughtException = null;
        try {
            $this->getCustomerGroupForEditing($customerGroupReference);
        } catch (GroupNotFoundException $e) {
            $caughtException = $e;
        }
        Assert::assertNotNull($caughtException, sprintf('Customer group %s should not exist', $customerGroupReference));
    }

    /**
     * @Transform table:customer group,value
     *
     * @param TableNode $tableNode
     *
     * @return EditableCustomerGroup
     */
    public function transformEditableCustomerGroup(TableNode $tableNode): EditableCustomerGroup
    {
        $data = $this->localizeByRows($tableNode);

        return new EditableCustomerGroup(
            $this->referenceToId($data['reference_id']),
            $data['name'],
            new DecimalNumber($data['reduction']),
            PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']),
            PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrice']),
            $this->referencesToIds($data['shopIds'])
        );
    }

    /**
     * @param string $customerGroupReference
     *
     * @return EditableCustomerGroup
     */
    private function getCustomerGroupForEditing(string $customerGroupReference): EditableCustomerGroup
    {
        return $this->getQueryBus()->handle(new GetCustomerGroupForEditing($this->getSharedStorage()->get($customerGroupReference)));
    }
}
