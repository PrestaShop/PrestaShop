import testContext from '@utils/testContext';
import {expect} from 'chai';

import {
  boDashboardPage,
  boLoginPage,
  boMerchandiseReturnsPage,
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
 * Function to enable merchandise returns
 * @param baseContext {string} String to identify the test
 */
function enableMerchandiseReturns(baseContext: string = 'commonTests-enableMerchandiseReturnsTest'): void {
  describe('PRE-TEST: Enable merchandise returns', () => {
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

    it('should go to \'Customer Service > Merchandise Returns\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToMerchandiseReturnsPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.customerServiceParentLink,
        boDashboardPage.merchandiseReturnsLink,
      );
      await boMerchandiseReturnsPage.closeSfToolBar(page);

      const pageTitle = await boMerchandiseReturnsPage.getPageTitle(page);
      expect(pageTitle).to.contains(boMerchandiseReturnsPage.pageTitle);
    });

    it('should enable merchandise returns', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'enableReturns', baseContext);

      const result = await boMerchandiseReturnsPage.setOrderReturnStatus(page, true);
      expect(result).to.contains(boMerchandiseReturnsPage.successfulUpdateMessage);
    });
  });
}

/**
 * Function to disable merchandise returns
 * @param baseContext {string} String to identify the test
 */
function disableMerchandiseReturns(baseContext: string = 'commonTests-disableMerchandiseReturnsTest'): void {
  describe('POST-TEST: Disable merchandise returns', () => {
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

    it('should go to \'Customer Service > Merchandise Returns\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToMerchandiseReturnsPageToDisable', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.customerServiceParentLink,
        boDashboardPage.merchandiseReturnsLink,
      );

      const pageTitle = await boMerchandiseReturnsPage.getPageTitle(page);
      expect(pageTitle).to.contains(boMerchandiseReturnsPage.pageTitle);
    });

    it('should disable merchandise returns', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'disableReturns', baseContext);

      const result = await boMerchandiseReturnsPage.setOrderReturnStatus(page, false);
      expect(result).to.contains(boMerchandiseReturnsPage.successfulUpdateMessage);
    });
  });
}

export {enableMerchandiseReturns, disableMerchandiseReturns};
