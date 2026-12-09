import testContext from '@utils/testContext';
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';
import {expect} from 'chai';

import {
  type APIRequestContext,
  type APIResponse,
  boAddressesPage,
  boCarriersPage,
  boDashboardPage,
  boLoginPage,
  boProductsPage,
  type BrowserContext,
  dataAddresses,
  dataCarriers,
  dataProducts,
  type FakerAddress,
  type FakerCarrier,
  type Page,
  utilsAPI,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_carrier_getCarriersSearchCompatibleCarriers';

type RequestParams = {
  addressId?: number,
  'productQuantities[0][productId]'?: number,
  'productQuantities[0][quantity]'?: number,
};

describe('API : GET /carriers/search-compatible-carriers', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let jsonResponse: any;

  const clientScope: string = 'carrier_read';
  const unknownId: number = 999999;

  const requestEndpoint = async (params: RequestParams): Promise<APIResponse> => apiContext.get(
    'carriers/search-compatible-carriers',
    {
      headers: {
        Authorization: `Bearer ${accessToken}`,
      },
      params,
    },
  );

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    apiContext = await utilsPlaywright.createAPIContext(global.API.URL);
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  describe('API : Fetch the access token', async () => {
    it(`should request the endpoint /access_token with scope ${clientScope}`, async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestOauth2Token', baseContext);

      accessToken = await requestAccessToken(clientScope);
    });
  });

  describe('BackOffice : Login', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });
  });

  [
    {
      address: dataAddresses.address_2,
      expectedCarriers: [dataCarriers.clickAndCollect, dataCarriers.myCarrier],
    },
    {
      address: dataAddresses.address_5,
      // "Click and collect" only covers the zone Europe
      expectedCarriers: [dataCarriers.myCarrier],
    },
  ].forEach((test: {address: FakerAddress, expectedCarriers: FakerCarrier[]}, index: number) => {
    describe(`API : Fetch Data for an address in ${test.address.country}`, async () => {
      it('should request the endpoint /carriers/search-compatible-carriers', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `requestEndpoint${index}`, baseContext);

        const apiResponse = await requestEndpoint({
          addressId: test.address.id,
          'productQuantities[0][productId]': dataProducts.demo_1.id,
          'productQuantities[0][quantity]': 1,
        });
        expect(apiResponse.status()).to.eq(200);
        expect(utilsAPI.hasResponseHeader(apiResponse, 'Content-Type')).to.eq(true);
        expect(utilsAPI.getResponseHeader(apiResponse, 'Content-Type')).to.contains('application/json');

        jsonResponse = await apiResponse.json();
      });

      it('should check the JSON Response keys', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkResponseKeys${index}`, baseContext);

        expect(jsonResponse).to.have.all.keys(
          'addressId',
          'compatibleCarriers',
          'productQuantities',
        );
        expect(jsonResponse.compatibleCarriers).to.be.an('array');

        for (let i: number = 0; i < jsonResponse.compatibleCarriers.length; i++) {
          expect(jsonResponse.compatibleCarriers[i]).to.have.all.keys(
            'carrierId',
            'name',
          );
        }
      });

      it('should check the JSON Response : `addressId` & `productQuantities`', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkResponseRequest${index}`, baseContext);

        // Query parameters reach the resource as strings
        expect(parseInt(jsonResponse.addressId, 10)).to.equal(test.address.id);
        expect(jsonResponse.productQuantities).to.have.lengthOf(1);
        expect(jsonResponse.productQuantities[0]).to.have.all.keys(
          'productId',
          'quantity',
        );
        expect(parseInt(jsonResponse.productQuantities[0].productId, 10)).to.equal(dataProducts.demo_1.id);
        expect(parseInt(jsonResponse.productQuantities[0].quantity, 10)).to.equal(1);
      });

      it('should check the JSON Response : `compatibleCarriers`', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkResponseCompatibleCarriers${index}`, baseContext);

        expect(jsonResponse.compatibleCarriers).to.have.deep.members(
          test.expectedCarriers.map((carrier) => ({
            carrierId: carrier.id,
            name: carrier.name,
          })),
        );
      });
    });

    describe(`BackOffice : Expected data for an address in ${test.address.country}`, async () => {
      it('should go to \'Customers > Addresses\' page', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `goToAddressesPage${index}`, baseContext);

        await boDashboardPage.goToSubMenu(
          page,
          boDashboardPage.customersParentLink,
          boDashboardPage.addressesLink,
        );
        await boAddressesPage.closeSfToolBar(page);

        const pageTitle = await boAddressesPage.getPageTitle(page);
        expect(pageTitle).to.contains(boAddressesPage.pageTitle);
      });

      it('should filter list by id and check the address', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkJSONAddress${index}`, baseContext);

        await boAddressesPage.resetFilter(page);
        await boAddressesPage.filterAddresses(page, 'input', 'id_address', jsonResponse.addressId.toString());

        const numAddresses = await boAddressesPage.getNumberOfElementInGrid(page);
        expect(numAddresses).to.be.equal(1);

        const addressId = parseInt(await boAddressesPage.getTextColumnFromTableAddresses(page, 1, 'id_address'), 10);
        expect(addressId).to.equal(parseInt(jsonResponse.addressId, 10));

        // The country determines the zone, so the carriers able to deliver the address
        const addressCountry = await boAddressesPage.getTextColumnFromTableAddresses(page, 1, 'country_name');
        expect(addressCountry).to.equal(test.address.country);
      });

      it('should reset all addresses filters', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `resetFilterAddresses${index}`, baseContext);

        const numberOfAddresses = await boAddressesPage.resetAndGetNumberOfLines(page);
        expect(numberOfAddresses).to.be.above(0);
      });

      it('should go to \'Catalog > Products\' page', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `goToProductsPage${index}`, baseContext);

        await boDashboardPage.goToSubMenu(page, boDashboardPage.catalogParentLink, boDashboardPage.productsLink);
        await boProductsPage.closeSfToolBar(page);

        const pageTitle = await boProductsPage.getPageTitle(page);
        expect(pageTitle).to.contains(boProductsPage.pageTitle);
      });

      it('should filter list by id and check the product', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkJSONProduct${index}`, baseContext);

        const jsonProductId = parseInt(jsonResponse.productQuantities[0].productId, 10);

        await boProductsPage.resetFilter(page);
        await boProductsPage.filterProducts(page, 'id_product', {
          min: jsonProductId,
          max: jsonProductId,
        });

        const numProducts = await boProductsPage.getNumberOfProductsFromList(page);
        expect(numProducts).to.be.equal(1);

        const productId = parseInt((await boProductsPage.getTextColumn(page, 'id_product', 1)).toString(), 10);
        expect(productId).to.equal(jsonProductId);
      });

      it('should reset all products filters', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `resetFilterProducts${index}`, baseContext);

        await boProductsPage.resetFilter(page);

        const numberOfProducts = await boProductsPage.resetAndGetNumberOfLines(page);
        expect(numberOfProducts).to.be.above(0);
      });

      it('should go to \'Shipping > Carriers\' page', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `goToCarriersPage${index}`, baseContext);

        await boDashboardPage.goToSubMenu(
          page,
          boDashboardPage.shippingLink,
          boDashboardPage.carriersLink,
        );
        await boCarriersPage.closeSfToolBar(page);

        const pageTitle = await boCarriersPage.getPageTitle(page);
        expect(pageTitle).to.contains(boCarriersPage.pageTitle);
      });

      it('should filter list by id and check the carriers', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkJSONCarriers${index}`, baseContext);

        for (let idxItem: number = 0; idxItem < jsonResponse.compatibleCarriers.length; idxItem++) {
          // eslint-disable-next-line no-loop-func
          await boCarriersPage.resetFilter(page);
          await boCarriersPage.filterTable(
            page,
            'input',
            'id_carrier',
            jsonResponse.compatibleCarriers[idxItem].carrierId.toString(),
          );

          const numCarriers = await boCarriersPage.getNumberOfElementInGrid(page);
          expect(numCarriers).to.be.equal(1);

          const carrierId = parseInt(await boCarriersPage.getTextColumn(page, 1, 'id_carrier'), 10);
          expect(carrierId).to.equal(jsonResponse.compatibleCarriers[idxItem].carrierId);

          const carrierName = await boCarriersPage.getTextColumn(page, 1, 'name');
          expect(carrierName).to.equal(jsonResponse.compatibleCarriers[idxItem].name);

          // Only enabled carriers can be compatible
          const carrierStatus = await boCarriersPage.getStatus(page, 1);
          expect(carrierStatus).to.equal(true);
        }
      });

      it('should reset all carriers filters', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `resetFilterCarriers${index}`, baseContext);

        const numberOfCarriers = await boCarriersPage.resetAndGetNumberOfLines(page);
        expect(numberOfCarriers).to.be.above(0);
      });
    });
  });

  describe('API : Check errors', async () => {
    [
      {
        identifier: 'UnknownAddress',
        title: 'an unknown address',
        params: {
          addressId: unknownId,
          'productQuantities[0][productId]': dataProducts.demo_1.id,
          'productQuantities[0][quantity]': 1,
        },
        status: 404,
      },
      {
        identifier: 'UnknownProduct',
        title: 'an unknown product',
        params: {
          addressId: dataAddresses.address_2.id,
          'productQuantities[0][productId]': unknownId,
          'productQuantities[0][quantity]': 1,
        },
        status: 404,
      },
      {
        identifier: 'MissingAddressId',
        title: 'no address',
        params: {
          'productQuantities[0][productId]': dataProducts.demo_1.id,
          'productQuantities[0][quantity]': 1,
        },
        status: 422,
      },
      {
        identifier: 'MissingProductQuantities',
        title: 'no product',
        params: {
          addressId: dataAddresses.address_2.id,
        },
        status: 422,
      },
      {
        identifier: 'MissingQuantity',
        title: 'a product without quantity',
        params: {
          addressId: dataAddresses.address_2.id,
          'productQuantities[0][productId]': dataProducts.demo_1.id,
        },
        status: 400,
      },
      {
        identifier: 'ZeroQuantity',
        title: 'a product with a zero quantity',
        params: {
          addressId: dataAddresses.address_2.id,
          'productQuantities[0][productId]': dataProducts.demo_1.id,
          'productQuantities[0][quantity]': 0,
        },
        status: 400,
      },
    ].forEach((test: {identifier: string, title: string, params: RequestParams, status: number}) => {
      it(`should request the endpoint /carriers/search-compatible-carriers with ${test.title}`, async function () {
        await testContext.addContextItem(this, 'testIdentifier', `requestEndpoint${test.identifier}`, baseContext);

        const apiResponse = await requestEndpoint(test.params);
        expect(apiResponse.status()).to.eq(test.status);
      });
    });
  });
});
