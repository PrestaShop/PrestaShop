import seedFaker from '@utils/faker';
import testContext from '@utils/testContext';
import {setupSmtpConfigTest, resetSmtpConfigTest} from '@commonTests/BO/advancedParameters/smtp';
import {expect, test} from '@playwright/test';

import {
  boDashboardPage,
  boEmployeesPage,
  boEmployeesCreatePage,
  boLoginPage,
  type BrowserContext,
  FakerEmployee,
  type MailDev,
  type MailDevEmail,
  type Page,
  utilsMail,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_login_passwordReminder';

seedFaker(baseContext);

/*
Pre-condition
- Setup SMTP parameters
Scenario:
- Create new employee
- Click on 'I forget my password'
- Check if the email is received
- Delete created employee
Post-condition
- Reset SMTP parameters
 */
test.describe('BO - Login : Password reminder', () => {
  let browserContext: BrowserContext;
  let page: Page;
  let numberOfEmployees: number = 0;
  let newMail: MailDevEmail;
  let mailListener: MailDev;

  const resetPasswordMailSubject: string = 'Your new password';
  const createEmployeeData: FakerEmployee = new FakerEmployee({
    defaultPage: 'Products',
    language: 'English (English)',
    permissionProfile: 'Salesman',
  });

  // Pre-Condition : Setup config SMTP
  setupSmtpConfigTest(baseContext);

  test.describe(() => {
    test.describe.configure({mode: 'serial'});

    test.beforeAll(async ({browser}) => {
      browserContext = await utilsPlaywright.createBrowserContext(browser);
      page = await utilsPlaywright.newTab(browserContext);

      // Start listening to maildev server
      mailListener = utilsMail.createMailListener();
      utilsMail.startListener(mailListener);

      // Handle every new email
      mailListener.on('new', (email: MailDevEmail) => {
        newMail = email;
      });
    });

    test.afterAll(async () => {
      await utilsPlaywright.closeBrowserContext(browserContext);

      // Stop listening to maildev server
      utilsMail.stopListener(mailListener);
    });

    test.describe('Go to BO and create a new employee', () => {
      test('should login in BO', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'loginBO', baseContext);

        await boLoginPage.goTo(page, global.BO.URL);
        await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toContain(boDashboardPage.pageTitle);
      });

      test('should go to \'Advanced Parameters > Team\' page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goToTeamPage', baseContext);

        await boDashboardPage.goToSubMenu(
          page,
          boDashboardPage.advancedParametersLink,
          boDashboardPage.teamLink,
        );

        const pageTitle = await boEmployeesPage.getPageTitle(page);
        expect(pageTitle).toContain(boEmployeesPage.pageTitle);
      });

      test('should reset all filters and get number of employees', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'resetFilterFirst', baseContext);

        numberOfEmployees = await boEmployeesPage.resetAndGetNumberOfLines(page);
        expect(numberOfEmployees).toBeGreaterThan(0);
      });

      test('should go to add new employee page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goToNewEmployeePage', baseContext);

        await boEmployeesPage.goToAddNewEmployeePage(page);

        const pageTitle = await boEmployeesCreatePage.getPageTitle(page);
        expect(pageTitle).toContain(boEmployeesCreatePage.pageTitleCreate);
      });

      test('should create employee and check result', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'createEmployee', baseContext);

        const textResult = await boEmployeesCreatePage.createEditEmployee(page, createEmployeeData);
        expect(textResult).toBe(boEmployeesPage.successfulCreationMessage);
      });

      test('should logout from BO', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'logoutBO', baseContext);

        await boDashboardPage.logoutBO(page);

        const pageTitle = await boLoginPage.getPageTitle(page);
        expect(pageTitle).toContain(boLoginPage.pageTitle);
      });
    });

    test.describe('Go to BO login page and use password reminder link', () => {
      test('should go to BO login page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goToBOLoginPage', baseContext);

        await boLoginPage.goTo(page, global.BO.URL);

        const pageTitle = await boLoginPage.getPageTitle(page);
        expect(pageTitle).toContain(boLoginPage.pageTitle);
      });

      test('should send reset password mail', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'sendResetPasswordMailAndCheckSuccess', baseContext);

        await boLoginPage.sendResetPasswordLink(page, createEmployeeData.email);

        const successTextContent = await boLoginPage.getResetPasswordSuccessMessage(page);
        expect(successTextContent).toContain(boLoginPage.resetPasswordSuccessText);
      });

      test('should check if reset password mail is in mailbox', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkIfResetPasswordMailIsInMailbox', baseContext);

        expect(newMail.subject).toContain(resetPasswordMailSubject);
      });
    });

    test.describe('Go to BO and delete previously created employee', () => {
      test('should login in BO', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'loginBO', baseContext);

        await boLoginPage.goTo(page, global.BO.URL);
        await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toContain(boDashboardPage.pageTitle);
      });

      test('should go to \'Advanced Parameters > Team\' page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goToEmployeesPageToDelete', baseContext);

        await boDashboardPage.goToSubMenu(
          page,
          boDashboardPage.advancedParametersLink,
          boDashboardPage.teamLink,
        );

        const pageTitle = await boEmployeesPage.getPageTitle(page);
        expect(pageTitle).toContain(boEmployeesPage.pageTitle);
      });

      test('should filter list of employees by email', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'filterEmployeesToDelete', baseContext);

        await boEmployeesPage.filterEmployees(
          page,
          'input',
          'email',
          createEmployeeData.email,
        );

        const textEmail = await boEmployeesPage.getTextColumnFromTable(page, 1, 'email');
        expect(textEmail).toContain(createEmployeeData.email);
      });

      test('should delete employee', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'deleteEmployee', baseContext);

        const textResult = await boEmployeesPage.deleteEmployee(page, 1);
        expect(textResult).toBe(boEmployeesPage.successfulDeleteMessage);
      });

      test('should reset filter and check the number of employees', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'resetAfterDelete', baseContext);

        const numberOfEmployeesAfterDelete = await boEmployeesPage.resetAndGetNumberOfLines(page);
        expect(numberOfEmployeesAfterDelete).toBe(numberOfEmployees);
      });
    });
  });

  // Post-Condition : Reset SMTP config
  resetSmtpConfigTest(baseContext);
});
