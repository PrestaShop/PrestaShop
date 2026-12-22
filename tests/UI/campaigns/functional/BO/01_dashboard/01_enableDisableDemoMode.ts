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

const baseContext: string = 'functional_BO_dashboard_enableDisableDemoMode';

test.describe('BO - Dashboard : Enable/Disable demo mode & check stats', () => {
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

  test('should enable demo mode and check stats', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'enableDemoMode', baseContext);

    await boDashboardPage.setDemoMode(page, true);

    const salesScore = await boDashboardPage.getSalesScore(page);
    expect(salesScore).toBeGreaterThan(400000);
  });

  test('should disable demo mode and check stats', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'disableDemoMode', baseContext);

    await boDashboardPage.setDemoMode(page, false);

    const salesScore = await boDashboardPage.getSalesScore(page);
    expect(salesScore).toBeLessThan(50000);
  });
});
