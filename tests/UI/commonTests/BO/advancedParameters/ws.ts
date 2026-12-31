import testContext from '@utils/testContext';
import {expect} from 'chai';

import {
  boDashboardPage,
  boLoginPage,
  boWebservicesPage,
  boWebservicesCreatePage,
  type BrowserContext,
  FakerWebservice,
  type Page,
  utilsPlaywright,
  type WebservicePermission,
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
 * Set Webservice Status
 * @param status {boolean} Status of the webservice
 * @param baseContext {string} String to identify the test
 */
function setWebserviceStatus(status: boolean, baseContext: string = 'commonTests-setWebserviceStatus'): void {
  describe(`${status ? 'Enable' : 'Disable'} the Webservice`, () => {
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

    it('should go to \'Advanced Parameters > Webservice\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToAdvParametersWebservice', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.webserviceLink,
      );
      await boWebservicesPage.closeSfToolBar(page);

      const pageTitle = await boWebservicesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boWebservicesPage.pageTitle);
    });

    it(`should ${status ? 'enable' : 'disable'} the webservice`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'setWebserviceStatus', baseContext);

      const textResult = await boWebservicesPage.setWebserviceStatus(page, status);
      expect(textResult).to.contains(boWebservicesPage.successfulUpdateMessage);
    });
  });
}

function addWebserviceKey(
  keyDescription: string,
  keyPermissions: WebservicePermission[],
  baseContext: string = 'commonTests-addWebserviceKey',
): void {
  describe(`Add a new webservice key named "${keyDescription}"`, () => {
    let numberOfWebserviceKeys: number = 0;

    const webserviceData: FakerWebservice = new FakerWebservice({
      keyDescription,
      permissions: keyPermissions,
    });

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

    it('should go to \'Advanced Parameters > Webservice\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToWebservicePage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.webserviceLink,
      );
      await boWebservicesPage.closeSfToolBar(page);

      const pageTitle = await boWebservicesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boWebservicesPage.pageTitle);
    });

    it('should reset all filters and get number of webservices', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'firstReset', baseContext);

      numberOfWebserviceKeys = await boWebservicesPage.resetAndGetNumberOfLines(page);
      expect(numberOfWebserviceKeys).to.be.greaterThanOrEqual(0);
    });

    it('should go to add new webservice key page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToAddNewWebserviceKeyPage', baseContext);

      await boWebservicesPage.goToAddNewWebserviceKeyPage(page);

      const pageTitle = await boWebservicesCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boWebservicesCreatePage.pageTitleCreate);
    });

    it('should create webservice key and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'createWebserviceKey', baseContext);

      const textResult = await boWebservicesCreatePage.createEditWebservice(page, webserviceData);
      expect(textResult).to.equal(boWebservicesCreatePage.successfulCreationMessage);

      const numberOfWebserviceKeysAfterCreation = await boWebservicesPage.getNumberOfElementInGrid(page);
      expect(numberOfWebserviceKeysAfterCreation).to.be.eq(numberOfWebserviceKeys + 1);
    });
  });
}
function removeWebserviceKey(keyDescription: string, baseContext: string = 'commonTests-removeWebserviceKey'): void {
  describe(`Remove a new webservice key named "${keyDescription}"`, () => {
    let numberOfWebserviceKeys: number = 0;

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

    it('should go to \'Advanced Parameters > Webservice\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToWebservicePage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.webserviceLink,
      );
      await boWebservicesPage.closeSfToolBar(page);

      const pageTitle = await boWebservicesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boWebservicesPage.pageTitle);
    });

    it('should reset all filters and get number of webservices', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'firstReset', baseContext);

      numberOfWebserviceKeys = await boWebservicesPage.resetAndGetNumberOfLines(page);
      expect(numberOfWebserviceKeys).to.be.greaterThanOrEqual(1);
    });

    it('should filter list by key description', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterBeforeDelete', baseContext);

      await boWebservicesPage.filterWebserviceTable(
        page,
        'input',
        'description',
        keyDescription,
      );

      const numWS = await boWebservicesPage.getNumberOfElementInGrid(page);
      expect(numWS).to.be.greaterThanOrEqual(1);

      const key = await boWebservicesPage.getTextColumnFromTable(page, 1, 'description');
      expect(key).to.contains(keyDescription);
    });

    it('should delete webservice key', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'deleteWebserviceKey', baseContext);

      const textResult = await boWebservicesPage.deleteWebserviceKey(page, 1);
      expect(textResult).to.equal(boWebservicesPage.successfulDeleteMessage);
    });

    it('should reset filter and check the number of webservice keys', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetFilterAfterDelete', baseContext);

      const numberOfWebserviceKeyAfterDelete = await boWebservicesPage.resetAndGetNumberOfLines(page);
      expect(numberOfWebserviceKeyAfterDelete).to.be.equal(numberOfWebserviceKeys - 1);
    });
  });
}

export {setWebserviceStatus, addWebserviceKey, removeWebserviceKey};
