// Import utils
import testContext from '@utils/testContext';

import {expect, test} from '@playwright/test';
import {
  boLoginPage,
  type BrowserContext,
  foHummingbirdHomePage,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_login_checkLinks';

test.describe('BO - Login : Check links', () => {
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

  test('should open the BO authentication page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'openAuthenticationPage', baseContext);

    await boLoginPage.goTo(page, global.BO.URL);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should click on the shop name on the top left corner', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnShopName', baseContext);

    await boLoginPage.clickOnBackToShopNameLink(page);

    const result = await foHummingbirdHomePage.isHomePage(page);
    expect(result).toBe(true);
  });

  test('should go back to login page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToLoginPagePage', baseContext);

    await boLoginPage.goTo(page, global.BO.URL);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should click on "[© PrestaShop™ 2007-2024 - All rights reserved"', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnAllRightsReservedLink', baseContext);

    page = await boLoginPage.clickOnAllRightsReservedLink(page);

    const url = await boLoginPage.getCurrentURL(page);
    expect(url).toBe('https://www.prestashop-project.org/');
  });

  test('should close the Prestashop project page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'closePrestashopPage', baseContext);

    page = await boLoginPage.closePage(browserContext, page, 1);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should click on "X icon"', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnTwitterLink', baseContext);

    page = await boLoginPage.clickOnTwitterLink(page);

    const url = await boLoginPage.getCurrentURL(page);
    expect(url).toContain('https://x.com');
    expect(url).toContain('PrestaShop');
  });

  test('should close the twitter page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'closeTwitterPage', baseContext);

    page = await boLoginPage.closePage(browserContext, page, 1);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should click on "Facebook icon"', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnFacebookLink', baseContext);

    page = await boLoginPage.clickOnFacebookLink(page);

    const url = await boLoginPage.getCurrentURL(page);
    expect(url).toContain('https://www.facebook.com/prestashop');
  });

  test('should close the facebook page', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'closeFacebookPage', baseContext);

    page = await boLoginPage.closePage(browserContext, page, 1);

    const pageTitle = await boLoginPage.getPageTitle(page);
    expect(pageTitle).toContain(boLoginPage.pageTitle);
  });

  test('should click on "Github icon"', async () => {
    await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnGithubLink', baseContext);

    page = await boLoginPage.clickOnGithubLink(page);

    const url = await boLoginPage.getCurrentURL(page);
    expect(url).toBe('https://github.com/PrestaShop/PrestaShop');
  });
});
