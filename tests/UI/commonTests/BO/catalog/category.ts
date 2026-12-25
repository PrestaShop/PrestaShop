import testContext from '@utils/testContext';
import {expect} from 'chai';

import {
  boCategoriesPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  type CategoryFilter,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

let browserContext: BrowserContext;
let page: Page;
let numberOfCategories: number;

/**
 * Function to bulk delete categories
 * @param categoryData {CategoryFilter} Category to delete
 * @param baseContext {string} String to identify the test
 */
function bulkDeleteCategoriesTest(
  categoryData: CategoryFilter,
  baseContext: string = 'commonTests-bulkDeleteCategoriesTest',
): void {
  describe(`POST-TEST: Bulk delete categories (filtered by ${categoryData.filterBy} "${categoryData.value}")`, () => {
    // before and after functions
    before(async ({browser}) => {
      browserContext = await utilsPlaywright.createBrowserContext(browser);
      page = await utilsPlaywright.newTab(browserContext);
    });

    after(async () => {
      await utilsPlaywright.closeBrowserContext(browserContext);
    });

    it('should login in BO', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Catalog > Categories\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToCategoriesPageToCheckImport', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.categoriesLink,
      );
      await boCategoriesPage.closeSfToolBar(page);

      const pageTitle = await boCategoriesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCategoriesPage.pageTitle);
    });

    it('should reset filter and get number of categories', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetFirst', baseContext);

      numberOfCategories = await boCategoriesPage.resetAndGetNumberOfLines(page);
      expect(numberOfCategories).to.be.above(0);
    });

    it('should filter list by Name \'category\'', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterCategoriesTable', baseContext);

      await boCategoriesPage.filterCategories(page, 'input', categoryData.filterBy, categoryData.value);

      const textColumn = await boCategoriesPage.getTextColumnFromTableCategories(page, 1, categoryData.filterBy);
      expect(textColumn).to.contains(categoryData.value);
    });

    it('should delete categories', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'bulkDelete', baseContext);

      const deleteTextResult = await boCategoriesPage.deleteCategoriesBulkActions(page);
      expect(deleteTextResult).to.be.equal(boCategoriesPage.successfulMultiDeleteMessage);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetAfterDelete', baseContext);

      const numberOfCategoriesAfterReset = await boCategoriesPage.resetAndGetNumberOfLines(page);
      expect(numberOfCategoriesAfterReset).to.be.below(numberOfCategories);
    });
  });
}

export default bulkDeleteCategoriesTest;
