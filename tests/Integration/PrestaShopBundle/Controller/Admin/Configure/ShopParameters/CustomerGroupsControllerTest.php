<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Configure\ShopParameters;

use Configuration;
use Group;
use Module;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Integration\Core\Form\IdentifiableObject\Handler\FormHandlerChecker;
use Tests\Integration\PrestaShopBundle\Controller\FormGridControllerTestCase;
use Tests\Integration\PrestaShopBundle\Controller\TestEntityDTO;
use Tests\Integration\Utility\LanguageTrait;
use Tests\Resources\Resetter\CustomerGroupResetter;
use Tests\Resources\Resetter\LanguageResetter;

class CustomerGroupsControllerTest extends FormGridControllerTestCase
{
    use LanguageTrait;

    private const DEFAULT_LANGUAGE_ID = 1;
    private const DEFAULT_SHOP_ID = 1;
    private const VISITORS_GROUP_ID = 1;
    private const GUESTS_GROUP_ID = 2;
    private const CUSTOMERS_GROUP_ID = 3;
    private const NON_EXISTING_GROUP_ID = 999999;
    private const MEN_CATEGORY_ID = 4;
    private const ART_CATEGORY_ID = 9;

    private const DEFAULT_GROUPS_FORM_BUTTON = 'form-default-groups-options-save-button';
    private const DEFAULT_GROUPS_FORM_NAME = 'customer-groups-default-groups';
    private const SAVE_BUTTON = 'save-button';

    private static int $wholesaleGroupId;
    private static int $secondWholesaleGroupId;
    private static int $retailGroupId;
    private static int $firstBulkGroupId;
    private static int $secondBulkGroupId;
    private static int $secondLanguageId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CustomerGroupResetter::resetCustomerGroups();

