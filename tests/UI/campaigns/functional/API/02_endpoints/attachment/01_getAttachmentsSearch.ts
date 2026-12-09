import testContext from '@utils/testContext';
import {requestAccessToken} from '@commonTests/BO/advancedParameters/authServer';
import {expect} from 'chai';

import {
  type APIRequestContext,
  boDashboardPage,
  boFilesCreatePage,
  boFilesPage,
  boLoginPage,
  type BrowserContext,
  dataLanguages,
  FakerFile,
  type Page,
  utilsAPI,
  utilsFile,
  utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_API_endpoints_attachment_getAttachmentsSearch';

describe('API : GET /attachments/search', async () => {
  let apiContext: APIRequestContext;
  let browserContext: BrowserContext;
  let page: Page;
  let accessToken: string;
  let jsonResponse: any;
  let jsonAttachment: any;
  let attachmentId: number;

  const clientScope: string = 'attachment_read';
  const createFileData: FakerFile = new FakerFile();
  const createFileContent: string = `test ${createFileData.filename}`;

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);

    apiContext = await utilsPlaywright.createAPIContext(global.API.URL);

    await utilsFile.createFile('.', createFileData.filename, createFileContent);
  });

  after(async () => {
    await utilsFile.deleteFile(createFileData.filename);

    await utilsPlaywright.closeBrowserContext(browserContext);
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

      await boDashboardPage.goToSubMenu(page, boDashboardPage.catalogParentLink, boDashboardPage.filesLink);
      await boFilesPage.closeSfToolBar(page);

      const pageTitle = await boFilesPage.getPageTitle(page);
      expect(pageTitle).to.contains(boFilesPage.pageTitle);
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

    it('should filter list by name and get the file ID', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'getFileId', baseContext);

      await boFilesPage.resetAndGetNumberOfLines(page);
      await boFilesPage.filterTable(page, 'name', createFileData.name);

      const numberOfFiles = await boFilesPage.getNumberOfElementInGrid(page);
      expect(numberOfFiles).to.equal(1);

      const textName = await boFilesPage.getTextColumnFromTable(page, 1, 'name');
      expect(textName).to.equal(createFileData.name);

      attachmentId = parseInt(await boFilesPage.getTextColumnFromTable(page, 1, 'id_attachment'), 10);
      expect(attachmentId).to.be.gt(0);
    });
  });

  describe('API : Fetch the access token', async () => {
    it(`should request the endpoint /access_token with scope ${clientScope}`, async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestOauth2Token', baseContext);

      accessToken = await requestAccessToken(clientScope);
    });
  });

  describe('API : Fetch Data', async () => {
    it('should request the endpoint /attachments/search', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpoint', baseContext);

      const apiResponse = await apiContext.get('attachments/search', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
        params: {
          phrase: createFileData.name,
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

      for (let i: number = 0; i < jsonResponse.length; i++) {
        expect(jsonResponse[i]).to.have.all.keys(
          'attachmentId',
          'names',
          'descriptions',
          'fileName',
          'mimeType',
          'fileSize',
        );
      }
    });

    it('should check the JSON Response contains the created file', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseCreatedFile', baseContext);

      jsonAttachment = jsonResponse.find((attachment: any) => attachment.attachmentId === attachmentId);
      expect(jsonAttachment).to.not.eq(undefined);
    });

    it('should check the JSON Response : `names`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseNames', baseContext);

      expect(jsonAttachment.names).to.be.an('object');
      expect(jsonAttachment.names[dataLanguages.english.locale]).to.equal(createFileData.name);
      expect(jsonAttachment.names[dataLanguages.french.locale]).to.equal(createFileData.frName);
    });

    it('should check the JSON Response : `descriptions`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseDescriptions', baseContext);

      expect(jsonAttachment.descriptions).to.be.an('object');
      expect(jsonAttachment.descriptions[dataLanguages.english.locale]).to.equal(createFileData.description);
      expect(jsonAttachment.descriptions[dataLanguages.french.locale]).to.equal(createFileData.frDescription);
    });

    it('should check the JSON Response : `fileName`, `mimeType` & `fileSize`', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'checkResponseFile', baseContext);

      expect(jsonAttachment.fileName).to.equal(createFileData.filename);
      expect(jsonAttachment.mimeType).to.equal('text/plain');
      expect(jsonAttachment.fileSize).to.equal(Buffer.byteLength(createFileContent));
    });

    it('should request the endpoint /attachments/search with a phrase without result', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointNoResult', baseContext);

      const apiResponse = await apiContext.get('attachments/search', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
        params: {
          phrase: `${createFileData.name}NoResult`,
        },
      });
      expect(apiResponse.status()).to.eq(404);
    });

    it('should request the endpoint /attachments/search with an empty phrase', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'requestEndpointEmptyPhrase', baseContext);

      const apiResponse = await apiContext.get('attachments/search', {
        headers: {
          Authorization: `Bearer ${accessToken}`,
        },
        params: {
          phrase: '',
        },
      });
      expect(apiResponse.status()).to.eq(422);
    });
  });

  describe('BackOffice : Delete the file', async () => {
    it('should delete file', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'deleteFile', baseContext);

      const result = await boFilesPage.deleteFile(page, 1);
      expect(result).to.be.equal(boFilesPage.successfulDeleteMessage);
    });

    it('should reset all filters', async function () {
      await testContext.addContextItem(this, 'testIdentifier', 'resetFilter', baseContext);

      const numberOfFiles = await boFilesPage.resetAndGetNumberOfLines(page);
      expect(numberOfFiles).to.be.gte(0);
    });
  });
});
