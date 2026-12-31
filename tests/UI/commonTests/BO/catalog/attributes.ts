import {expect} from 'chai';
import testContext from '@utils/testContext';

import {
  boAttributesPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

/**
 * Function to delete attribute
 * @param attributeName {string}
 * @param baseContext {string} String to identify the test
 */
function opsBulkDeleteAttributes(attributeName: string, baseContext: string = 'commonTests-opsDeleteAttribute'): void {
  describe('Delete attribute', () => {
    let browserContext: BrowserContext;
    let page: Page;
    let numberOfAttributes: number = 0;
    let numberOfAttributesToDelete: number = 0;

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

    it('should go to \'Catalog > Attributes & Features\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToAttributesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.attributesAndFeaturesLink,
      );
      await boAttributesPage.closeSfToolBar(page);

      const pageTitle = await boAttributesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boAttributesPage.pageTitle);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetFilterBefore', baseContext);

      numberOfAttributes = await boAttributesPage.resetAndGetNumberOfLines(page);
      expect(numberOfAttributes).to.gt(0);
    });

    it(`should filter by attribute name '${attributeName}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterToBulkDelete', baseContext);

      await boAttributesPage.filterTable(page, 'name', attributeName);

      numberOfAttributesToDelete = await boAttributesPage.getNumberOfElementInGrid(page);
      expect(numberOfAttributesToDelete).to.be.above(0);
    });

    it('should delete attributes by Bulk Actions and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'bulkDeleteFeatures', baseContext);

      const textResult = await boAttributesPage.bulkDeleteAttributes(page);
      expect(textResult).to.be.contains(boAttributesPage.successfulDeleteMessage);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetFilterAfter', baseContext);

      const numberOfAttributesAfterDelete = await boAttributesPage.resetAndGetNumberOfLines(page);
      expect(numberOfAttributesAfterDelete).to.equal(numberOfAttributes - numberOfAttributesToDelete);
    });
  });
}

export default opsBulkDeleteAttributes;
