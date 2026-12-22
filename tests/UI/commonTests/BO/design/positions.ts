import testContext from '@utils/testContext';

import {expect} from 'chai';
import {
  boDashboardPage,
  boDesignPositionsHookModulePage,
  boDesignPositionsPage,
  boLoginPage,
  type BrowserContext,
  type FakerModule,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

function hookModule(
  module: FakerModule,
  hookName: string,
  baseContext: string = 'commonTests-hookModule',
): void {
  describe(`Hook module ${module.name} on hook ${hookName}`, () => {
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

    it('should go to \'Design > Positions\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToDesignPositionsPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.designParentLink,
        boDashboardPage.positionsLink,
      );
      await boDesignPositionsPage.closeSfToolBar(page);

      const pageTitle = await boDesignPositionsPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDesignPositionsPage.pageTitle);
    });

    it('should go to "Hook a module" page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'addNewHook', baseContext);

      await boDesignPositionsPage.clickHeaderHookModule(page);

      const pageTitle = await boDesignPositionsHookModulePage.getPageTitle(page);
      expect(pageTitle).to.be.equal(boDesignPositionsHookModulePage.pageTitle);
    });

    it('should register the hook', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'registerHook', baseContext);

      await boDesignPositionsHookModulePage.setModule(page, module);
      await boDesignPositionsHookModulePage.setHook(page, hookName);

      const message = await boDesignPositionsHookModulePage.saveForm(page);
      expect(message).to.be.equal(boDesignPositionsPage.messageModuleAddedFromHook);
    });
  });
}

export default hookModule;
