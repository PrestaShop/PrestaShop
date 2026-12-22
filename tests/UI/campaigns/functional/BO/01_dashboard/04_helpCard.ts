// Import utils
import testContext from '@utils/testContext';

import {expect, test} from '@playwright/test';
import {
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_dashboard_helpCard';

// Check help card in dashboard page
test.describe('BO - dashboard : Help card in dashboard page', () => {
  test.describe.configure({mode: 'serial'});

  let browserContext: BrowserContext;
  let page: Page;

  // before and after functions
  test.beforeAll(async ({browser}) => {
    browserContext = await utilsPlaywright.createBrowserContext(browser);
    page = await utilsPlaywright.newTab(browserContext);
  });

  test.afterAll(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  test('should login in BO', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'loginBO', baseContext);

    await boLoginPage.goTo(page, global.BO.URL);
    await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

    const pageTitle = await boDashboardPage.getPageTitle(page);
    expect(pageTitle).toContain(boDashboardPage.pageTitle);
  });

  test('should open the help side bar and check the document title', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'openHelpSidebar', baseContext);

    const isHelpSidebarVisible = await boDashboardPage.openHelpCard(page);
    expect(isHelpSidebarVisible).toBe(true);

    const documentURL = await boDashboardPage.getHelpDocumentTitle(page);
    expect(documentURL).toContain('Discovering the Administration Area');
  });

  test('should close the help side bar', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'closeHelpSidebar', baseContext);

    const isHelpSidebarClosed = await boDashboardPage.closeHelpCard(page);
    expect(isHelpSidebarClosed).toBe(true);
  });
});
