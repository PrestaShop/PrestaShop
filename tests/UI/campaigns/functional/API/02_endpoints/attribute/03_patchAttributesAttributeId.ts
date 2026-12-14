// Import utils
import testContext from '@utils/testContext';

// Import commonTests
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';

import {expect} from 'chai';
import {
  type APIRequestContext,
  boAttributesPage,
  boAttributesValueCreatePage,
  boAttributesViewPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  dataAttributes,
  dataLanguages,
  FakerAttributeValue,
  type Page,
  utilsAPI,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_attribute_patchAttributesAttributeId';

describe('API : PATCH /attributes/attributes/{attributeId}', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let numberOfValues: number;
  let attributeId: number;

  const clientScope: string = 'attribute_write';
  const createValueData: FakerAttributeValue = new FakerAttributeValue({
    attributeID: dataAttributes.color.id,
    attributeName: dataAttributes.color.name,
    value: 'Value before PATCH',
    color: '#123456',
  });
  const patchValueData: FakerAttributeValue = new FakerAttributeValue({
    attributeID: dataAttributes.color.id,
    attributeName: dataAttributes.color.name,
    value: 'Value after PATCH',
    color: '#abcdef',
  });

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

  describe('BackOffice : Create an attribute value', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Catalog > Attributes & Features\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToAttributesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.attributesAndFeaturesLink,
      );
      await boAttributesPage.closeSfToolBar(page);

      const pageTitle = await boAttributesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boAttributesPage.pageTitle);
    });

    it('should filter the attribute group', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'filterAttributeGroup', baseContext);

      await boAttributesPage.resetFilter(page);
      await boAttributesPage.filterTable(page, 'name', dataAttributes.color.name);

      const textColumn = await boAttributesPage.getTextColumn(page, 1, 'name');
      expect(textColumn).to.contains(dataAttributes.color.name);
    });

    it('should view attribute group', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'viewAttributeGroup', baseContext);

      await boAttributesPage.viewAttribute(page, 1);

      const pageTitle = await boAttributesViewPage.getPageTitle(page);
      expect(pageTitle).to.equal(boAttributesViewPage.pageTitle(dataAttributes.color.name));
    });

    it('should reset all filters and get number of values', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilterFirst', baseContext);

      numberOfValues = await boAttributesViewPage.resetAndGetNumberOfLines(page);
      expect(numberOfValues).to.be.above(0);
    });

    it('should go to add new value page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToAddNewValuePage', baseContext);

      await boAttributesViewPage.goToAddNewValuePage(page);

      const pageTitle = await boAttributesValueCreatePage.getPageTitle(page);
      expect(pageTitle).to.equal(boAttributesValueCreatePage.createPageTitle);
    });

    it('should create a new value', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'createNewValue', baseContext);

      const textResult = await boAttributesValueCreatePage.addEditValue(page, createValueData);
      expect(textResult).to.contains(boAttributesViewPage.successfulCreationMessage);

      const numberOfValuesAfterCreation = await boAttributesViewPage.resetAndGetNumberOfLines(page);
      expect(numberOfValuesAfterCreation).to.equal(numberOfValues + 1);
    });

    it('should get the id of the created value', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getCreatedValueId', baseContext);

      const valueName = await boAttributesViewPage.getTextColumn(page, numberOfValues + 1, 'name');
      expect(valueName).to.equal(createValueData.value);

      attributeId = parseInt(await boAttributesViewPage.getTextColumn(page, numberOfValues + 1, 'id_attribute'), 10);
      expect(attributeId).to.be.gt(0);
    });

    it('should go to edit value page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToEditValuePage', baseContext);

      await boAttributesViewPage.goToEditValuePage(page, numberOfValues + 1);

      const pageTitle = await boAttributesValueCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boAttributesValueCreatePage.editPageTitle(createValueData.value));
    });
  });

  [
    {
      propertyName: 'names',
      propertyValue: {
        [dataLanguages.english.locale]: patchValueData.value,
        [dataLanguages.french.locale]: patchValueData.value,
      },
    },
    {
      propertyName: 'color',
      propertyValue: patchValueData.color,
    },
  ].forEach((data: { propertyName: string, propertyValue: string|Record<string, string> }) => {
    describe(`Update the property \`${data.propertyName}\` with API and check in BO`, async () => {
      it('should request the endpoint /attributes/attributes/{attributeId}', async function () {
        await testContext.addContextItem(this, 'testIdentifier', `requestEndpoint${data.propertyName}`, baseContext);

        const apiResponse = await apiContext.patch(`attributes/attributes/${attributeId}`, {
          headers: {
            Authorization: `Bearer ${accessToken}`,
          },
          data: {
            [data.propertyName]: data.propertyValue,
          },
        });
        expect(apiResponse.status()).to.eq(200);
        expect(utilsAPI.hasResponseHeader(apiResponse, 'Content-Type')).to.eq(true);
        expect(utilsAPI.getResponseHeader(apiResponse, 'Content-Type')).to.contains('application/json');

        const jsonResponse = await apiResponse.json();
        expect(jsonResponse).to.have.all.keys(
          'attributeGroupId',
          'attributeId',
          'color',
          'names',
          'shopIds',
        );
        expect(jsonResponse.attributeId).to.equal(attributeId);
        expect(jsonResponse.attributeGroupId).to.equal(dataAttributes.color.id);
        expect(jsonResponse[data.propertyName]).to.deep.equal(data.propertyValue);
      });

      it(`should check that the property "${data.propertyName}" is updated in BO`, async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkProperty${data.propertyName}`, baseContext);

        await boAttributesValueCreatePage.reloadPage(page);

        if (data.propertyName === 'names') {
          const valueEN = await boAttributesValueCreatePage.getInputValue(page, 'name', dataLanguages.english.id);
          const valueFR = await boAttributesValueCreatePage.getInputValue(page, 'name', dataLanguages.french.id);
          expect({
            [dataLanguages.english.locale]: valueEN,
            [dataLanguages.french.locale]: valueFR,
          }).to.deep.equal(data.propertyValue);
        } else {
          const valueProperty = await boAttributesValueCreatePage.getInputValue(page, data.propertyName);
          expect(valueProperty).to.equal(data.propertyValue);
        }
      });
    });
  });

  describe('BackOffice : Delete the attribute value', async () => {
    it('should go to \'Catalog > Attributes & Features\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'returnToAttributesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.attributesAndFeaturesLink,
      );
      await boAttributesPage.closeSfToolBar(page);

      const pageTitle = await boAttributesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boAttributesPage.pageTitle);
    });

    it('should filter the attribute group', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'filterAttributeGroupForDelete', baseContext);

      await boAttributesPage.resetFilter(page);
      await boAttributesPage.filterTable(page, 'name', dataAttributes.color.name);

      const textColumn = await boAttributesPage.getTextColumn(page, 1, 'name');
      expect(textColumn).to.contains(dataAttributes.color.name);
    });

    it('should view attribute group', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'viewAttributeGroupForDelete', baseContext);

      await boAttributesPage.viewAttribute(page, 1);

      const pageTitle = await boAttributesViewPage.getPageTitle(page);
      expect(pageTitle).to.equal(boAttributesViewPage.pageTitle(dataAttributes.color.name));
    });

    it('should check the value to delete', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkValueToDelete', baseContext);

      const numberOfValuesBeforeDelete = await boAttributesViewPage.resetAndGetNumberOfLines(page);
      expect(numberOfValuesBeforeDelete).to.equal(numberOfValues + 1);

      const valueId = parseInt(await boAttributesViewPage.getTextColumn(page, numberOfValues + 1, 'id_attribute'), 10);
      expect(valueId).to.equal(attributeId);
    });

    it('should delete the value', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'deleteValue', baseContext);

      const textResult = await boAttributesViewPage.deleteValue(page, numberOfValues + 1);
      expect(textResult).to.contains(boAttributesViewPage.successfulDeleteMessage);

      const numberOfValuesAfterDelete = await boAttributesViewPage.resetAndGetNumberOfLines(page);
      expect(numberOfValuesAfterDelete).to.equal(numberOfValues);
    });
  });
});
