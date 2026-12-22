import testContext from '@utils/testContext';

import {
  boDashboardPage,
  boLoginPage,
  boModuleManagerPage,
  type BrowserContext,
  type FakerModule,
  type Page,
  utilsFile,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

import {expect} from 'chai';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

/**
 *
 * @param module {FakerModule}
 * @param useVersion {boolean|string}
 *  If string, use as source of the module ;
 *  If boolean,
 *    If true, use the current version
 *    If false, use the last version
 * @param baseContext {string}
 */
function installModule(
  module: FakerModule,
  useVersion: boolean|string = true,
  baseContext: string = 'commonTests-installModule',
): void {
  describe(`Install module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

    before(async ({browser}) => {
      browserContext = await utilsPlaywright.createBrowserContext(browser);
      page = await utilsPlaywright.newTab(browserContext);
    });

    after(async () => {
      await utilsPlaywright.closeBrowserContext(browserContext);
      await utilsFile.deleteFile('module.zip');
    });

    it('should login in BO', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it(`should download the zip of the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'downloadModule', baseContext);

      let urlModule: string = '';

      if (typeof (useVersion) === 'string') {
        urlModule = useVersion;
      } else {
        urlModule = module.releaseZip(useVersion ? module.versionCurrent : module.versionOld);
      }

      await utilsFile.downloadFile(urlModule, 'module.zip');

      const found = await utilsFile.doesFileExist('module.zip');
      expect(found).to.eq(true);
    });

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should upload the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'uploadModule', baseContext);

      const successMessage = await boModuleManagerPage.uploadModule(page, 'module.zip');
      expect(successMessage).to.eq(boModuleManagerPage.uploadModuleSuccessMessage);
    });

    it('should close upload module modal', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'closeModal', baseContext);

      const isModalVisible = await boModuleManagerPage.closeUploadModuleModal(page);
      expect(isModalVisible).to.eq(true);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });
  });
}

function uninstallModule(module: FakerModule, baseContext: string = 'commonTests-uninstallModule'): void {
  describe(`Uninstall module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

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

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });

    it(`should uninstall the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'uninstallModule', baseContext);

      const successMessage = await boModuleManagerPage.setActionInModule(page, module, 'uninstall', false, true);
      expect(successMessage).to.eq(boModuleManagerPage.uninstallModuleSuccessMessage(module.tag));
    });
  });
}

function resetModule(module: FakerModule, baseContext: string = 'commonTests-resetModule'): void {
  describe(`Reset module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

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

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });

    it(`should reset the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'uninstallModule', baseContext);

      const successMessage = await boModuleManagerPage.setActionInModule(page, module, 'reset');
      expect(successMessage).to.eq(boModuleManagerPage.resetModuleSuccessMessage(module.tag));
    });
  });
}

function deleteModule(module: FakerModule, baseContext: string = 'commonTests-deleteModule'): void {
  describe(`Delete module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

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

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });

    it(`should reset the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'deleteModule', baseContext);

      const successMessage = await boModuleManagerPage.setActionInModule(page, module, 'delete');
      expect(successMessage).to.eq(boModuleManagerPage.deleteModuleSuccessMessage(module.tag));
    });
  });
}

function enableModule(module: FakerModule, baseContext: string = 'commonTests-enableModule'): void {
  describe(`Enable module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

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

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });

    it(`should enable the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'uninstallModule', baseContext);

      const successMessage = await boModuleManagerPage.setActionInModule(page, module, 'enable');
      expect(successMessage).to.eq(boModuleManagerPage.enableModuleSuccessMessage(module.tag));
    });
  });
}

function disableModule(module: FakerModule, baseContext: string = 'commonTests-disableModule'): void {
  describe(`Disable module ${module.name}`, () => {
    let browserContext: BrowserContext;
    let page: Page;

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

    it('should go to \'Modules > Module Manager\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToModuleManagerPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.modulesParentLink,
        boDashboardPage.moduleManagerLink,
      );
      await boModuleManagerPage.closeSfToolBar(page);

      const pageTitle = await boModuleManagerPage.getPageTitle(page);
      expect(pageTitle).to.contains(boModuleManagerPage.pageTitle);
    });

    it(`should search the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'searchModule', baseContext);

      const isModuleVisible = await boModuleManagerPage.searchModule(page, module);
      expect(isModuleVisible).to.eq(true);
    });

    it(`should disable the module '${module.name}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'disableModule', baseContext);

      const successMessage = await boModuleManagerPage.setActionInModule(page, module, 'disable');
      expect(successMessage).to.eq(boModuleManagerPage.disableModuleSuccessMessage(module.tag));
    });
  });
}

export {
  deleteModule,
  enableModule,
  disableModule,
  installModule,
  uninstallModule,
  resetModule,
};
