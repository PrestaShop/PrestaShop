// Import utils
import testContext from '@utils/testContext';

// Import commonTests
import {createOrderByCustomerTest} from '@commonTests/FO/hummingbird/order';

import {
  boDashboardPage,
  boLoginPage,
  boOrdersPage,
  boOrdersViewBlockTabListPage,
  type BrowserContext,
  dataCarriers,
  dataCustomers,
  dataOrderStatuses,
  dataPaymentMethods,
  dataProducts,
  FakerOrder,
  FakerOrderShipping,
  type Page,
  utilsDate,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

import {expect} from 'chai';

const baseContext: string = 'functional_BO_orders_orders_viewAndEditOrder_carriersTab';

/*
Pre-condition :
- Create order by default customer
Scenario :
- Check carriers number from Carriers tab
- Check shipping details
- Update carrier and tracking number and check details
 */

describe('BO - Orders - View and edit order : Check order carriers tab', async () => {
  let browserContext: BrowserContext;
  let page: Page;

  const today: string = utilsDate.getDateFormat('mm/dd/yyyy');
  const shippingDetailsData: FakerOrderShipping = new FakerOrderShipping({
    trackingNumber: '0523698',
    carrier: dataCarriers.myCarrier.name,
    carrierID: dataCarriers.myCarrier.id,
  });
  const shippingDetailsCost: string = '€8.40';
  // New order by customer data
  const orderByCustomerData: FakerOrder = new FakerOrder({
    customer: dataCustomers.johnDoe,
    products: [
      {
        product: dataProducts.demo_1,
        quantity: 1,
      },
    ],
    paymentMethod: dataPaymentMethods.wirePayment,
  });

  // Pre-condition - Create order by default customer
  createOrderByCustomerTest(orderByCustomerData, baseContext);

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  // 1 - Go to view order page
  describe('Go to view order page', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Orders > Orders\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToOrdersPage1', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.ordersParentLink,
        boDashboardPage.ordersLink,
      );
      await boOrdersPage.closeSfToolBar(page);

      const pageTitle = await boOrdersPage.getPageTitle(page);
      expect(pageTitle).to.contains(boOrdersPage.pageTitle);
    });

    it('should reset all filters', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetOrderTableFilters1', baseContext);

      const numberOfOrders = await boOrdersPage.resetAndGetNumberOfLines(page);
      expect(numberOfOrders).to.be.above(0);
    });

    it(`should filter the Orders table by 'Customer: ${dataCustomers.johnDoe.lastName}'`, async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'filterByCustomer1', baseContext);

      await boOrdersPage.filterOrders(page, 'input', 'customer', dataCustomers.johnDoe.lastName);

      const textColumn = await boOrdersPage.getTextColumn(page, 'customer', 1);
      expect(textColumn).to.contains(dataCustomers.johnDoe.lastName);
    });

    it('should view the order', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'orderPageTabListBlock1', baseContext);

      await boOrdersPage.goToOrder(page, 1);

      const pageTitle = await boOrdersViewBlockTabListPage.getPageTitle(page);
      expect(pageTitle).to.contains(boOrdersViewBlockTabListPage.pageTitle);
    });
  });

  // 2 - Check carriers tab
  describe('Check carriers tab', async () => {
    it('should click on \'Carriers\' tab', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'displayCarriersTab', baseContext);

      const isTabOpened = await boOrdersViewBlockTabListPage.goToCarriersTab(page);
      expect(isTabOpened).to.eq(true);
    });

    it('should check that the carriers number is equal to 1', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkCarriersNumber', baseContext);

      const carriersNumber = await boOrdersViewBlockTabListPage.getCarriersNumber(page);
      expect(carriersNumber).to.be.equal(1);
    });

    it('should check the carrier details', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkCarrierDetails', baseContext);

      const result = await boOrdersViewBlockTabListPage.getCarrierDetails(page);
      await Promise.all([
        expect(result.date).to.equal(today),
        expect(result.carrier).to.equal(dataCarriers.clickAndCollect.name),
        expect(result.weight).to.equal(`${dataProducts.demo_1.packageDimensionWeight}00 kg`),
        expect(result.shippingCost).to.equal('€0.00'),
        expect(result.trackingNumber).to.equal(''),
      ]);
    });

    it('should click on \'Edit\' link and check the modal', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'clickOnEditLink', baseContext);

      const isModalVisible = await boOrdersViewBlockTabListPage.clickOnEditLink(page);
      expect(isModalVisible, 'Edit shipping modal is not visible!').to.eq(true);

      // Check the default shipping options in the modal.
      expect(await page.locator('#update_order_shipping_set_shipped_state').isChecked()).to.equal(false);
      expect(await page.locator('#update_order_shipping_send_in_transit_email').isChecked()).to.equal(true);
    });

    it('should update the carrier and add a tracking number', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'updateTrackingNumber', baseContext);

      const textResult = await boOrdersViewBlockTabListPage.setShippingDetails(page, shippingDetailsData);
      expect(textResult).to.equal(boOrdersViewBlockTabListPage.successfulUpdateMessage);
      expect(await boOrdersViewBlockTabListPage.getOrderStatus(page)).to.equal(dataOrderStatuses.awaitingBankWire.name);
      expect(await boOrdersViewBlockTabListPage.getStatusesNumber(page)).to.equal(1);
    });

    it('should check the updated carrier details', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkUpdatedCarrierDetails', baseContext);

      await boOrdersViewBlockTabListPage.goToCarriersTab(page);

      const result = await boOrdersViewBlockTabListPage.getCarrierDetails(page);
      await Promise.all([
        expect(result.date).to.equal(today),
        expect(result.carrier).to.equal(shippingDetailsData.carrier),
        expect(result.weight).to.equal(`${dataProducts.demo_1.packageDimensionWeight}00 kg`),
        expect(result.shippingCost).to.equal(shippingDetailsCost),
        expect(result.trackingNumber).to.equal(shippingDetailsData.trackingNumber),
      ]);
    });

    it('should mark the order as shipped only once across two shipping updates', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'markAsShippedOnce', baseContext);

      // Reopening the form exercises both the status change and a submission on an already shipped order.
      for (let submission = 0; submission < 2; submission++) {
        await boOrdersViewBlockTabListPage.goToCarriersTab(page);
        await boOrdersViewBlockTabListPage.clickOnEditLink(page);
        await page.getByText('Mark order as shipped', {exact: true}).click();

        const result = await boOrdersViewBlockTabListPage.setShippingDetails(page, shippingDetailsData);
        expect(result).to.equal(boOrdersViewBlockTabListPage.successfulUpdateMessage);
        expect(await boOrdersViewBlockTabListPage.getOrderStatus(page)).to.equal(dataOrderStatuses.shipped.name);
        expect(await boOrdersViewBlockTabListPage.getStatusesNumber(page)).to.equal(2);
      }
    });
  });
});
