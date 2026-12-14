// Import utils
import testContext from '@utils/testContext';

// Import commonTests
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';

import {expect} from 'chai';
import {
  type APIRequestContext,
  boAttributesPage,
  boAttributesViewPage,
  boDashboardPage,
  boLoginPage,
  type BrowserContext,
  dataLanguages,
  type Page,
  utilsAPI,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_attribute_getAttributesGroupsWithAttributes';

describe('API : GET /attributes/groups-with-attributes', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let jsonResponse: any;
  let numberOfAttributeGroups: number = 0;
  const clientScope: string = 'attribute_group_read';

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

  describe('API : Fetch Data', async () => {
    it('should request the endpoint /attributes/groups-with-attributes', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpoint', baseContext);

      const apiResponse = await apiContext.get('attributes/groups-with-attributes', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
      });
      expect(apiResponse.status()).to.eq(200);
      expect(utilsAPI.hasResponseHeader(apiResponse, 'Content-Type')).to.eq(true);
      expect(utilsAPI.getResponseHeader(apiResponse, 'Content-Type')).to.contains('application/json');

      jsonResponse = await apiResponse.json();
    });

    it('should check the JSON Response keys', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseKeys', baseContext);

      expect(jsonResponse).to.be.an('array');
      expect(jsonResponse.length).to.be.gt(0);

      jsonResponse.forEach((attributeGroup: any) => {
        expect(attributeGroup).to.have.all.keys(
          'attributeGroupId',
          'names',
          'publicNames',
          'type',
          'colorGroup',
          'position',
          'attributes',
        );
        expect(attributeGroup.attributeGroupId).to.be.a('number');
        expect(attributeGroup.names).to.be.an('object');
        expect(attributeGroup.publicNames).to.be.an('object');
        expect(attributeGroup.type).to.be.a('string');
        expect(attributeGroup.colorGroup).to.be.a('boolean');
        expect(attributeGroup.colorGroup).to.equal(attributeGroup.type === 'color');
        expect(attributeGroup.position).to.be.a('number');
        expect(attributeGroup.attributes).to.be.an('array');

        attributeGroup.attributes.forEach((attribute: any) => {
          expect(attribute).to.have.all.keys(
            'attributeId',
            'position',
            'color',
            'names',
            'textureFilePath',
          );
          expect(attribute.attributeId).to.be.a('number');
          expect(attribute.position).to.be.a('number');
          expect(attribute.color).to.be.a('string');
          expect(attribute.names).to.be.an('object');
        });
      });
    });

    it('should check that localized values are indexed by locale', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseLocales', baseContext);

      const locales: string[] = [dataLanguages.english.locale, dataLanguages.french.locale];

      jsonResponse.forEach((attributeGroup: any) => {
        expect(attributeGroup.names).to.include.all.keys(locales);
        expect(attributeGroup.publicNames).to.include.all.keys(locales);

        attributeGroup.attributes.forEach((attribute: any) => {
          expect(attribute.names).to.include.all.keys(locales);
        });
      });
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

    it('should reset all filters and get number of attribute groups in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilterFirst', baseContext);

      numberOfAttributeGroups = await boAttributesPage.resetAndGetNumberOfLines(page);
      expect(numberOfAttributeGroups).to.be.equal(jsonResponse.length);
    });

    it('should filter list by id and check each attribute group', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkJSONItems', baseContext);

      for (let idxGroup: number = 0; idxGroup < jsonResponse.length; idxGroup++) {
        const attributeGroup = jsonResponse[idxGroup];

        await boAttributesPage.resetFilter(page);
        await boAttributesPage.filterTable(page, 'id_attribute_group', attributeGroup.attributeGroupId.toString());

        const numAttributeGroups = await boAttributesPage.getNumberOfElementInGrid(page);
        expect(numAttributeGroups).to.be.equal(1);

        const attributeGroupId = parseInt(await boAttributesPage.getTextColumn(page, 1, 'id_attribute_group'), 10);
        expect(attributeGroupId).to.equal(attributeGroup.attributeGroupId);

        const name = await boAttributesPage.getTextColumn(page, 1, 'name');
        expect(name).to.equal(attributeGroup.names[dataLanguages.english.locale]);

        const values = parseInt(await boAttributesPage.getTextColumn(page, 1, 'values'), 10);
        expect(values).to.equal(attributeGroup.attributes.length);

        // @todo : https://github.com/PrestaShop/PrestaShop/issues/39753
        // const position = parseInt(await boAttributesPage.getTextColumn(page, 1, 'position'), 10);
        // expect(position).to.equal(attributeGroup.position);
      }
    });

    it('should reset all filters', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilter', baseContext);

      const numAttributeGroups = await boAttributesPage.resetAndGetNumberOfLines(page);
      expect(numAttributeGroups).to.be.equal(numberOfAttributeGroups);
    });

    it('should view each attribute group and check its values', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkJSONItemsAttributes', baseContext);

      // Rows are located in the unfiltered list: going back from the view page to a filtered list
      // would need a reset that resetFilter does not wait for
      const attributeGroupIds: string[] = await boAttributesPage.getAllRowsColumnContent(page, 'id_attribute_group');

      for (let idxGroup: number = 0; idxGroup < jsonResponse.length; idxGroup++) {
        const attributeGroup = jsonResponse[idxGroup];
        const row: number = attributeGroupIds.indexOf(attributeGroup.attributeGroupId.toString()) + 1;
        expect(row).to.be.gt(0);

        await boAttributesPage.viewAttribute(page, row);

        const pageTitle = await boAttributesViewPage.getPageTitle(page);
        expect(pageTitle).to.contains(boAttributesViewPage.pageTitle(attributeGroup.names[dataLanguages.english.locale]));

        const numValues = await boAttributesViewPage.resetAndGetNumberOfLines(page);
        expect(numValues).to.equal(attributeGroup.attributes.length);

        // The BO grid is sorted by position by default
        const attributes: any[] = [...attributeGroup.attributes].sort((a: any, b: any) => a.position - b.position);

        for (let idxValue: number = 0; idxValue < attributes.length; idxValue++) {
          const attribute = attributes[idxValue];
          const valueRow: number = idxValue + 1;

          const attributeId = parseInt(await boAttributesViewPage.getTextColumn(page, valueRow, 'id_attribute'), 10);
          expect(attributeId).to.equal(attribute.attributeId);

          const valueName = await boAttributesViewPage.getTextColumn(page, valueRow, 'name');
          expect(valueName).to.equal(attribute.names[dataLanguages.english.locale]);

          // The BO displays positions starting from 1
          const valuePosition = parseInt(await boAttributesViewPage.getTextColumn(page, valueRow, 'position'), 10);
          expect(valuePosition).to.equal(attribute.position + 1);

          if (attributeGroup.colorGroup && attribute.textureFilePath === null) {
            const valueColor = await boAttributesViewPage.getTextColumn(page, valueRow, 'color');
            expect(valueColor).to.contains(attribute.color);
          }
        }

        await boAttributesViewPage.backToAttributesList(page);

        const numAttributeGroups = await boAttributesPage.getNumberOfElementInGrid(page);
        expect(numAttributeGroups).to.be.equal(numberOfAttributeGroups);
      }
    });
  });
});