        /** @var CommandBusInterface $commandBus */
        $commandBus = self::bootKernel()->getContainer()->get('prestashop.core.command_bus');
        // A second language checks that the names left empty are filled with the default language one
        LanguageResetter::resetLanguages();
        self::$secondLanguageId = self::addLanguageByLocale('fr-FR');
        self::$wholesaleGroupId = self::addGroup($commandBus, 'Wholesale', '5', true);
        self::$secondWholesaleGroupId = self::addGroup($commandBus, 'Wholesale', '0', true);
        self::$retailGroupId = self::addGroup($commandBus, 'Retail', '0', false);
        self::$firstBulkGroupId = self::addGroup($commandBus, 'Bulk first', '0', true);
        self::$secondBulkGroupId = self::addGroup($commandBus, 'Bulk second', '0', true);
        self::ensureKernelShutdown();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        CustomerGroupResetter::resetCustomerGroups();
        LanguageResetter::resetLanguages();
    }

    public function testIndex(): void
    {
        $groups = $this->getEntitiesFromGrid();

        foreach ([self::VISITORS_GROUP_ID, self::GUESTS_GROUP_ID, self::CUSTOMERS_GROUP_ID, self::$wholesaleGroupId] as $groupId) {
            $this->assertCollectionContainsEntity($groups, $groupId);
        }

        /** @var TestEntityDTO $group */
        foreach ($groups as $group) {
            $isDefaultGroup = in_array($group->getId(), [self::VISITORS_GROUP_ID, self::GUESTS_GROUP_ID, self::CUSTOMERS_GROUP_ID], true);
            $this->assertSame(!$isDefaultGroup, $group->getVariable('hasBulkCheckbox'), sprintf('Bulk checkbox of group #%d', $group->getId()));
            $this->assertSame(!$isDefaultGroup, $group->getVariable('hasDeleteAction'), sprintf('Delete action of group #%d', $group->getId()));
        }
    }

    public function testIndexWithADefaultGroupThatNoLongerExists(): void
    {
        Configuration::updateGlobalValue('PS_GUEST_GROUP', self::NON_EXISTING_GROUP_ID);
        try {
            $this->client->request('GET', $this->generateGridUrl());
            $this->assertResponseIsSuccessful();
        } finally {
            Configuration::updateGlobalValue('PS_GUEST_GROUP', self::GUESTS_GROUP_ID);
        }
    }

    /**
     * @depends testIndex
     */
    public function testFilters(): void
    {
        $gridFilters = [
            ['customer_groups[id_group]' => self::$wholesaleGroupId],
            ['customer_groups[name]' => 'holesal'],
            ['customer_groups[reduction]' => 5],
            ['customer_groups[members]' => 0],
            ['customer_groups[show_prices]' => 1],
        ];

        foreach ($gridFilters as $testFilter) {
            $this->assertContains(
                self::$wholesaleGroupId,
                $this->getIds($this->getFilteredEntitiesFromGrid($testFilter)),
                sprintf('Filter %s should match the wholesale group', var_export($testFilter, true))
            );
            // The filters form keeps the previous values, so each filter is checked alone
            $this->resetGridFilters();
        }

        $notShowingPrices = $this->getFilteredEntitiesFromGrid(['customer_groups[show_prices]' => 0]);
        $this->assertCollectionContainsEntity($notShowingPrices, self::$retailGroupId);
        $this->assertNotContains(self::$wholesaleGroupId, $this->getIds($notShowingPrices));
        $this->resetGridFilters();

        // The id filter is an exact match: id 1 must not also match 10, 11...
        $this->assertSame([self::VISITORS_GROUP_ID], $this->getIds($this->getFilteredEntitiesFromGrid(['customer_groups[id_group]' => 1])));
        $this->resetGridFilters();

        $this->assertCount(0, $this->getFilteredEntitiesFromGrid(['customer_groups[id_group]' => self::NON_EXISTING_GROUP_ID]));
        $this->resetGridFilters();
    }

    /**
     * @depends testIndex
     */
    public function testDeletingDefaultGroupIsRefused(): void
    {
        $this->client->request('POST', $this->router->generate('admin_customer_groups_delete', ['groupId' => self::CUSTOMERS_GROUP_ID]));
        $crawler = $this->client->followRedirect();

        $this->assertStringContainsString('default group', $crawler->filter('.alert-danger .alert-text')->text());
        $this->assertCount(0, $crawler->filter('.alert-success .alert-text'));
        $this->assertCollectionContainsEntity($this->getEntitiesFromGrid(), self::CUSTOMERS_GROUP_ID);
    }

    /**
     * @depends testIndex
     */
    public function testDelete(): void
    {
        $this->client->disableReboot();

        $initialCount = $this->getEntitiesFromGrid()->count();
        $this->deleteEntityFromPage('admin_customer_groups_delete', ['groupId' => self::$retailGroupId]);

        $groups = $this->getEntitiesFromGrid();
        $this->assertCount($initialCount - 1, $groups);
        $this->assertNotContains(self::$retailGroupId, $this->getIds($groups));
    }

    /**
     * @depends testDelete
     */
    public function testBulkDeleteSkipsDefaultGroups(): void
    {
        $this->client->disableReboot();

        $indexCrawler = $this->client->request('GET', $this->router->generate('admin_customer_groups_index'));
        $bulkFieldName = rtrim((string) $indexCrawler->filter('#customer_groups_grid_table tbody input[type="checkbox"]')->first()->attr('name'), '[]');

        $this->client->request(
            'POST',
            $this->router->generate('admin_customer_groups_bulk_delete'),
            [$bulkFieldName => [self::$firstBulkGroupId, self::GUESTS_GROUP_ID, self::$secondBulkGroupId]]
        );
        $crawler = $this->client->followRedirect();
        $this->assertStringContainsString('default group', $crawler->filter('.alert-danger .alert-text')->text());

        $ids = $this->getIds($this->getEntitiesFromGrid());
        $this->assertContains(self::GUESTS_GROUP_ID, $ids);
        $this->assertNotContains(self::$firstBulkGroupId, $ids);
        $this->assertNotContains(self::$secondBulkGroupId, $ids);
    }

    /**
     * @depends testIndex
     */
    public function testBulkDeleteWithoutSelectionShowsAnInfo(): void
    {
        $this->client->request('POST', $this->router->generate('admin_customer_groups_bulk_delete'));
        $crawler = $this->client->followRedirect();

        $this->assertStringContainsString('select at least one element', $crawler->filter('.alert-info .alert-text')->text());
        $this->assertCount(0, $crawler->filter('.alert-danger .alert-text'));
    }

    /**
     * @depends testIndex
     */
    public function testSaveDefaultGroups(): void
    {
        $crawler = $this->saveDefaultCustomersGroup(self::$wholesaleGroupId);
        $this->assertCount(1, $crawler->filter('.alert-success .alert-text'));
        $this->assertSame((string) self::$wholesaleGroupId, $this->getDefaultCustomersGroupValue($crawler));

        // The new default group can no longer be deleted from the grid
        /** @var TestEntityDTO $group */
        foreach ($this->getEntitiesFromGrid() as $group) {
            if ($group->getId() === self::$wholesaleGroupId) {
                $this->assertFalse($group->getVariable('hasDeleteAction'));
            }
        }

        $crawler = $this->saveDefaultCustomersGroup(self::CUSTOMERS_GROUP_ID);
        $this->assertSame((string) self::CUSTOMERS_GROUP_ID, $this->getDefaultCustomersGroupValue($crawler));
    }

    public function testDefaultGroupChoicesKeepGroupsWithTheSameName(): void
    {
        $crawler = $this->client->request('GET', $this->generateGridUrl());
        $this->assertResponseIsSuccessful();

        $options = $crawler->filter(sprintf('select[name="%s[customers_group]"] option', self::DEFAULT_GROUPS_FORM_NAME));
        $choices = array_combine(
            $options->each(fn (Crawler $option): int => (int) $option->attr('value')),
            $options->each(fn (Crawler $option): string => trim($option->text()))
        );

        $this->assertSame(sprintf('Wholesale (%d)', self::$wholesaleGroupId), $choices[self::$wholesaleGroupId] ?? null);
        $this->assertSame(sprintf('Wholesale (%d)', self::$secondWholesaleGroupId), $choices[self::$secondWholesaleGroupId] ?? null);
    }

    /**
     * @depends testSaveDefaultGroups
     */
    public function testSavingInvalidDefaultGroupShowsAnError(): void
    {
        $crawler = $this->saveDefaultCustomersGroup(self::NON_EXISTING_GROUP_ID);

        $this->assertGreaterThan(0, $crawler->filter('.alert-danger .alert-text')->count());
        $this->assertCount(0, $crawler->filter('.alert-success .alert-text'));
        $this->assertSame((string) self::CUSTOMERS_GROUP_ID, $this->getDefaultCustomersGroupValue($crawler));
    }

    /**
     * @dataProvider getActionsHandledByLegacyController
     */
    public function testActionRedirectsToLegacyController(string $routeName, array $routeParameters, string $expectedLegacyAction): void
    {
        $featureFlagManager = $this->client->getContainer()->get(FeatureFlagManager::class);
        $featureFlagManager->enable('customer_group');

        try {
            $this->client->request('GET', $this->router->generate($routeName, $routeParameters));
            $this->assertResponseRedirects();

            $location = (string) $this->client->getResponse()->headers->get('Location');
            $this->assertStringContainsString('controller=AdminGroups', $location);
            $this->assertStringContainsString($expectedLegacyAction, $location);

            // The legacy URL must not be converted back to the migrated route, or the browser loops
            $this->client->request('GET', $location);
            $this->assertStringNotContainsString(
                strtok($this->router->generate($routeName, $routeParameters), '?'),
                (string) $this->client->getResponse()->headers->get('Location')
            );
        } finally {
            $featureFlagManager->disable('customer_group');
        }
    }

    public static function getActionsHandledByLegacyController(): iterable
    {
        yield 'view' => ['admin_customer_groups_view', ['groupId' => self::CUSTOMERS_GROUP_ID], 'viewgroup'];
    }

    /**
     * @dataProvider getLegacyLinksOfMigratedActions
     */
    public function testLegacyLinkOpensTheMigratedAction(array $legacyParameters, string $routeName, array $routeParameters): void
    {
        $featureFlagManager = $this->client->getContainer()->get(FeatureFlagManager::class);
        $featureFlagManager->enable('customer_group');

        try {
            $this->client->request('GET', '/admin-dev/index.php', ['controller' => 'AdminGroups'] + $legacyParameters);
            $this->assertResponseRedirects();
            $this->assertSame(
                parse_url($this->router->generate($routeName, $routeParameters), PHP_URL_PATH),
                parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH)
            );
        } finally {
            $featureFlagManager->disable('customer_group');
        }
    }

    public static function getLegacyLinksOfMigratedActions(): iterable
    {
        yield 'create' => [['addgroup' => ''], 'admin_customer_groups_create', []];
        yield 'edit' => [['updategroup' => '', 'id_group' => self::CUSTOMERS_GROUP_ID], 'admin_customer_groups_edit', ['groupId' => self::CUSTOMERS_GROUP_ID]];
    }

    public function testDisabledFeatureShowsOnlyTheWarning(): void
    {
        $configuration = $this->client->getContainer()->get('prestashop.adapter.legacy.configuration');
        $configuration->set('PS_GROUP_FEATURE_ACTIVE', 0);
        // Group::isFeatureActive() keeps the value in a static cache for the whole process
        Group::clearCachedValues();

        try {
            $crawler = $this->client->request('GET', $this->generateGridUrl());
            $this->assertResponseIsSuccessful();

            $warning = $crawler->filter('.alert-warning');
            $this->assertStringContainsString('This feature has been disabled', $warning->text());
            $this->assertStringContainsString('#optional_features', (string) $warning->filter('a')->attr('href'));
            $this->assertCount(0, $crawler->filter($this->getGridSelector()));
            $this->assertCount(0, $crawler->filter('#' . self::DEFAULT_GROUPS_FORM_BUTTON));
        } finally {
            $configuration->set('PS_GROUP_FEATURE_ACTIVE', 1);
            Group::clearCachedValues();
        }
    }

    public function testDisabledFeatureBlocksCreateAndEdit(): void
    {
        $this->client->disableReboot();
        $configuration = $this->client->getContainer()->get('prestashop.adapter.legacy.configuration');
        $configuration->set('PS_GROUP_FEATURE_ACTIVE', 0);
        Group::clearCachedValues();

        try {
            foreach ([$this->generateCreateUrl(), $this->generateEditUrl(['groupId' => self::CUSTOMERS_GROUP_ID])] as $url) {
                $crawler = $this->client->request('GET', $url);
                $this->assertResponseIsSuccessful();
                $this->assertStringContainsString('This feature has been disabled', $crawler->filter('.alert-warning')->text());
                $this->assertCount(0, $crawler->filter('#' . self::SAVE_BUTTON));
            }

            $this->client->request('POST', $this->generateCreateUrl(), ['customer_group' => ['name' => [self::DEFAULT_LANGUAGE_ID => 'Created while disabled']]]);
            $this->assertResponseIsSuccessful();
            $this->assertSame(0, $this->countGroupsNamed('Created while disabled'));

            $this->client->request('POST', $this->generateEditUrl(['groupId' => self::CUSTOMERS_GROUP_ID]), ['customer_group' => ['name' => [self::DEFAULT_LANGUAGE_ID => 'Edited while disabled']]]);
            $this->assertResponseIsSuccessful();
            $this->assertSame(0, $this->countGroupsNamed('Edited while disabled'));

            // An unknown group still goes back to the list
            $this->client->request('GET', $this->generateEditUrl(['groupId' => self::NON_EXISTING_GROUP_ID]));
            $this->assertResponseRedirects($this->router->generate('admin_customer_groups_index'));
        } finally {
            $configuration->set('PS_GROUP_FEATURE_ACTIVE', 1);
            Group::clearCachedValues();
        }
    }

    public function testCreateFormOnlyHasTheGroupFields(): void
    {
        $crawler = $this->client->request('GET', $this->generateCreateUrl());
        $this->assertResponseIsSuccessful();

        foreach (['name', 'reduction', 'price_display_method', 'show_prices'] as $field) {
            $this->assertGreaterThan(0, $crawler->filter(sprintf('[name^="customer_group[%s]"]', $field))->count(), sprintf('Field %s is missing', $field));
        }
        foreach (['category_reductions', 'category_reduction_picker', 'authorized_modules'] as $field) {
            $this->assertCount(0, $crawler->filter(sprintf('[name^="customer_group[%s]"]', $field)), sprintf('Field %s should only be on the edition', $field));
        }
    }

    public function testCreate(): int
    {
        $this->client->disableReboot();

        $groupId = $this->createEntityFromPage([
            'customer_group[name][1]' => 'Created from the form',
            'customer_group[reduction]' => '7.5',
            'customer_group[price_display_method]' => '1',
            'customer_group[show_prices]' => '0',
        ]);
        $this->assertResponseRedirects($this->router->generate('admin_customer_groups_index'));
        $this->assertCount(1, $this->client->followRedirect()->filter('.alert-success .alert-text'));

        $this->assertFormValuesFromPage(['groupId' => $groupId], [
            'customer_group[name][1]' => 'Created from the form',
            'customer_group[name][' . self::$secondLanguageId . ']' => 'Created from the form',
            'customer_group[reduction]' => '7.50',
            'customer_group[price_display_method]' => '1',
            'customer_group[show_prices]' => '0',
        ]);

        // A new group is authorized to use every installed module
        $crawler = $this->client->request('GET', $this->generateEditUrl(['groupId' => $groupId]));
        $moduleCheckboxes = $crawler->filter('input[name="customer_group[authorized_modules][]"]');
        $this->assertGreaterThan(0, $moduleCheckboxes->count());
        $this->assertSame($moduleCheckboxes->count(), $crawler->filter('input[name="customer_group[authorized_modules][]"]:checked')->count());

        return $groupId;
    }

    public function testInvalidValuesAreRefused(): void
    {
        $this->client->disableReboot();

        $this->fillAndSubmitEntityForm($this->generateCreateUrl(), [
            'customer_group[name][1]' => '',
            'customer_group[reduction]' => '150',
        ], self::SAVE_BUTTON);

        $this->assertResponseIsSuccessful();
        $crawler = $this->client->getCrawler();
        $form = $this->getFormByButton($crawler, self::SAVE_BUTTON);
        $this->assertSame('150.00', $form['customer_group[reduction]']->getValue());
        $this->assertStringContainsString(
            'required at least in your default language',
            $crawler->filter('#customer_group_name')->closest('.form-group')->filter('[role="alert"]')->text()
        );
        $this->assertStringContainsString(
            'The discount value is incorrect',
            $crawler->filter('#customer_group_reduction')->closest('.form-group')->filter('[role="alert"]')->text()
        );
    }

    /**
     * @depends testCreate
     */
    public function testEditCategoryReductionsAndModules(int $groupId): void
    {
        $this->client->disableReboot();
        $editUrl = $this->generateEditUrl(['groupId' => $groupId]);
        $bankwireId = (int) Module::getModuleIdByName('bankwire');

        // The rows are added by the JS from the collection prototype, so the request is built by hand
        $formValues = $this->getFormFromPage($editUrl, self::SAVE_BUTTON)->getPhpValues();
        $formValues['customer_group']['category_reductions'] = [
            ['category_id' => (string) self::MEN_CATEGORY_ID, 'reduction' => '10'],
            ['category_id' => (string) self::ART_CATEGORY_ID, 'reduction' => '2.5'],
        ];
        $formValues['customer_group']['authorized_modules'] = [(string) $bankwireId];
        $this->client->request('POST', $editUrl, $formValues);
        $this->assertResponseRedirects($this->router->generate('admin_customer_groups_index'));

        $crawler = $this->client->request('GET', $editUrl);
        $rows = $crawler->filter('.js-category-reduction-row');
        $this->assertCount(2, $rows);
        $this->assertSame((string) self::MEN_CATEGORY_ID, $rows->eq(0)->filter('.js-category-reduction-category-id')->attr('value'));
        $this->assertSame('10.00', $rows->eq(0)->filter('input[name$="[reduction]"]')->attr('value'));
        $this->assertStringContainsString('Men', $rows->eq(0)->filter('.js-category-reduction-breadcrumb')->text());
        $this->assertSame(
            $this->router->generate('admin_categories_edit', ['categoryId' => self::MEN_CATEGORY_ID]),
            $rows->eq(0)->filter('.js-category-reduction-breadcrumb a')->last()->attr('href')
        );
        $this->assertSame('2.50', $rows->eq(1)->filter('input[name$="[reduction]"]')->attr('value'));
        $this->assertSame([(string) $bankwireId], $crawler->filter('input[name="customer_group[authorized_modules][]"]:checked')->each(
            static fn (Crawler $checkbox): string => (string) $checkbox->attr('value')
        ));

        // Removing the rows (and unchecking every module) empties them
        $formValues = $this->getFormFromPage($editUrl, self::SAVE_BUTTON)->getPhpValues();
        unset($formValues['customer_group']['category_reductions'], $formValues['customer_group']['authorized_modules']);
        $this->client->request('POST', $editUrl, $formValues);
        $this->assertResponseRedirects();

        $crawler = $this->client->request('GET', $editUrl);
        $this->assertCount(0, $crawler->filter('.js-category-reduction-row'));
        $this->assertCount(0, $crawler->filter('input[name="customer_group[authorized_modules][]"]:checked'));
    }

    /**
     * @depends testCreate
     */
    public function testDuplicateCategoryReductionIsRefused(int $groupId): void
    {
        $this->client->disableReboot();
        $editUrl = $this->generateEditUrl(['groupId' => $groupId]);

        $formValues = $this->getFormFromPage($editUrl, self::SAVE_BUTTON)->getPhpValues();
        $formValues['customer_group']['category_reductions'] = [
            ['category_id' => (string) self::MEN_CATEGORY_ID, 'reduction' => '10'],
            ['category_id' => (string) self::MEN_CATEGORY_ID, 'reduction' => '20'],
        ];
        $crawler = $this->client->request('POST', $editUrl, $formValues);

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('This category already exists for this group.', $crawler->filter('.alert-danger .alert-text')->text());
        $this->assertCount(2, $crawler->filter('.js-category-reduction-row'));
    }

    /**
     * @depends testCreate
     */
    public function testInvalidCategoryIdIsRefused(int $groupId): void
    {
        $this->client->disableReboot();
        $editUrl = $this->generateEditUrl(['groupId' => $groupId]);

        // The category id is a hidden field: only a tampered request sends 0, an unknown one is a category deleted
        // while the form was open
        foreach (['0', '999999'] as $categoryId) {
            $formValues = $this->getFormFromPage($editUrl, self::SAVE_BUTTON)->getPhpValues();
            $formValues['customer_group']['category_reductions'] = [
                ['category_id' => $categoryId, 'reduction' => '10'],
            ];
            $languageId = array_key_first($formValues['customer_group']['name']);
            $savedName = $formValues['customer_group']['name'][$languageId];
            $formValues['customer_group']['name'][$languageId] = 'Renamed with an invalid category';
            $crawler = $this->client->request('POST', $editUrl, $formValues);

            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString('Wrong category ID.', $crawler->filter('.alert-danger .alert-text')->text());
            // Nothing is saved
            $crawler = $this->client->request('GET', $editUrl);
            $this->assertSame($savedName, $crawler->filter(sprintf('input[name="customer_group[name][%d]"]', $languageId))->attr('value'));
        }
    }

    public function testEditingUnknownGroupRedirectsToTheList(): void
    {
        $this->client->request('GET', $this->generateEditUrl(['groupId' => self::NON_EXISTING_GROUP_ID]));
        $this->assertResponseRedirects($this->router->generate('admin_customer_groups_index'));
    }

    protected function getFilterSearchButtonSelector(): string
    {
        return 'customer_groups[actions][search]';
    }

    protected function generateGridUrl(array $routeParams = []): string
    {
        if (empty($routeParams)) {
            $routeParams = [
                'customer_groups[offset]' => 0,
                'customer_groups[limit]' => 100,
            ];
        }

        return $this->router->generate('admin_customer_groups_index', $routeParams);
    }

    protected function generateCreateUrl(): string
    {
        return $this->router->generate('admin_customer_groups_create');
    }

    protected function getCreateSubmitButtonSelector(): string
    {
        return self::SAVE_BUTTON;
    }

    protected function getFormHandlerChecker(): FormHandlerChecker
    {
        /** @var FormHandlerChecker $checker */
        $checker = $this->client->getContainer()->get('prestashop.core.form.identifiable_object.handler.customer_group_form_handler');

        return $checker;
    }

    protected function generateEditUrl(array $routeParams): string
    {
        return $this->router->generate('admin_customer_groups_edit', $routeParams);
    }

    protected function getEditSubmitButtonSelector(): string
    {
        return self::SAVE_BUTTON;
    }

    protected function getGridSelector(): string
    {
        return '#customer_groups_grid_table';
    }

    protected function parseEntityFromRow(Crawler $tr, int $i): TestEntityDTO
    {
        $groupId = (int) trim($tr->filter('.column-id_group')->text());
        $deleteUrl = $this->router->generate('admin_customer_groups_delete', ['groupId' => $groupId]);

        return new TestEntityDTO(
            $groupId,
            [
                'hasBulkCheckbox' => $tr->filter('.js-bulk-action-checkbox')->count() > 0,
                'hasDeleteAction' => $tr->filter(sprintf('[data-url^="%s"]', strtok($deleteUrl, '?')))->count() > 0,
            ]
        );
    }

    private static function addGroup(CommandBusInterface $commandBus, string $name, string $reduction, bool $showPrices): int
    {
        /** @var GroupId $groupId */
        $groupId = $commandBus->handle(new AddCustomerGroupCommand(
            [self::DEFAULT_LANGUAGE_ID => $name],
            new DecimalNumber($reduction),
            false,
            $showPrices,
            [self::DEFAULT_SHOP_ID]
        ));

        return $groupId->getValue();
    }

    private function saveDefaultCustomersGroup(int $groupId): Crawler
    {
        $this->client->disableReboot();

        $crawler = $this->client->request('GET', $this->generateGridUrl());
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton(self::DEFAULT_GROUPS_FORM_BUTTON)->form();
        $form->disableValidation();
        $form[self::DEFAULT_GROUPS_FORM_NAME . '[customers_group]'] = (string) $groupId;

        $this->client->submit($form);

        return $this->client->followRedirect();
    }

    private function getDefaultCustomersGroupValue(Crawler $crawler): string
    {
        return (string) $crawler->selectButton(self::DEFAULT_GROUPS_FORM_BUTTON)->form()[self::DEFAULT_GROUPS_FORM_NAME . '[customers_group]']->getValue();
    }

    /**
     * @return int[]
     */
    private function getIds(iterable $groups): array
    {
        $ids = [];
        foreach ($groups as $group) {
            $ids[] = $group->getId();
        }

        return $ids;
    }

    private function countGroupsNamed(string $name): int
    {
        $container = $this->client->getContainer();

        return (int) $container->get('doctrine.dbal.default_connection')->createQueryBuilder()
            ->select('COUNT(*)')
            ->from($container->getParameter('database_prefix') . 'group_lang', 'gl')
            ->where('gl.name = :name')
            ->setParameter('name', $name)
            ->executeQuery()
            ->fetchOne();
    }
}
