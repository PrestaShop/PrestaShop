import testContext from '@utils/testContext';
import {expect} from 'chai';
import type {Request} from '@playwright/test';

import {
  boCustomerServicePage,
  boCustomerServiceViewPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  FakerContactMessage,
  foHummingbirdContactUsPage,
  foHummingbirdHomePage,
  type Page,
  utilsFile,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_customerService_customerService_viewMessage';

/*
Send message by customer to customer service in FO
View customer message in BO
 */
describe('BO - Customer Service : View message', async () => {
  let browserContext: BrowserContext;
  let page: Page;
  let idCustomer: string = '0';
  let messageDateTime: string = '';

  const contactUsData: FakerContactMessage = new FakerContactMessage({subject: 'Customer service'});

  // before and after functions
  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    await utilsFile.generateImage(`${contactUsData.fileName}.jpg`);
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);

    await utilsFile.deleteFile(`${contactUsData.fileName}.jpg`);
  });

  describe('FO : Send message', async () => {
    it('should open the shop page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'openShop', baseContext);

      await foHummingbirdHomePage.goTo(page, global.FO.URL);

      const isHomePage = await foHummingbirdHomePage.isHomePage(page);
      expect(isHomePage).to.eq(true);
    });

    it('should go to contact us page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goOnContactPage', baseContext);

      // Go to contact us page
      await foHummingbirdHomePage.goToFooterLink(page, 'Contact us');

      const pageTitle = await foHummingbirdContactUsPage.getPageTitle(page);
      expect(pageTitle).to.equal(foHummingbirdContactUsPage.pageTitle);
    });

    it('should send message to customer service', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'sendMessage', baseContext);

      await foHummingbirdContactUsPage.sendMessage(page, contactUsData, `${contactUsData.fileName}.jpg`);

      const validationMessage = await foHummingbirdContactUsPage.getAlertSuccess(page);
      expect(validationMessage).to.equal(foHummingbirdContactUsPage.validationMessage);
    });
  });

  describe('BO : View message', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Customer Service > Customer Service\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToOrderMessagesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.customerServiceParentLink,
        boDashboardPage.customerServiceLink,
      );

      const pageTitle = await boCustomerServicePage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomerServicePage.pageTitle);
    });

    it('should get the customer service id and the date', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getMessageID', baseContext);

      idCustomer = await boCustomerServicePage.getTextColumn(page, 1, 'id_customer_thread');
      expect(parseInt(idCustomer, 10)).to.be.at.least(0);

      messageDateTime = await boCustomerServicePage.getTextColumn(page, 1, 'date');
    });

    it('should go to view message page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToViewMessagePage', baseContext);

      const isMarkAsReadRequest = (request: Request): boolean => {
        const data = new URLSearchParams(request.postData() || '');

        return request.method() === 'POST'
          && new URL(request.url()).pathname.endsWith('/index.php')
          && data.get('controller') === 'AdminCustomerThreads'
          && data.get('action') === 'markAsRead';
      };
      const requests: Request[] = [];
      const captureRequest = (request: Request): void => {
        if (isMarkAsReadRequest(request)) {
          requests.push(request);
        }
      };
      page.on('request', captureRequest);

      try {
        const [request] = await Promise.all([
          page.waitForRequest(isMarkAsReadRequest),
          boCustomerServicePage.goToViewMessagePage(page),
        ]);
        const pageTitle = await boCustomerServiceViewPage.getPageTitle(page);
        expect(pageTitle).to.contains(boCustomerServiceViewPage.pageTitle);

        const data = new URLSearchParams(request.postData() || '');
        const thread = page.locator('#customer-thread-view');
        const token = await thread.getAttribute('data-mark-as-read-token');
        expect(data.get('ajax')).to.equal('1');
        expect(Number(data.get('id_thread'))).to.equal(Number(idCustomer));
        expect(Boolean(token) && data.get('token') === token).to.equal(true);
        const response = await request.response();
        expect(response?.ok()).to.equal(true);

        // The 3-second read timer must not repeat after its first request.
        await page.waitForTimeout(3500);
        expect(requests).to.have.length(1);
      } finally {
        page.off('request', captureRequest);
      }
    });

    it('should toggle the forward fields and preserve a typed comment without forwarding', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'forwardDialogControls', baseContext);

      const isModalVisible = await boCustomerServiceViewPage.clickOnForwardMessageButton(page);
      expect(isModalVisible).to.equal(true);
      const modal = page.locator('#myModal');
      const recipient = modal.locator('select[name="id_employee_forward"]');
      const forward = modal.locator('button[name="submitForward"]');
      const commentField = modal.locator('#message_forward');
      const comment = commentField.locator('textarea[name="message_forward"]');
      const emailField = modal.locator('#message_forward_email');

      expect(await recipient.inputValue()).to.equal('-1');
      expect(await forward.isDisabled()).to.equal(true);
      expect(await commentField.isVisible()).to.equal(false);
      expect(await emailField.isVisible()).to.equal(false);

      const employeeId = await recipient.locator('option:not([value="-1"]):not([value="0"])')
        .first().getAttribute('value');
      expect(employeeId).not.to.equal(null);
      await recipient.selectOption(employeeId || '');
      await commentField.waitFor({state: 'visible'});
      expect(await forward.isEnabled()).to.equal(true);
      expect(await emailField.isVisible()).to.equal(false);
      expect(await comment.inputValue()).not.to.equal('');
      await comment.click();
      expect(await comment.inputValue()).to.equal('');
      await comment.fill('A comment that must be preserved');
      await comment.click();
      expect(await comment.inputValue()).to.equal('A comment that must be preserved');

      await recipient.selectOption('0');
      await emailField.waitFor({state: 'visible'});
      expect(await forward.isEnabled()).to.equal(true);
      expect(await commentField.isVisible()).to.equal(true);
      expect(await comment.inputValue()).to.equal('A comment that must be preserved');
      const email = emailField.locator('input[name="email"]');
      await email.fill('local-test@example.invalid');
      await recipient.selectOption(employeeId || '');
      await emailField.waitFor({state: 'hidden'});
      await recipient.selectOption('0');
      await emailField.waitFor({state: 'visible'});
      expect(await email.inputValue()).to.equal('local-test@example.invalid');

      await recipient.selectOption('-1');
      await commentField.waitFor({state: 'hidden'});
      await emailField.waitFor({state: 'hidden'});
      expect(await forward.isDisabled()).to.equal(true);
      await recipient.selectOption(employeeId || '');
      await commentField.waitFor({state: 'visible'});
      expect(await comment.inputValue()).to.equal('A comment that must be preserved');
      expect(await emailField.isVisible()).to.equal(false);
      expect(await forward.isEnabled()).to.equal(true);

      await modal.locator('button[data-dismiss="modal"]').last().click();
      await modal.waitFor({state: 'hidden'});
    });

    it('should check the thread form', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkThreadForm', baseContext);

      const badgeNumber = await boCustomerServiceViewPage.getBadgeNumber(page);
      expect(badgeNumber).to.contains(idCustomer);

      const text = await boCustomerServiceViewPage.getCustomerMessage(page);
      expect(text).to.contains(contactUsData.emailAddress);
      expect(text).to.contains(contactUsData.subject);
      expect(text).to.contains(`${messageDateTime.substring(0, 10)} - ${messageDateTime.substring(11, 16)}`);
      expect(text).to.contains('Attachment');
      expect(text).to.contains(contactUsData.message);
    });

    it('should check your answer form', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkYourAnswerForm', baseContext);

      // Check that title has email on it
      const titleContent = await boCustomerServiceViewPage.getYourAnswerFormTitle(page);
      expect(titleContent).to.contains(`Your answer to ${contactUsData.emailAddress}`);

      // Check form content
      const formContent = await boCustomerServiceViewPage.getYourAnswerFormContent(page);
      expect(formContent).to.contains('Dear Customer, Regards, Customer service');
    });

    it('should check orders and messages timeline', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkOrdersAndMessagesForm', baseContext);

      const text = await boCustomerServiceViewPage.getOrdersAndMessagesTimeline(page);
      expect(text).to.contains('Orders and messages timeline');
      expect(text).to.contains(`${messageDateTime.substring(0, 10)} - ${messageDateTime.substring(11, 16)}`);
      expect(text).to.contains(`Message to: ${contactUsData.subject}`);
      expect(text).to.contains(contactUsData.message);
    });
  });

  describe('BO : Delete the message', async () => {
    it('should go to \'Customer Service > Customer Service\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToOrderMessagesPageToDelete', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.customerServiceParentLink,
        boDashboardPage.customerServiceLink,
      );

      const pageTitle = await boCustomerServicePage.getPageTitle(page);
      expect(pageTitle).to.contains(boCustomerServicePage.pageTitle);
    });

    it('should delete the message', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'deleteMessage', baseContext);

      const textResult = await boCustomerServicePage.deleteMessage(page, 1);
      expect(textResult).to.contains(boCustomerServicePage.successfulDeleteMessage);
    });
  });
});
