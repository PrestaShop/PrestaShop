// Import utils
import seedFaker from '@utils/faker';
import testContext from '@utils/testContext';

import {expect, test} from '@playwright/test';
import {
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  dataEmployees,
  FakerEmployee,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_login_login';

seedFaker(baseContext);

test.describe('BO - Login : Login in BO', () => {
  test.describe.configure({mode: 'serial'});

  let browserContext: BrowserContext;
  let page: Page;

  const employeeData: FakerEmployee = new FakerEmployee({password: '123456789'});

  // before and after functions
  test.beforeAll(async ({browser}) => {
    browserContext = await utilsPlaywright.createBrowserContext(browser);
    page = await utilsPlaywright.newTab(browserContext);
  });

  test.afterAll(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  test('should open the BO authentication page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'openAuthenticationPage', baseContext);

    await boLoginPage.goTo(page, global.BO.URL);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should enter an invalid credentials', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'enterInvalidCredentials', baseContext);

    await boLoginPage.failedLogin(page, employeeData.email, employeeData.password);

    const loginError = await boLoginPage.getLoginError(page);
    expect(loginError).toContain(boLoginPage.loginErrorText);
  });

  test('should enter an invalid email', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'enterInvalidEmail', baseContext);

    await boLoginPage.failedLogin(page, employeeData.email, dataEmployees.defaultEmployee.password);

    const loginError = await boLoginPage.getLoginError(page);
    expect(loginError).toContain(boLoginPage.loginErrorText);
  });

  test('should enter an invalid password', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'enterInvalidPassword', baseContext);

    await boLoginPage.failedLogin(page, dataEmployees.defaultEmployee.email, employeeData.password);

    const loginError = await boLoginPage.getLoginError(page);
    expect(loginError).toContain(boLoginPage.loginErrorText);
  });

  test('should enter a valid credentials', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'enterValidCredentials', baseContext);

    await boLoginPage.successLogin(page, dataEmployees.defaultEmployee.email, dataEmployees.defaultEmployee.password);

    const pageTitle = await boDashboardPage.getPageTitle(page);
    expect(pageTitle).toContain(boDashboardPage.pageTitle);
  });
});
