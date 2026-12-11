// Import utils
import testContext from '@utils/testContext';

// Import commonTests
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';

import {expect} from 'chai';
import {
  type APIRequestContext,
  boDashboardPage,
  boFilesPage,
  boFilesCreatePage,
  boLoginPage,
  type BrowserContext,
  FakerFile,
  type Page,
  utilsAPI,
  utilsFile,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_attachment_getAttachmentIdFiles';

describe('API : GET /attachments/{attachmentId}/files', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let jsonResponse: any;
  let numberOfFiles: number;
  let attachmentId: number;
  let attachmentStoredFile: string;

  const clientScope: string = 'attachment_read';
  const createFileData: FakerFile = new FakerFile();

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    apiContext = await utilsPlaywright.createAPIContext(global.API.URL);

    await utilsFile.createFile('.', createFileData.filename, `test ${createFileData.filename}`);
  });

  after(async () => {
    await utilsFile.deleteFile(createFileData.filename);
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  describe('API : Fetch the access token', async () => {
    it(`should request the endpoint /access_token with scope ${clientScope}`, async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestOauth2Token', baseContext);
      accessToken = await requestAccessToken(clientScope);
    });
  });

  describe('BackOffice : Create a file', async () => {
    it('should login in BO', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);

      await boLoginPage.goTo(page, global.BO.URL);
      await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);

      const pageTitle = await boDashboardPage.getPageTitle(page);
      expect(pageTitle).to.contains(boDashboardPage.pageTitle);
    });

    it('should go to \'Catalog > Files\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToFilesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.filesLink,
      );
      await boFilesPage.closeSfToolBar(page);

      const pageTitle = await boFilesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boFilesPage.pageTitle);
    });

    it('should reset all filters and get number of files', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilterFirst', baseContext);

      numberOfFiles = await boFilesPage.resetAndGetNumberOfLines(page);
      expect(numberOfFiles).to.be.gte(0);
    });

    it('should go to new file page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToNewFilePage', baseContext);

      await boFilesPage.goToAddNewFilePage(page);

      const pageTitle = await boFilesCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boFilesCreatePage.pageTitle);
    });

    it('should create file', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'createFile', baseContext);

      const result = await boFilesCreatePage.createEditFile(page, createFileData);
      expect(result).to.equal(boFilesPage.successfulCreationMessage);
    });

    it('should filter list by name', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'filterByName', baseContext);

      await boFilesPage.filterTable(page, 'name', createFileData.name);

      const numberOfFilesAfterFilter = await boFilesPage.getNumberOfElementInGrid(page);
      expect(numberOfFilesAfterFilter).to.be.equal(1);
    });

    it('should get the file informations', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getFileInformations', baseContext);

      attachmentId = parseInt(await boFilesPage.getTextColumnFromTable(page, 1, 'id_attachment'), 10);
      expect(attachmentId).to.be.gt(0);

      // The grid displays the name of the file stored in the download directory, a SHA-1
      attachmentStoredFile = await boFilesPage.getTextColumnFromTable(page, 1, 'file');
      expect(attachmentStoredFile).to.match(/^[a-f0-9]{40}$/);
    });
  });

  describe('API : Check Data', async () => {
    it('should request the endpoint /attachments/{attachmentId}/files', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpoint', baseContext);

      const apiResponse = await apiContext.get(`attachments/${attachmentId}/files`, {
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

      expect(jsonResponse).to.have.all.keys(
        'attachmentId',
        'path',
        'name',
      );
    });

    it('should check the JSON Response : `attachmentId`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseAttachmentId', baseContext);

      expect(jsonResponse.attachmentId).to.be.a('number');
      expect(jsonResponse.attachmentId).to.be.equal(attachmentId);
    });

    it('should check the JSON Response : `path`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponsePath', baseContext);

      expect(jsonResponse.path).to.be.a('string');
      expect(jsonResponse.path).to.match(new RegExp(`/download/${attachmentStoredFile}$`));
    });

    it('should check the JSON Response : `name`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseName', baseContext);

      expect(jsonResponse.name).to.be.a('string');
      expect(jsonResponse.name).to.be.equal(createFileData.filename);
    });

    it('should return a 404 for a non-existent attachment', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointNotFound', baseContext);

      const apiResponse = await apiContext.get(`attachments/${attachmentId + 1000}/files`, {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
      });
      expect(apiResponse.status()).to.eq(404);
    });
  });

  describe('BackOffice : Delete the file', async () => {
    it('should delete file', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'deleteFile', baseContext);

      const result = await boFilesPage.deleteFile(page, 1);
      expect(result).to.be.equal(boFilesPage.successfulDeleteMessage);
    });

    it('should reset all filters', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilterAfterDelete', baseContext);

      const numberOfFilesAfterReset = await boFilesPage.resetAndGetNumberOfLines(page);
      expect(numberOfFilesAfterReset).to.be.equal(numberOfFiles);
    });
  });
});
