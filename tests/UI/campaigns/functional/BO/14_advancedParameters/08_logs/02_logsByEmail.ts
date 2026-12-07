import testContext from '@utils/testContext';
import {resetSmtpConfigTest, setupSmtpConfigTest} from '@commonTests/BO/advancedParameters/smtp';
import {expect} from 'chai';

import {
  boDashboardPage,
  boLoginPage,
  boLogsPage,
  type BrowserContext,
  dataEmployees,
  type MailDev,
  type MailDevEmail,
  type Page,
  utilsMail,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_advancedParameters_logs_logsByEmail';

describe('BO - Advanced Parameters - Logs : Logs by email', async () => {
  let browserContext: BrowserContext;
  let page: Page;
  let allEmails: MailDevEmail[];
  let numberOfEmails: number;
  let mailListener: MailDev;

  // Pre-Condition : Setup config SMTP
  setupSmtpConfigTest(`${baseContext}_preTest_1`);

  // before and after functions
  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    // Start listening to maildev server
    mailListener = utilsMail.createMailListener();
    utilsMail.startListener(mailListener);

    // get all emails
    // @ts-ignore
    mailListener.getAllEmail((err: Error, emails: MailDevEmail[]) => {
      allEmails = emails;
    });
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);

    // Stop listening to maildev server
    utilsMail.stopListener(mailListener);
  });

  describe('Logs by email', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Advanced Parameters > Logs\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToLogsPageToEraseLogs', baseContext);

      await boDashboardPage.goToSubMenu(page, boDashboardPage.advancedParametersLink, boDashboardPage.logsLink);
      await boLogsPage.closeSfToolBar(page);

      const pageTitle = await boLogsPage.getPageTitle(page);
      expect(pageTitle).to.contains(boLogsPage.pageTitle);
    });

    it('should enter an invalid email in \'Send emails to\' input and check the error message', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'setInvalidEmail', baseContext);

      const errorMessage = await boLogsPage.setEmail(page, 'demo@prestashop.');
      expect(errorMessage).to.eq('Invalid email: demo@prestashop..');
    });

    it('should enter a valid email in \'Send emails to\' input', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'setValidEmail', baseContext);

      const errorMessage = await boLogsPage.setEmail(page, dataEmployees.defaultEmployee.email);
      expect(errorMessage).to.eq(boLogsPage.successfulUpdateMessage);
    });

    it('should choose \'Informative Only\' in minimum severity level', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'chooseSeverity', baseContext);

      const errorMessage = await boLogsPage.setMinimumSeverityLevel(page, 'Informative only');
      expect(errorMessage).to.eq(boLogsPage.successfulUpdateMessage);
    });

    it('should logout from BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'logoutBO', baseContext);

      await boDashboardPage.logoutBO(page);

      const pageTitle = await boLoginPage.getPageTitle(page);
      expect(pageTitle).to.contains(boLoginPage.pageTitle);
    });

    // Each login writes an "Informative only" log, never skipped as a duplicate
    it('should login in BO again to write a log', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBOAgain', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should check the confirmation email', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkConfirmationEmail', baseContext);

      numberOfEmails = allEmails.length;
      expect(allEmails[numberOfEmails - 1].subject)
        .to.equal(`[${global.INSTALL.SHOP_NAME}] Log: You have a new alert from your store`);
    });
  });

  // Post-Condition : Reset SMTP config
  resetSmtpConfigTest(`${baseContext}_postTest`);
});
