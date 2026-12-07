<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain\Product;

use Behat\Gherkin\Node\TableNode;
use Cart;
use Configuration;
use CustomizationField as LegacyCustomizationField;
use Language;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\Command\RemoveAllCustomizationFieldsFromProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\Command\SetProductCustomizationFieldsCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\Exception\CustomizationFieldConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\QueryResult\CustomizationField;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\ValueObject\CustomizationFieldId;
use PrestaShop\PrestaShop\Core\Domain\Product\Customization\ValueObject\CustomizationFieldType;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Product;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;

class UpdateCustomizationFieldsFeatureContext extends AbstractProductFeatureContext
{
    /**
     * @When I update product :productReference with following customization fields:
     *
     * @param string $productReference
     * @param TableNode $table
     */
    public function updateCustomizationFieldsForDefaultShop(string $productReference, TableNode $table): void
    {
        $this->updateCustomizationFields($productReference, $table, ShopConstraint::shop($this->getDefaultShopId()));
    }

    /**
     * @When I update product :productReference with following customization fields for shop :shopReference:
     *
     * @param string $productReference
     * @param string $shopReference
     * @param TableNode $table
     */
    public function updateCustomizationFieldsForShop(string $productReference, TableNode $table, string $shopReference): void
    {
        $this->updateCustomizationFields($productReference, $table, ShopConstraint::shop((int) $this->getSharedStorage()->get($shopReference)));
    }

    /**
     * @When I update product :productReference with following customization fields for shops :shopReferences:
     *
     * @param string $productReference
     * @param string $shopReferences
     * @param TableNode $table
     */
    public function updateCustomizationFieldsForShopCollection(string $productReference, TableNode $table, string $shopReferences): void
    {
        $this->updateCustomizationFields($productReference, $table, ShopCollection::shops($this->referencesToIds($shopReferences)));
    }

