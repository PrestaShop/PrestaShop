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

const baseContext: string = 'functional_BO_login_logout';

/*
Pre-condition
- Login to BO
Scenario:
- Logout from BO
 */

test.describe('BO - logout : log out from BO', () => {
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

  test('should logout from BO', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'logoutFromBOPage', baseContext);

    await boDashboardPage.logoutBO(page);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });
});
