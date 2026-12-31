import seedFaker from '@utils/faker';
import testContext from '@utils/testContext';
import {expect, test} from '@playwright/test';

// Import common tests
import {enableMerchandiseReturns, disableMerchandiseReturns} from '@commonTests/BO/customerService/merchandiseReturns';
import {deleteProductTest} from '@commonTests/BO/catalog/product';
import {deleteCustomerTest} from '@commonTests/BO/customers/customer';

import {
  boCustomersPage,
  boCustomersCreatePage,
  boCustomerServicePage,
  boDashboardPage,
  boLoginPage,
  boMerchandiseReturnsPage,
  boMonitoringPage,
  boOrdersPage,
  boOrdersViewBasePage,
  boProductsPage,
  boProductsCreatePage,
  boShoppingCartsPage,
  boStatisticsPage,
  type BrowserContext,
  dataCustomers,
  dataOrders,
  dataOrderStatuses,
  dataPaymentMethods,
  FakerContactMessage,
  FakerCustomer,
  FakerProduct,
  foHummingbirdCartPage,
  foHummingbirdCheckoutPage,
  foHummingbirdCheckoutOrderConfirmationPage,
  foHummingbirdContactUsPage,
  foHummingbirdHomePage,
  foHummingbirdLoginPage,
  foHummingbirdMyAccountPage,
  foHummingbirdMyMerchandiseReturnsPage,
  foHummingbirdMyOrderDetailsPage,
  foHummingbirdMyOrderHistoryPage,
  foHummingbirdProductPage,
  modProductCommentsBoMain,
  modPsEmailSubscriptionBoMain,
  type Page,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_dashboard_activityOverview';
seedFaker(baseContext);

test.describe('BO - Dashboard : Activity overview', () => {
  let browserContext: BrowserContext;
  let page: Page;
  let activeShoppingCarts: number;
  let numberOfReturnExchanges: number;
  let ordersNumber: number;
  let outOfStockProductNumber: number;
  let messagesNumber: number;
  let newCustomersNumber: number;
  let newSubscriptionsNumber: number;
  let totalSubscribersNumber: number;

  // Data to create product out of stock
  const productData: FakerProduct = new FakerProduct({
    type: 'standard',
    quantity: 0,
    status: true,
  });

  const contactUsData: FakerContactMessage = new FakerContactMessage({
    subject: 'Customer service',
    reference: dataOrders.order_1.reference,
  });

  const createCustomerData: FakerCustomer = new FakerCustomer({newsletter: true});

  enableMerchandiseReturns(baseContext);

  test.describe(() => {
    test.describe.configure({mode: 'serial'});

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

      test.describe('Check Active shopping carts', () => {
        test('should click on Active shopping carts link and check shopping carts page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickActiveShoppingCarts', baseContext);

          await boDashboardPage.clickOnActiveShoppingCartsLink(page);

          const pageTitle = await boShoppingCartsPage.getPageTitle(page);
          expect(pageTitle).toBe(boShoppingCartsPage.pageTitle);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard2', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should get the number of active shopping carts', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfActiveShoppingCarts', baseContext);

          activeShoppingCarts = await boDashboardPage.getNumberOfActiveShoppingCarts(page);
        });

        test('should view my shop', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'viewMyShop2', baseContext);

          page = await boDashboardPage.viewMyShop(page);
          await foHummingbirdHomePage.changeLanguage(page, 'en');

          const isHomePage = await foHummingbirdHomePage.isHomePage(page);
          expect(isHomePage).toBe(true);
        });

        test('should go to login page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToLoginFO2', baseContext);

          await foHummingbirdHomePage.goToLoginPage(page);

          const pageTitle = await foHummingbirdLoginPage.getPageTitle(page);
          expect(pageTitle).toContain(foHummingbirdLoginPage.pageTitle);
        });

        test('should sign in with default customer', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'sighInFO2', baseContext);

          await foHummingbirdLoginPage.customerLogin(page, dataCustomers.johnDoe);

          const isCustomerConnected = await foHummingbirdLoginPage.isCustomerConnected(page);
          expect(isCustomerConnected, 'Customer is not connected').toBe(true);
        });

        test('should add product to cart', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'addProductToCart', baseContext);

          // Go to home page
          await foHummingbirdLoginPage.goToHomePage(page);
          // Go to the first product page
          await foHummingbirdHomePage.goToProductPage(page, 1);
          // Add the product to the cart
          await foHummingbirdProductPage.addProductToTheCart(page);

          const notificationsNumber = await foHummingbirdCartPage.getCartNotificationsNumber(page);
          expect(notificationsNumber).toBe(1);
        });

        test('should go to delivery step', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToDeliveryStep', baseContext);

          // Proceed to checkout the shopping cart
          await foHummingbirdCartPage.clickOnProceedToCheckout(page);

          // Address step - Go to delivery step
          const isStepAddressComplete = await foHummingbirdCheckoutPage.goToDeliveryStep(page);
          expect(isStepAddressComplete, 'Step Address is not complete').toBe(true);
        });

        test('should go to payment step', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToPaymentStep', baseContext);

          // Delivery step - Go to payment step
          const isStepDeliveryComplete = await foHummingbirdCheckoutPage.goToPaymentStep(page);
          expect(isStepDeliveryComplete, 'Step Address is not complete').toBe(true);
        });

        test('should choose payment method and confirm the order', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'confirmOrder', baseContext);

          // Payment step - Choose payment step
          await foHummingbirdCheckoutPage.choosePaymentAndOrder(page, dataPaymentMethods.wirePayment.moduleName);

          // Check the confirmation message
          const cardTitle = await foHummingbirdCheckoutOrderConfirmationPage.getOrderConfirmationCardTitle(page);
          expect(cardTitle).toContain(foHummingbirdCheckoutOrderConfirmationPage.orderConfirmationCardTitle);
        });

        test('should go back to BO', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToBO2', baseContext);

          // Close page and init page objects
          page = await foHummingbirdCheckoutOrderConfirmationPage.closePage(browserContext, page, 0);
          await boShoppingCartsPage.reloadPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toContain(boDashboardPage.pageTitle);
        });

        test('should check the number of active shopping carts', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkNumberOfShoppingCarts', baseContext);

          const newActiveShoppingCarts = await boDashboardPage.getNumberOfActiveShoppingCarts(page);
          expect(newActiveShoppingCarts).toBe(activeShoppingCarts + 1);
        });
      });
    });

    test.describe('Check currently pending block', () => {
      test.describe('Check orders', () => {
        test('should get Orders number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getOrdersNumber', baseContext);

          ordersNumber = await boDashboardPage.getNumberOfOrders(page);
        });

        test('should click on Orders link and check Orders page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnOrdersLink', baseContext);

          await boDashboardPage.clickOnOrdersLink(page);

          const pageTitle = await boOrdersPage.getPageTitle(page);
          expect(pageTitle).toContain(boOrdersPage.pageTitle);
        });

        test('should change the first order status to Processing in progress', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'changeOrderStatus1', baseContext);

          const textResult = await boOrdersPage.setOrderStatus(page, 1, dataOrderStatuses.processingInProgress);
          expect(textResult).toBe(boOrdersPage.successfulUpdateMessage);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard3', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should check Orders number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkOrdersNumber', baseContext);

          const newOrdersNumber = await boDashboardPage.getNumberOfOrders(page);
          expect(newOrdersNumber).toBe(ordersNumber + 1);
        });
      });

      test.describe('Check Return/Exchanges', () => {
        test('should get Return/Exchange number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getReturnExchangeNumber', baseContext);

          numberOfReturnExchanges = await boDashboardPage.getNumberOfReturnExchange(page);
        });

        test('should click on Return/Exchange link and check merchandise returns page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnReturnExchangeLink', baseContext);

          await boDashboardPage.clickOnReturnExchangeLink(page);

          const pageTitle = await boMerchandiseReturnsPage.getPageTitle(page);
          expect(pageTitle).toContain(boMerchandiseReturnsPage.pageTitle);
        });

        test('should go to orders page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToOrdersPage2', baseContext);

          await boDashboardPage.goToSubMenu(
            page,
            boDashboardPage.ordersParentLink,
            boDashboardPage.ordersLink,
          );

          const pageTitle = await boOrdersPage.getPageTitle(page);
          expect(pageTitle).toContain(boOrdersPage.pageTitle);
        });

        test('should change the first order status to Delivered', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'changeOrderStatus2', baseContext);

          const textResult = await boOrdersPage.setOrderStatus(page, 1, dataOrderStatuses.delivered);
          expect(textResult).toBe(boOrdersPage.successfulUpdateMessage);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard4', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should view my shop', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'viewMyShop3', baseContext);

          page = await boOrdersViewBasePage.viewMyShop(page);
          await foHummingbirdHomePage.changeLanguage(page, 'en');

          const isHomePage = await foHummingbirdHomePage.isHomePage(page);
          expect(isHomePage, 'Home page is not displayed').toBe(true);
        });

        test('should go to account page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToAccountPage', baseContext);

          await foHummingbirdHomePage.goToMyAccountPage(page);

          const pageTitle = await foHummingbirdMyAccountPage.getPageTitle(page);
          expect(pageTitle).toContain(foHummingbirdMyAccountPage.pageTitle);
        });

        test('should go to \'Order history and details\' page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToOrderHistoryPage', baseContext);

          await foHummingbirdMyAccountPage.goToHistoryAndDetailsPage(page);

          const pageTitle = await foHummingbirdMyOrderHistoryPage.getPageTitle(page);
          expect(pageTitle).toContain(foHummingbirdMyOrderHistoryPage.pageTitle);
        });

        test('should go to the first order in the list and check the existence of order return form', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'isOrderReturnFormVisible', baseContext);

          await foHummingbirdMyOrderHistoryPage.goToDetailsPage(page, 1);

          const result = await foHummingbirdMyOrderDetailsPage.isOrderReturnFormVisible(page);
          expect(result).toBe(true);
        });

        test('should create a merchandise return', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'createMerchandiseReturn', baseContext);

          await foHummingbirdMyOrderDetailsPage.requestMerchandiseReturn(page, 'test', 1, [{quantity: 1}]);

          const pageTitle = await foHummingbirdMyMerchandiseReturnsPage.getPageTitle(page);
          expect(pageTitle).toContain(foHummingbirdMyMerchandiseReturnsPage.pageTitle);
        });

        test('should close the FO page and go back to BO', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'closeFoAndGoBackToBO', baseContext);

          page = await foHummingbirdMyOrderDetailsPage.closePage(browserContext, page, 0);
          await boDashboardPage.reloadPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toContain(boDashboardPage.pageTitle);
        });

        test('should check Return/Exchange number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkReturnExchangeNumber', baseContext);

          const newNumberOfReturnExchanges = await boDashboardPage.getNumberOfReturnExchange(page);
          expect(newNumberOfReturnExchanges).toBe(numberOfReturnExchanges + 1);
        });
      });

      test.describe('Check Abandoned carts', () => {
        test('should check Abandoned carts number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getAbandonedCartsNumber', baseContext);

          const abandonedCartsNumber = await boDashboardPage.getNumberOfAbandonedCarts(page);
          expect(abandonedCartsNumber).toBe(0);
        });

        test('should click on Abandoned carts link and check Shopping carts page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickAbandonedCartsLink', baseContext);

          await boDashboardPage.clickOnAbandonedCartsLink(page);

          const pageTitle = await boShoppingCartsPage.getPageTitle(page);
          expect(pageTitle).toContain(boShoppingCartsPage.pageTitle);
        });
      });

      test.describe('Check out of stock products', () => {
        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard5', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should get out of stock products number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getOutOfStockProducts', baseContext);

          outOfStockProductNumber = await boDashboardPage.getOutOfStockProducts(page);
        });

        test('should click on Out of stock products link and check Monitoring page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOutOfStockLink', baseContext);

          await boDashboardPage.clickOnOutOfStockProductsLink(page);

          const pageTitle = await boMonitoringPage.getPageTitle(page);
          expect(pageTitle).toContain(boMonitoringPage.pageTitle);
        });

        test('should go to \'Catalog > Products\' page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToProductsPage', baseContext);

          await boDashboardPage.goToSubMenu(
            page,
            boDashboardPage.catalogParentLink,
            boDashboardPage.productsLink,
          );
          await boProductsPage.closeSfToolBar(page);

          const pageTitle = await boProductsPage.getPageTitle(page);
          expect(pageTitle).toContain(boProductsPage.pageTitle);
        });

        test('should click on \'New product\' button and check new product modal', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnNewProductButton', baseContext);

          const isModalVisible = await boProductsPage.clickOnNewProductButton(page);
          expect(isModalVisible).toBe(true);
        });

        test('should choose \'Standard product\' and go to new product page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'chooseStandardProduct', baseContext);

          await boProductsPage.selectProductType(page, productData.type);
          await boProductsPage.clickOnAddNewProduct(page);

          const pageTitle = await boProductsCreatePage.getPageTitle(page);
          expect(pageTitle).toContain(boProductsCreatePage.pageTitle);
        });

        test('should create out of stock product', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'createStandardProduct', baseContext);

          const createProductMessage = await boProductsCreatePage.setProduct(page, productData);
          expect(createProductMessage).toBe(boProductsCreatePage.successfulUpdateMessage);
        });

        test('should go back to dashboard page after creating the product', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard6', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should check out of stock products number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkOutOfStockProductsNumber', baseContext);

          const newOutOfStockProductNumber = await boDashboardPage.getOutOfStockProducts(page);
          expect(newOutOfStockProductNumber).toBe(outOfStockProductNumber + 1);
        });
      });
    });

    test.describe('Check notifications block', () => {
      test.describe('Check new messages', () => {
        test('should get new message number', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getNewMessagesNumber', baseContext);

          messagesNumber = await boDashboardPage.getNumberOfNewMessages(page);
        });

        test('should click on New messages link and check Customer service page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnNewMessagesLink', baseContext);

          await boDashboardPage.clickOnNewMessagesLink(page);

          const pageTitle = await boCustomerServicePage.getPageTitle(page);
          expect(pageTitle).toContain(boCustomerServicePage.pageTitle);
        });

        test('should view my store', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goToFO', baseContext);

          page = await boDashboardPage.viewMyShop(page);
          await foHummingbirdHomePage.changeLanguage(page, 'en');

          const isHomePage = await foHummingbirdHomePage.isHomePage(page);
          expect(isHomePage).toBe(true);
        });

        test('should to contact us page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goOnContactPage', baseContext);

          await foHummingbirdHomePage.goToFooterLink(page, 'Contact us');

          const pageTitle = await foHummingbirdContactUsPage.getPageTitle(page);
          expect(pageTitle).toBe(foHummingbirdContactUsPage.pageTitle);
        });

        test('should send message to customer service', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'sendMessage', baseContext);

          await foHummingbirdContactUsPage.sendMessage(page, contactUsData);

          const validationMessage = await foHummingbirdContactUsPage.getAlertSuccess(page);
          expect(validationMessage).toBe(foHummingbirdContactUsPage.validationMessage);
        });

        test('should go back to BO', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToBo3', baseContext);

          page = await foHummingbirdContactUsPage.closePage(browserContext, page, 0);

          const pageTitle = await boCustomerServicePage.getPageTitle(page);
          expect(pageTitle).toContain(boCustomerServicePage.pageTitle);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard7', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should check the number of new messages', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkNumberOfNewMessages', baseContext);

          const newMessagesNumber = await boDashboardPage.getNumberOfNewMessages(page);
          expect(newMessagesNumber).toBe(messagesNumber + 1);
        });
      });

      test.describe('Check Product reviews', () => {
        test('should get the number of product reviews', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfProductReviews', baseContext);

          const productReviewsNumber = await boDashboardPage.getNumberOfProductReviews(page);
          expect(productReviewsNumber).toBe(0);
        });

        test('should click on Products reviews link and check Product comments page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnProductReviewLink', baseContext);

          await boDashboardPage.clickOnProductReviewsLink(page);

          const pageTitle = await modProductCommentsBoMain.getPageSubTitle(page);
          expect(pageTitle).toBe(modProductCommentsBoMain.pageTitle);
        });
      });
    });

    test.describe('Check Customers & Newsletters block', () => {
      test('should go back to dashboard page', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard8', baseContext);

        await boShoppingCartsPage.goToDashboardPage(page);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toBe(boDashboardPage.pageTitle);
      });

      test('should get the number of customers', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfCustomers', baseContext);

        newCustomersNumber = await boDashboardPage.getNumberOfNewCustomers(page);
      });

      test('should get the number of new subscriptions', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfNewSubscriptions', baseContext);

        newSubscriptionsNumber = await boDashboardPage.getNumberOfNewSubscriptions(page);
      });

      test('should get the number of total subscribers', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfTotalSubscribers', baseContext);

        totalSubscribersNumber = await boDashboardPage.getNumberOfTotalSubscribers(page);
      });

      test.describe('Check Customers', () => {
        test('should click on New customers link and check Customers page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnNewCustomersLink', baseContext);

          await boDashboardPage.clickOnNewCustomersLink(page);

          const pageTitle = await boCustomersPage.getPageTitle(page);
          expect(pageTitle).toBe(boCustomersPage.pageTitle);
        });

        test('should create new customer and enable newsletter status', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'createNewCustomer', baseContext);

          await boCustomersPage.goToAddNewCustomerPage(page);

          const textResult = await boCustomersCreatePage.createEditCustomer(page, createCustomerData);
          expect(textResult).toBe(boCustomersPage.successfulCreationMessage);

          await boCustomersPage.setNewsletterStatus(page, 1, true);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard9', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });

        test('should check the number of new customers', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkNumberOfNewCustomer', baseContext);

          const newCustomers = await boDashboardPage.getNumberOfNewCustomers(page);
          expect(newCustomers).toBe(newCustomersNumber + 1);
        });
      });

      test.describe('Check New Subscriptions', () => {
        test('should check the number of new subscriptions', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkNumberOfNewSubscriptions', baseContext);

          const newSubscriptions = await boDashboardPage.getNumberOfNewSubscriptions(page);
          expect(newSubscriptions).toBe(newSubscriptionsNumber + 1);
        });

        test('should click on new subscriptions link and check Stats page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnNewSubscriptionsLink', baseContext);

          await boDashboardPage.clickOnNewSubscriptionsLink(page);

          const pageTitle = await boStatisticsPage.getPageTitle(page);
          expect(pageTitle).toBe(boStatisticsPage.pageTitle);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard10', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });
      });

      test.describe('Check Total subscribers', () => {
        test('should check the number of total subscribers', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkNumberOfTotalSubscribers', baseContext);

          const newTotalSubscribers = await boDashboardPage.getNumberOfTotalSubscribers(page);
          expect(newTotalSubscribers).toBe(totalSubscribersNumber + 1);
        });

        test('should click on Total subscribers link and check Newsletter subscription page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnTotalSubscribersLink', baseContext);

          await boDashboardPage.clickOnTotalSubscribersLink(page);

          const pageTitle = await modPsEmailSubscriptionBoMain.getPageSubTitle(page);
          expect(pageTitle).toBe(modPsEmailSubscriptionBoMain.pageTitle);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard11', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });
      });
    });

    test.describe('Check Traffic block', () => {
      test.describe('Check Visits', () => {
        test('should get the number of visits', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'getNumberOfVisits', baseContext);

          newCustomersNumber = await boDashboardPage.getNumberOfVisits(page);
        });

        test('should click on Visits link and check Stats page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnVisitsLink', baseContext);

          await boDashboardPage.clickOnVisitsLink(page);

          const pageTitle = await boStatisticsPage.getPageTitle(page);
          expect(pageTitle).toBe(boStatisticsPage.pageTitle);
        });

        test('should go back to dashboard page', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'goBackToDashboard12', baseContext);

          await boShoppingCartsPage.goToDashboardPage(page);

          const pageTitle = await boDashboardPage.getPageTitle(page);
          expect(pageTitle).toBe(boDashboardPage.pageTitle);
        });
      });

      test.describe('Check Traffic Sources', () => {
        test('should check traffic sources', async () => {
          await testContext.addContextItem(test.info(), 'testIdentifier', 'checkTrafficSources', baseContext);

          const trafficSources = await boDashboardPage.getTrafficSources(page);

          const labels = trafficSources.map((source) => source.label);
          const values = trafficSources.map((source) => source.value);

          // Which hosts are listed, and in which order, depends on the visits the CI setup logged before the campaign
          expect(labels).toContain('Direct link');
          expect(['Direct link', 'prestashop.com', 'localhost']).toEqual(expect.arrayContaining(labels));
          expect(values).toEqual([...values].sort((a, b) => b - a));
        });
      });
    });

    test.describe('Configuration', () => {
      test('should click on configure link', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'clickOnConfigureLink', baseContext);

        const isConfigureFormVisible = await boDashboardPage.clickOnConfigureActivityOverviewLink(page);
        expect(isConfigureFormVisible).toBe(true);
      });

      test('should update the form', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'setFormActivityOverview', baseContext);

        await boDashboardPage.setFormActivityOverview(page, 45, 45, 12, 96);
        await boDashboardPage.reloadPage(page);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toBe(boDashboardPage.pageTitle);
      });

      test('should check the updated form', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkFormActivityOverview', baseContext);

        const isConfigureFormVisible = await boDashboardPage.clickOnConfigureActivityOverviewLink(page);
        expect(isConfigureFormVisible).toBe(true);

        const numActiveCarts = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'active_cart'), 10);
        expect(numActiveCarts).toBe(30);

        const numOnlineVisitor = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'online_visitor'), 10);
        expect(numOnlineVisitor).toBe(30);

        const numAbandonedCartMin = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'abandoned_cart_min'), 10);
        expect(numAbandonedCartMin).toBe(24);

        const numAbandonedCartMax = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'abandoned_cart_max'), 10);
        expect(numAbandonedCartMax).toBe(48);
      });

      test('should reset the form', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'resetFormActivityOverview', baseContext);

        await boDashboardPage.setFormActivityOverview(page, 30, 30, 24, 48);
        await boDashboardPage.reloadPage(page);

        const pageTitle = await boDashboardPage.getPageTitle(page);
        expect(pageTitle).toBe(boDashboardPage.pageTitle);
      });

      test('should check the reset form', async () => {
        await testContext.addContextItem(test.info(), 'testIdentifier', 'checkFormActivityOverviewReset', baseContext);

        const isConfigureFormVisible = await boDashboardPage.clickOnConfigureActivityOverviewLink(page);
        expect(isConfigureFormVisible).toBe(true);

        const numActiveCarts = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'active_cart'), 10);
        expect(numActiveCarts).toBe(45);

        const numOnlineVisitor = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'online_visitor'), 10);
        expect(numOnlineVisitor).toBe(45);

        const numAbandonedCartMin = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'abandoned_cart_min'), 10);
        expect(numAbandonedCartMin).toBe(12);

        const numAbandonedCartMax = parseInt(await boDashboardPage.getFormActivityOverviewValue(page, 'abandoned_cart_max'), 10);
        expect(numAbandonedCartMax).toBe(96);
      });
    });
  });

  // Post-condition : Delete created customer
  deleteCustomerTest(createCustomerData, baseContext);

  // Post-condition : Delete created product
  deleteProductTest(productData, baseContext);

  // Post-condition : Disable merchandise returns
  disableMerchandiseReturns(baseContext);
});
