// Import utils
import testContext from '@utils/testContext';

import {expect} from 'chai';
import {
  boDashboardPage,
  boLoginPage,
  boPerformancePage,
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

let browserContext: BrowserContext;
let page: Page;

/**
 * Function to clear cache
 * @param baseContext {string} String to identify the test
 */
function deleteCacheTest(baseContext: string = 'commonTests-deleteCache'): void {
  describe('PRE-TEST: Delete cache', () => {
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

    it('should go to \'Advanced Parameters > Performance\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToPerformancePage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.performanceLink,
      );
      await boPerformancePage.closeSfToolBar(page);

      const pageTitle = await boPerformancePage.getPageTitle(page);
      expect(pageTitle).to.contains(boPerformancePage.pageTitle);
    });

    it('should clear cache', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'clearCache', baseContext);

      const successMessage = await boPerformancePage.clearCache(page);
      expect(successMessage).to.equal(boPerformancePage.clearCacheSuccessMessage);
    });
  });
}

export default deleteCacheTest;
