import testContext from '@utils/testContext';
import {expect, test} from '@playwright/test';

import {
  boDashboardPage,
  boLoginPage,
  boOrdersViewBasePage,
  type BrowserContext,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_dashboard_productsAndSales';

test.describe('BO - Dashboard : Products and sales', () => {
  test.describe.configure({mode: 'serial'});

  let browserContext: BrowserContext;
  let page: Page;

  test.beforeAll(async ({browser}) => {
    browserContext = await utilsPlaywright.createBrowserContext(browser);
    page = await utilsPlaywright.newTab(browserContext);
  });

  test.afterAll(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  test.describe('Check Online visitor & Active shopping carts', () => {
    test('should login in BO', async () => {
      await testContext.addContextItem(test.info(), 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).toContain(boDashboardPage.pageTitle);
    });

    test.describe('Check Recent orders tab', () => {
      test('should check the title of Recent orders tab', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkRecentOrdersTitle', baseContext);

        const tableTitle = await boDashboardPage.getRecentOrdersTitle(page);
        expect(tableTitle).toBe('Last 10 orders');
      });

      test('should click on details icon of the first row and check Order details page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnDetailsButton', baseContext);

        await boDashboardPage.clickOnDetailsButtonOfRecentOrdersTable(page, 1);

        const pageTitle = await boOrdersViewBasePage.getPageTitle(page);
        expect(pageTitle).toContain(boOrdersViewBasePage.pageTitle);
      });

      test('should go back to dashboard page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard', baseContext);

        await boOrdersViewBasePage.goToDashboardPage(page);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toBe(boDashboardPage.pageTitle);
      });
    });

    test.describe('Check Best sellers tab', () => {
      test('should click on best sellers tab and check the title', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnBestSellersTab', baseContext);

        await boDashboardPage.goToBestSellersTab(page);

        const tabTitle = await boDashboardPage.getBestSellersTabTitle(page);
        expect(tabTitle).toContain('Top 10 products');
      });

      test('should check that the best sellers table is visible', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'isBestSellersTableVisible', baseContext);

        const isVisible = await boDashboardPage.isBestSellersTableVisible(page);
        expect(isVisible).toBe(true);
      });
    });

    test.describe('Check Most viewed tab', () => {
      test('should click on most viewed tab and check the title', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnMostViewedTab', baseContext);

        await boDashboardPage.goToMostViewedTab(page);

        const tabTitle = await boDashboardPage.getMostViewedTabTitle(page);
        expect(tabTitle).toContain('Most Viewed');
      });

      test('should check that the most viewed table is visible', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'isMostViewedTableVisible', baseContext);

        const isVisible = await boDashboardPage.isMostViewedTableVisible(page);
        expect(isVisible).toBe(true);
      });
    });

    test.describe('Check Top searches tab', () => {
      test('should check top searchers tab and check the title', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkTopSearchersTab', baseContext);

        await boDashboardPage.goToTopSearchersTab(page);

        const tabTitle = await boDashboardPage.getTopSearchersTabTitle(page);
        expect(tabTitle).toContain('Top 10 most search terms');
      });

      test('should check that the top searchers table is visible', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'isTopSearchersTableVisible', baseContext);

        const isVisible = await boDashboardPage.isTopSearchersTableVisible(page);
        expect(isVisible).toBe(true);
      });
    });

    test.describe('Configuration', () => {
      test('should click on configure link', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnConfigureLink', baseContext);

        const isConfigureFormVisible = await boDashboardPage.clickOnConfigureProductsAndSalesLink(page);
        expect(isConfigureFormVisible).toBe(true);
      });

      test('should change value to 5 and check all tabs', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkAllTabsFor5', baseContext);

        await boDashboardPage.setFormProductAndSales(page, 5, 5, 5, 5);

        const titleRecentOrders = await boDashboardPage.getRecentOrdersTitle(page);
        expect(titleRecentOrders).toBe('Last 5 orders');

        await boDashboardPage.goToBestSellersTab(page);

        const titleBestSellers = await boDashboardPage.getBestSellersTabTitle(page);
        expect(titleBestSellers).toContain('Top 5 products');

        await boDashboardPage.goToMostViewedTab(page);

        const titleMostViewed = await boDashboardPage.getMostViewedTabTitle(page);
        expect(titleMostViewed).toContain('Most Viewed');

        await boDashboardPage.goToTopSearchersTab(page);

        const titleTopSearchers = await boDashboardPage.getTopSearchersTabTitle(page);
        expect(titleTopSearchers).toContain('Top 5 most search terms');
      });

      test('should click on configure link again', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnConfigureLinkReset', baseContext);

        const isConfigureFormVisible = await boDashboardPage.clickOnConfigureProductsAndSalesLink(page);
        expect(isConfigureFormVisible).toBe(true);
      });

      test('should change value to 10 and check all tabs', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkAllTabsFor10', baseContext);

        await boDashboardPage.setFormProductAndSales(page, 10, 10, 10, 10);

        const titleRecentOrders = await boDashboardPage.getRecentOrdersTitle(page);
        expect(titleRecentOrders).toBe('Last 10 orders');

        await boDashboardPage.goToBestSellersTab(page);

        const titleBestSellers = await boDashboardPage.getBestSellersTabTitle(page);
        expect(titleBestSellers).toContain('Top 10 products');

        await boDashboardPage.goToMostViewedTab(page);

        const titleMostViewed = await boDashboardPage.getMostViewedTabTitle(page);
        expect(titleMostViewed).toContain('Most Viewed');

        await boDashboardPage.goToTopSearchersTab(page);

        const titleTopSearchers = await boDashboardPage.getTopSearchersTabTitle(page);
        expect(titleTopSearchers).toContain('Top 10 most search terms');
      });
    });
  });
});
