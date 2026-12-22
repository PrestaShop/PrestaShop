import testContext from '@utils/testContext';
import {expect} from 'chai';

import {
  boDashboardPage,
  boEmployeesPage,
  boEmployeesCreatePage,
  boLoginPage,
  type BrowserContext,
  type FakerEmployee,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';
import {
  after,
  before,
  describe,
  it,
} from '@utils/runner';

let browserContext: BrowserContext;
let page: Page;
let numberOfEmployees: number = 0;

/**
 * Function to create employee
 * @param employeeData {EmployeeData} Data to set in employee form
 * @param baseContext {string} String to identify the test
 */
function createEmployeeTest(employeeData: FakerEmployee, baseContext: string = 'commonTests-createEmployeeTest'): void {
  describe('PRE-TEST: Create employee', () => {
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

    it('should go to \'Advanced Parameters > Team\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToTeamPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.teamLink,
      );

      const pageTitle = await boEmployeesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boEmployeesPage.pageTitle);
    });

    it('should reset all filters and get number of employees', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetFilterEmployeeTable', baseContext);

      numberOfEmployees = await boEmployeesPage.resetAndGetNumberOfLines(page);
      expect(numberOfEmployees).to.be.above(0);
    });

    it('should go to add new employee page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToNewEmployeePage', baseContext);

      await boEmployeesPage.goToAddNewEmployeePage(page);

      const pageTitle = await boEmployeesCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boEmployeesCreatePage.pageTitleCreate);
    });

    it('should create employee and check result', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'createEmployee', baseContext);

      const textResult = await boEmployeesCreatePage.createEditEmployee(page, employeeData);
      expect(textResult).to.equal(boEmployeesPage.successfulCreationMessage);
    });
  });
}

/**
 * Function to delete employee
 * @param employeeData {EmployeeData} Data to set to delete employee
 * @param baseContext {string} String to identify the test
 */
function deleteEmployeeTest(employeeData: FakerEmployee, baseContext: string = 'commonTests-deleteEmployeeTest'): void {
  describe('POST-TEST: Delete employee', () => {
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

    it('should go to \'Advanced Parameters > Team\' page', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'goToEmployeesPageToDelete', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.advancedParametersLink,
        boDashboardPage.teamLink,
      );

      const pageTitle = await boEmployeesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boEmployeesPage.pageTitle);
    });

    it('should filter list of employees by email', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'filterEmployeesToDelete', baseContext);

      await boEmployeesPage.filterEmployees(page, 'input', 'email', employeeData.email);

      const textEmail = await boEmployeesPage.getTextColumnFromTable(page, 1, 'email');
      expect(textEmail).to.contains(employeeData.email);
    });

    it('should delete employee', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'deleteEmployee', baseContext);

      const textResult = await boEmployeesPage.deleteEmployee(page, 1);
      expect(textResult).to.equal(boEmployeesPage.successfulDeleteMessage);
    });

    it('should reset filter and check the number of employees', async (stepContext) => {
      await testContext.addContextItem(stepContext, 'testIdentifier', 'resetAfterDeleteEmployee', baseContext);

      const numberOfEmployeesAfterDelete = await boEmployeesPage.resetAndGetNumberOfLines(page);
      expect(numberOfEmployeesAfterDelete).to.be.equal(numberOfEmployees);
    });
  });
}

export {createEmployeeTest, deleteEmployeeTest};