    /**
     * @When I update product :productReference customization field name with text containing :nameLength symbols
     *
     * @param string $productReference
     * @param int $nameLength
     */
    public function addCustomizationFieldWithTooLongName(string $productReference, int $nameLength): void
    {
        $fieldsForUpdate = [];
        foreach (Language::getIDs() as $langId) {
            $langId = (int) $langId;
            $fieldsForUpdate[] = [
                'id' => null,
                'type' => CustomizationFieldType::TYPE_TEXT,
                'is_required' => false,
                'added_by_module' => false,
                'localized_names' => [
                    $langId => PrimitiveUtils::generateRandomString($nameLength),
                ],
            ];
        }

        try {
            $this->updateProductCustomizationFields($productReference, ['name'], $fieldsForUpdate, ShopConstraint::shop($this->getDefaultShopId()));
        } catch (ProductException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Given product :productReference requires customization
     *
     * @param string $productReference
     */
    public function setProductRequiresCustomization(string $productReference): void
    {
        $defaultLangId = (int) Language::getIdByIso('en');
        $this->updateProductCustomizationFields(
            $productReference,
            ['required_customization_field'],
            [
                [
                    'id' => null,
                    'type' => CustomizationFieldType::TYPE_TEXT,
                    'localized_names' => [$defaultLangId => 'Required customization'],
                    'is_required' => true,
                    'added_by_module' => false,
                ],
            ],
            ShopConstraint::shop($this->getDefaultShopId())
        );
    }

    /**
     * @When I remove all customization fields from product :productReference
     *
     * @param string $productReference
     */
    public function updateCustomizationFieldsWithEmptyArray(string $productReference): void
    {
        try {
            $this->getCommandBus()->handle(new RemoveAllCustomizationFieldsFromProductCommand(
                $this->getSharedStorage()->get($productReference)
            ));
        } catch (ProductException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Given customization field :fieldReference of product :productReference is used in a cart
     */
    public function useCustomizationFieldInCart(string $fieldReference, string $productReference): void
    {
        $cart = new Cart();
        $cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
        $cart->id_lang = $this->getDefaultLangId();
        $cart->id_shop = $this->getDefaultShopId();
        $cart->add();

        $customizationId = $cart->addTextFieldToProduct(
            $this->getSharedStorage()->get($productReference),
            $this->getSharedStorage()->get($fieldReference),
            Product::CUSTOMIZE_TEXTFIELD,
            'customized text',
            true
        );
        Assert::assertNotFalse($customizationId, sprintf('Could not use customization field "%s" in a cart', $fieldReference));
    }

    /**
     * @Then customization field :fieldReference should be soft deleted
     */
    public function assertCustomizationFieldIsSoftDeleted(string $fieldReference): void
    {
        $customizationField = new LegacyCustomizationField($this->getSharedStorage()->get($fieldReference));

        Assert::assertNotNull($customizationField->id, sprintf('Customization field "%s" was deleted instead of being soft deleted', $fieldReference));
        Assert::assertTrue((bool) $customizationField->is_deleted, sprintf('Customization field "%s" is not soft deleted', $fieldReference));
    }

    /**
     * @Then customization field :fieldReference should not exist
     */
    public function assertCustomizationFieldDoesNotExist(string $fieldReference): void
    {
        $customizationField = new LegacyCustomizationField($this->getSharedStorage()->get($fieldReference));

        Assert::assertNull($customizationField->id, sprintf('Customization field "%s" still exists', $fieldReference));
    }

    /**
     * @Then /^product "(.+)" should (not be customizable|allow customization|require customization)$/
     *
     * @param string $productReference
     * @param string $customizability
     */
    public function assertCustomizabilityForDefaultShop(string $productReference, string $customizability): void
    {
        $this->assertCustomizability($productReference, $customizability, $this->getDefaultShopId());
    }

    /**
     * @Then /^product "(.+)" should (not be customizable|allow customization|require customization) for shops "(.+)"$/
     *
     * @param string $productReference
     * @param string $customizability
     */
    public function assertCustomizabilityForShops(string $productReference, string $customizability, string $shopReferences): void
    {
        foreach (explode(',', $shopReferences) as $shopReference) {
            $this->assertCustomizability($productReference, $customizability, (int) $this->getSharedStorage()->get(trim($shopReference)));
        }
    }

    /**
     * @Then product :productReference should have following customization fields:
     *
     * @param string $productReference
     * @param TableNode $table
     */
    public function assertCustomizationFieldsForDefaultShop(string $productReference, TableNode $table): void
    {
        $this->assertCustomizationFields($productReference, $table, ShopConstraint::shop($this->getDefaultShopId()));
    }

    /**
     * @Then product :productReference should have following customization fields for shop(s) :shopReferences:
     *
     * @param string $productReference
     * @param TableNode $table
     */
    public function assertCustomizationFieldsForShops(string $productReference, TableNode $table, string $shopReferences): void
    {
        foreach (explode(',', $shopReferences) as $shopReference) {
            $this->assertCustomizationFields($productReference, $table, ShopConstraint::shop((int) $this->getSharedStorage()->get(trim($shopReference))));
        }
    }

    /**
     * @Then product :productReference should have :expectedCount customizable :customizationType field(s)
     *
     * @param string $productReference
     * @param int $expectedCount
     * @param string $customizationType
     */
    public function assertCustomizationOptionsForDefaultShop(string $productReference, int $expectedCount, string $customizationType): void
    {
        $this->assertCustomizationOptions($productReference, $expectedCount, $customizationType, $this->getDefaultShopId());
    }

    /**
     * @Then product :productReference should have :expectedCount customizable :customizationType field(s) for shop(s) :shopReferences
     *
     * @param string $productReference
     * @param int $expectedCount
     * @param string $customizationType
     */
    public function assertCustomizationOptionsForShops(string $productReference, int $expectedCount, string $customizationType, string $shopReferences): void
    {
        foreach (explode(',', $shopReferences) as $shopReference) {
            $this->assertCustomizationOptions($productReference, $expectedCount, $customizationType, (int) $this->getSharedStorage()->get(trim($shopReference)));
        }
    }

    /**
     * @Then I should get error that product customization field name is invalid
     */
    public function assertCustomizationFieldNameError(): void
    {
        $this->assertLastErrorIs(
            CustomizationFieldConstraintException::class,
            CustomizationFieldConstraintException::INVALID_NAME
        );
    }

    private function updateCustomizationFields(string $productReference, TableNode $table, ShopConstraint $shopConstraint): void
    {
        $customizationFields = $this->localizeByColumns($table);
        $fieldsForUpdate = [];
        $fieldReferences = [];

        foreach ($customizationFields as $customizationField) {
            $addedByModule = isset($customizationField['added by module']) && PrimitiveUtils::castStringBooleanIntoBoolean($customizationField['added by module']);
            $fieldReference = $customizationField['reference'];
            $id = $this->getSharedStorage()->exists($fieldReference) ? $this->getSharedStorage()->get($fieldReference) : null;

            $fieldReferences[] = $fieldReference;
            $fieldsForUpdate[] = [
                'id' => $id,
                'type' => $customizationField['type'] === 'file' ? CustomizationFieldType::TYPE_FILE : CustomizationFieldType::TYPE_TEXT,
                'localized_names' => $customizationField['name'],
                'is_required' => PrimitiveUtils::castStringBooleanIntoBoolean($customizationField['is required']),
                'added_by_module' => $addedByModule,
            ];
        }

        $this->updateProductCustomizationFields(
            $productReference,
            $fieldReferences,
            $fieldsForUpdate,
            $shopConstraint
        );
    }

    /**
     * @param string $productReference
     * @param array $fieldReferences
     * @param array $fieldsForUpdate
     */
    private function updateProductCustomizationFields(string $productReference, array $fieldReferences, array $fieldsForUpdate, ShopConstraint $shopConstraint): void
    {
        try {
            $newCustomizationFieldIds = $this->getCommandBus()->handle(new SetProductCustomizationFieldsCommand(
                $this->getSharedStorage()->get($productReference),
                $fieldsForUpdate,
                $shopConstraint
            ));

            Assert::assertSameSize(
                $fieldReferences,
                $newCustomizationFieldIds,
                'Cannot set references in shared storage. References and actual customization fields doesn\'t match.'
            );

            /** @var CustomizationFieldId $customizationFieldId */
            foreach ($newCustomizationFieldIds as $key => $customizationFieldId) {
                $this->getSharedStorage()->set($fieldReferences[$key], $customizationFieldId->getValue());
            }
        } catch (ProductException $e) {
            $this->setLastException($e);
        }
    }

    private function assertCustomizationFields(string $productReference, TableNode $table, ShopConstraint $shopConstraint): void
    {
        $data = $this->localizeByColumns($table);
        /** @var CustomizationField[] $actualFields */
        $actualFields = $this->getProductCustomizationFields($productReference, $shopConstraint);
        $notFoundExpectedFields = [];

        // Assign new references if defined
        foreach ($data as $index => $expectedField) {
            if (!isset($expectedField['new reference'])) {
                break;
            }

            // If a new reference is being set we match it with the same order as the returned data
            if (!$this->getSharedStorage()->exists($expectedField['new reference'])) {
                $actualField = $actualFields[$index];
                $this->getSharedStorage()->set($expectedField['new reference'], $actualField->getCustomizationFieldId());
                // New reference becomes the expected reference for the second loop
                $data[$index]['reference'] = $expectedField['new reference'];
            }
        }

        foreach ($data as $expectedField) {
            $expectedId = $this->getSharedStorage()->get($expectedField['reference']);
            $foundExpectedField = false;

            foreach ($actualFields as $key => $actualField) {
                if ($expectedId === $actualField->getCustomizationFieldId()) {
                    $foundExpectedField = true;
                    $expectedType = $expectedField['type'] === 'file' ? CustomizationFieldType::TYPE_FILE : CustomizationFieldType::TYPE_TEXT;
                    $expectedRequired = PrimitiveUtils::castStringBooleanIntoBoolean($expectedField['is required']);
                    Assert::assertEquals($expectedType, $actualField->getType(), 'Unexpected customization type');
                    Assert::assertEquals(
                        $expectedField['name'],
                        $actualField->getLocalizedNames(),
                        sprintf('Unexpected product "%s" customization field name', $productReference)
                    );

                    if ($expectedRequired !== $actualField->isRequired()) {
                        throw new RuntimeException(
                            sprintf(
                                'Expected customization field #%d to be %s',
                                $expectedId,
                                $expectedRequired ? 'required' : 'not required'
                            )
                        );
                    }

                    if (isset($expectedField['added by module'])) {
                        $expectedByModule = PrimitiveUtils::castStringBooleanIntoBoolean($expectedField['added by module']);
                        if ($expectedByModule !== $actualField->isAddedByModule()) {
                            throw new RuntimeException(
                                sprintf(
                                    'Expected customization field #%d to be added %s',
                                    $actualField->getCustomizationFieldId(),
                                    $expectedByModule ? 'by module' : 'not by module'
                                )
                            );
                        }
                    }
                    // unset this asserted customization field so we can check if there any left after loop
                    unset($actualFields[$key]);

                    continue;
                }
            }

            if (!$foundExpectedField) {
                $notFoundExpectedFields[] = $expectedField;
            }
        }

        if (!empty($notFoundExpectedFields)) {
            throw new RuntimeException(sprintf(
                'Following customization fields were not found for product %s: %s',
                $productReference,
                var_export($notFoundExpectedFields, true)
            ));
        }

        if (!empty($actualFields)) {
            throw new RuntimeException(sprintf(
                'Product "%s" contains unexpected customization fields: %s',
                $productReference,
                var_export($actualFields, true)
            ));
        }
    }

    private function assertCustomizability(string $productReference, string $customizability, int $shopId): void
    {
        $customizationOptions = $this->getProductForEditing($productReference, $shopId)->getCustomizationOptions();

        switch ($customizability) {
            case 'not be customizable':
                Assert::assertTrue(
                    $customizationOptions->isNotCustomizable(),
                    sprintf('Expected product "%s" to be not customizable', $productReference)
                );

                break;
            case 'allow customization':
                Assert::assertTrue(
                    $customizationOptions->allowsCustomization(),
                    sprintf('Expected product "%s" to allow customization', $productReference)
                );

                break;
            case 'require customization':
                Assert::assertTrue(
                    $customizationOptions->requiresCustomization(),
                    sprintf('Expected product "%s" to require customization', $productReference)
                );

                break;
            default:
                throw new RuntimeException(sprintf('Invalid customizability "%s" provided in test scenario', $customizability));
        }
    }

    private function assertCustomizationOptions(string $productReference, int $expectedCount, string $customizationType, int $shopId): void
    {
        if (!in_array($customizationType, array_keys(CustomizationFieldType::AVAILABLE_TYPES))) {
            throw new RuntimeException(sprintf('Invalid customization type "%s" provided in test scenario', $customizationType));
        }

        $productForEditing = $this->getProductForEditing($productReference, $shopId);

        if ('file' === $customizationType) {
            Assert::assertEquals(
                $expectedCount,
                $productForEditing->getCustomizationOptions()->getAvailableFileCustomizationsCount(),
                'Unexpected customizable file fields count'
            );
        } else {
            Assert::assertEquals(
                $expectedCount,
                $productForEditing->getCustomizationOptions()->getAvailableTextCustomizationsCount(),
                'Unexpected customizable text fields count'
            );
        }
    }
}
