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
  dataLanguages,
  FakerFile,
  type Page,
  utilsAPI,
  utilsFile,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_attachment_getAttachmentIdInformation';

describe('API : GET /attachments/{attachmentId}/information', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let jsonResponse: any;
  let numberOfFiles: number;
  let attachmentId: number;

  const clientScope: string = 'attachment_read';
  // Distinct French values, so that the test catches a mix-up between languages
  const createFileData: FakerFile = new FakerFile({
    frName: 'Fichier API information',
    frDescription: 'Description du fichier en français',
  });
  const fileContent: string = `test ${createFileData.filename}`;

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    apiContext = await utilsPlaywright.createAPIContext(global.API.URL);

    await utilsFile.createFile('.', createFileData.filename, fileContent);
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

    it('should get the file ID', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getFileId', baseContext);

      attachmentId = parseInt(await boFilesPage.getTextColumnFromTable(page, 1, 'id_attachment'), 10);
      expect(attachmentId).to.be.gt(0);
    });
  });

  describe('API : Check Data', async () => {
    it('should request the endpoint /attachments/{attachmentId}/information', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpoint', baseContext);

      const apiResponse = await apiContext.get(`attachments/${attachmentId}/information`, {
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
        'descriptions',
        'fileName',
        'fileSize',
        'mimeType',
        'names',
      );
    });

    it('should check the JSON Response : `attachmentId`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseAttachmentId', baseContext);

      expect(jsonResponse.attachmentId).to.be.a('number');
      expect(jsonResponse.attachmentId).to.be.equal(attachmentId);
    });

    it('should check the JSON Response : `descriptions`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseDescriptions', baseContext);

      expect(jsonResponse.descriptions).to.be.an('object');
      expect(jsonResponse.descriptions).to.have.all.keys(dataLanguages.english.locale, dataLanguages.french.locale);
      expect(jsonResponse.descriptions[dataLanguages.english.locale]).to.be.equal(createFileData.description);
      expect(jsonResponse.descriptions[dataLanguages.french.locale]).to.be.equal(createFileData.frDescription);
    });

    it('should check the JSON Response : `fileName`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseFileName', baseContext);

      expect(jsonResponse.fileName).to.be.a('string');
      expect(jsonResponse.fileName).to.be.equal(createFileData.filename);
    });

    it('should check the JSON Response : `fileSize`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseFileSize', baseContext);

      expect(jsonResponse.fileSize).to.be.a('number');
      expect(jsonResponse.fileSize).to.be.equal(Buffer.byteLength(fileContent));
    });

    it('should check the JSON Response : `mimeType`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseMimeType', baseContext);

      expect(jsonResponse.mimeType).to.be.a('string');
      expect(jsonResponse.mimeType).to.be.equal('text/plain');
    });

    it('should check the JSON Response : `names`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseNames', baseContext);

      expect(jsonResponse.names).to.be.an('object');
      expect(jsonResponse.names).to.have.all.keys(dataLanguages.english.locale, dataLanguages.french.locale);
      expect(jsonResponse.names[dataLanguages.english.locale]).to.be.equal(createFileData.name);
      expect(jsonResponse.names[dataLanguages.french.locale]).to.be.equal(createFileData.frName);
    });

    it('should return a 404 for a non-existent attachment', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointNotFound', baseContext);

      const apiResponse = await apiContext.get(`attachments/${attachmentId + 1000}/information`, {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
      });
      expect(apiResponse.status()).to.eq(404);
    });
  });

  // `fileName` and `mimeType` are not displayed in the BO: they are only checked against the uploaded file
  describe('BackOffice : Check the JSON Response against the BO', async () => {
    it('should check the grid row', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkGridRow', baseContext);

      const gridAttachmentId = await boFilesPage.getTextColumnFromTable(page, 1, 'id_attachment');
      expect(parseInt(gridAttachmentId, 10)).to.be.equal(jsonResponse.attachmentId);

      // The grid displays the name in the employee language
      const gridName = await boFilesPage.getTextColumnFromTable(page, 1, 'name');
      expect(gridName).to.be.equal(jsonResponse.names[dataLanguages.english.locale]);

      // Below 1 kB, the grid displays the size in bytes
      const gridFileSize = await boFilesPage.getTextColumnFromTable(page, 1, 'file_size');
      expect(gridFileSize).to.be.equal(`${jsonResponse.fileSize}B`);
    });

    it('should go to edit file page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goToEditFilePage', baseContext);

      await boFilesPage.goToEditFilePage(page, 1);

      const pageTitle = await boFilesCreatePage.getPageTitle(page);
      expect(pageTitle).to.contains(boFilesCreatePage.pageTitleEdit);
    });

    [
      dataLanguages.english,
      dataLanguages.french,
    ].forEach((language) => {
      it(`should check the name and the description in ${language.name}`, async function () {
        await testContext.addContextItem(this, 'testIdentifier', `checkEditForm${language.isoCode}`, baseContext);

        const name = await boFilesCreatePage.getValue(page, 'names', language.id);
        expect(name).to.be.equal(jsonResponse.names[language.locale]);

        const description = await boFilesCreatePage.getValue(page, 'descriptions', language.id);
        expect(description).to.be.equal(jsonResponse.descriptions[language.locale]);
      });
    });

    it('should go back to \'Catalog > Files\' page', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'goBackToFilesPage', baseContext);

      await boDashboardPage.goToSubMenu(
        page,
        boDashboardPage.catalogParentLink,
        boDashboardPage.filesLink,
      );

      const pageTitle = await boFilesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boFilesPage.pageTitle);
    });

    it('should filter list by name before deletion', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'filterByNameBeforeDelete', baseContext);

      await boFilesPage.filterTable(page, 'name', createFileData.name);

      const numberOfFilesAfterFilter = await boFilesPage.getNumberOfElementInGrid(page);
      expect(numberOfFilesAfterFilter).to.be.equal(1);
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
