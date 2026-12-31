// Import utils
import testContext from '@utils/testContext';

import {
  boCustomersPage,
  boCustomersCreatePage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  FakerCustomer,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

import {expect} from 'chai';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

let browserContext: BrowserContext;
let page: Page;
let numberOfCustomers: number;

/**
 * Function to create customer
 * @param customerData {FakerCustomer} Data to set to create customer
 * @param baseContext {string} String to identify the test
 */
function createCustomerTest(customerData: FakerCustomer, baseContext: string = 'commonTests-createCustomerTest'): void {
  describe('PRE-TEST: Create customer', () => {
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

    it('should go \'Customers > Customers\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToCustomersPage', baseContext);

      await boDashboardPage.goToSubMenu(page, boDashboardPage.customersParentLink, boDashboardPage.customersLink);

      await boCustomersPage.closeSfToolBar(page);

      const pageTitle = await boCustomersPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersPage.pageTitle);
    });

    it('should go to add new customer page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToAddNewCustomerPage', baseContext);

      await boCustomersPage.goToAddNewCustomerPage(page);

      const pageTitle = await boCustomersCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersCreatePage.pageTitleCreate);
    });

    it('should create customer and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'createCustomer', baseContext);

      const textResult = await boCustomersCreatePage.createEditCustomer(page, customerData);
      expect(textResult).to.equal(boCustomersPage.successfulCreationMessage);
    });
  });
}

/**
 * Function to create B2B customer
 * @param customerData {FakerCustomer} Data to set to create customer
 * @param baseContext {string} String to identify the test
 */
function createCustomerB2BTest(customerData: FakerCustomer, baseContext: string = 'commonTests-createCustomerB2BTest'): void {
  describe('PRE-TEST: Create B2B customer', () => {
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

    it('should go to \'Customers > Customers\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToCustomersPage', baseContext);

      await boDashboardPage.goToSubMenu(page, boDashboardPage.customersParentLink, boDashboardPage.customersLink);

      await boCustomersPage.closeSfToolBar(page);

      const pageTitle = await boCustomersPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersPage.pageTitle);
    });

    it('should go to add new customer page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToAddNewCustomerPage', baseContext);

      await boCustomersPage.goToAddNewCustomerPage(page);

      const pageTitle = await boCustomersCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersCreatePage.pageTitleCreate);
    });

    it('should create B2B customer and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'createCustomer', baseContext);

      const textResult = await boCustomersCreatePage.createEditB2BCustomer(page, customerData);
      expect(textResult).to.equal(boCustomersPage.successfulCreationMessage);
    });
  });
}

/**
 * Function to delete customer
 * @param customerData {FakerCustomer} Data to set to delete customer
 * @param baseContext {string} String to identify the test
 */
function deleteCustomerTest(customerData: FakerCustomer, baseContext: string = 'commonTests-deleteCustomerTest'): void {
  describe('POST-TEST: Delete customer', () => {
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

    it('should go \'Customers > Customers\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToCustomersPage', baseContext);

      await boDashboardPage.goToSubMenu(page, boDashboardPage.customersParentLink, boDashboardPage.customersLink);

      await boCustomersPage.closeSfToolBar(page);

      const pageTitle = await boCustomersPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersPage.pageTitle);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetCustomerFilterFirst', baseContext);

      numberOfCustomers = await boCustomersPage.resetAndGetNumberOfLines(page);
      expect(numberOfCustomers).to.be.above(0);
    });

    it('should filter list by customer email', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterToDelete', baseContext);

      await boCustomersPage.filterCustomers(page, 'input', 'email', customerData.email);

      const textResult = await boCustomersPage.getTextColumnFromTableCustomers(page, 1, 'email');
      expect(textResult).to.contains(customerData.email);
    });

    it('should delete customer and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'deleteCustomer', baseContext);

      const deleteTextResult = await boCustomersPage.deleteCustomer(page, 1);
      expect(deleteTextResult).to.be.equal(boCustomersPage.successfulDeleteMessage);
    });

    it('should reset filter and check the number of customers', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetAfterDeleteCustomer', baseContext);

      const numberOfCustomersAfterReset = await boCustomersPage.resetAndGetNumberOfLines(page);
      expect(numberOfCustomersAfterReset).to.be.above(0);
    });
  });
}

/**
 * Function to bulk delete customers
 * @param filterBy {string} Value to filter by
 * @param value {string} Value to set in filter input to delete
 * @param baseContext {string} String to identify the test
 */
function bulkDeleteCustomersTest(
  filterBy: string,
  value: string,
  baseContext: string = 'commonTests-deleteCustomersByBulkActionsTest',
): void {
  describe('POST-TEST: Delete customers by bulk actions', () => {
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

    it('should go \'Customers > Customers\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToCustomersPage', baseContext);

      await boDashboardPage.goToSubMenu(page, boDashboardPage.customersParentLink, boDashboardPage.customersLink);

      await boCustomersPage.closeSfToolBar(page);

      const pageTitle = await boCustomersPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomersPage.pageTitle);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetCustomerFilterFirst', baseContext);

      numberOfCustomers = await boCustomersPage.resetAndGetNumberOfLines(page);
      expect(numberOfCustomers).to.be.above(0);
    });

    it(`should filter list by '${filterBy}'`, async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterToBulkEdit', baseContext);

      await boCustomersPage.filterCustomers(page, 'input', filterBy, value);

      const textResult = await boCustomersPage.getTextColumnFromTableCustomers(page, 1, filterBy);
      expect(textResult).to.contains(value);
    });

    it('should delete customers with Bulk Actions and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'bulkDeleteCustomers', baseContext);

      const deleteTextResult = await boCustomersPage.deleteCustomersBulkActions(page);
      expect(deleteTextResult).to.be.equal(boCustomersPage.successfulMultiDeleteMessage);
    });

    it('should reset all filters', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetAfterBulkDelete', baseContext);

      const numberOfCustomersAfterReset = await boCustomersPage.resetAndGetNumberOfLines(page);
      expect(numberOfCustomersAfterReset).to.be.below(numberOfCustomers);
    });
  });
}

export {
  deleteCustomerTest,
  createCustomerTest,
  createCustomerB2BTest,
  bulkDeleteCustomersTest,
};
