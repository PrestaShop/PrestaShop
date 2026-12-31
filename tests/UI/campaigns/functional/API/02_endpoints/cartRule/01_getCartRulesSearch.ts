import testContext from '@utils/testContext';
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';
import {createCartRuleTest, deleteCartRuleTest} from '@commonTests/BO/catalog/cartRule';
import {expect} from 'chai';

import {
  type APIRequestContext,
  boCartRulesPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  FakerCartRule,
  type Page,
  utilsAPI,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_cartRule_getCartRulesSearch';

describe('API : GET /cart-rules/search', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let cartRuleId: number;

  const clientScope: string = 'cart_rule_read';
  // The name and the code share no substring, so that each search phrase matches a single column
  const cartRuleData: FakerCartRule = new FakerCartRule({
    name: 'Cart rule searched by API',
    code: 'CRSEARCH42',
    discountType: 'Percent',
    discountPercent: 10,
  });

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    apiContext = await utilsPlaywright.createAPIContext(global.API.URL);
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  // Pre-condition: Create a cart rule with a code
  createCartRuleTest(cartRuleData, `${baseContext}_preTest`);

  describe('API : Fetch the access token', async () => {
    it(`should request the endpoint /access_token with scope ${clientScope}`, async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestOauth2Token', baseContext);
      accessToken = await requestAccessToken(clientScope);
    });
  });

  describe('BackOffice : Expected data', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Catalog > Discounts\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToDiscountsPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.discountsLink,
      );

      const pageTitle = await boCartRulesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boCartRulesPage.pageTitle);
    });

    // The legacy list hides its filter row when it holds a single cart rule: look the row up by its code instead
    it('should get the ID and the name of the cart rule', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getCartRuleFromList', baseContext);

      const codes = await boCartRulesPage.getAllRowsColumnContent(page, 'code');
      const row = codes.indexOf(cartRuleData.code) + 1;
      expect(row).to.be.gt(0);

      cartRuleId = parseInt(await boCartRulesPage.getTextColumn(page, row, 'id_cart_rule'), 10);
      expect(cartRuleId).to.be.gt(0);

      const cartRuleName = await boCartRulesPage.getTextColumn(page, row, 'name');
      expect(cartRuleName).to.eq(cartRuleData.name);
    });
  });

  [
    {
      testIdentifier: 'Code',
      label: 'part of the code',
      phrase: 'CRSEARCH',
    },
    {
      testIdentifier: 'Name',
      label: 'part of the name',
      phrase: 'searched by API',
    },
  ].forEach((arg: {testIdentifier: string, label: string, phrase: string}) => {
    describe(`API : Search cart rules by ${arg.label}`, async () => {
      let jsonResponse: any;

      it(`should request the endpoint /cart-rules/search with phrase '${arg.phrase}'`, async function () {
        await testContext.addContextItem(this, 'testIdentifier', `requestEndpointBy${arg.testIdentifier}`, baseContext);

        const apiResponse = await apiContext.get('cart-rules/search', {
          headers: {
            Authorization: `Bearer ${accessToken}`,
          },
          params: {
            phrase: arg.phrase,
          },
        });
        expect(apiResponse.status()).to.eq(200);
        expect(utilsAPI.hasResponseHeader(apiResponse, 'Content-Type')).to.eq(true);
        expect(utilsAPI.getResponseHeader(apiResponse, 'Content-Type')).to.contains('application/json');

        jsonResponse = await apiResponse.json();
      });

      it('should check the JSON Response', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkResponseBy${arg.testIdentifier}`, baseContext);

        expect(jsonResponse).to.be.an('array');
        expect(jsonResponse.length).to.eq(1);
        expect(jsonResponse[0]).to.have.all.keys(
          'cartRuleId',
          'name',
          'code',
        );
        expect(jsonResponse[0].cartRuleId).to.eq(cartRuleId);
        expect(jsonResponse[0].name).to.eq(cartRuleData.name);
        expect(jsonResponse[0].code).to.eq(cartRuleData.code);
      });
    });
  });

  describe('API : Search cart rules without result', async () => {
    it('should request the endpoint /cart-rules/search with an unknown phrase', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointNoResult', baseContext);

      const apiResponse = await apiContext.get('cart-rules/search', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
        params: {
          phrase: 'nonexistentcartrule999',
        },
      });
      expect(apiResponse.status()).to.eq(200);

      const jsonResponse = await apiResponse.json();
      expect(jsonResponse).to.be.an('array');
      expect(jsonResponse.length).to.eq(0);
    });

    it('should request the endpoint /cart-rules/search without phrase', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointNoPhrase', baseContext);

      const apiResponse = await apiContext.get('cart-rules/search', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
      });
      expect(apiResponse.status()).to.eq(422);
    });
  });

  // Post-condition: Delete the cart rule
  deleteCartRuleTest(cartRuleData.name, `${baseContext}_postTest`);
});
