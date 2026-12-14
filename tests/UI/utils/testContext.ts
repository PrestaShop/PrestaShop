import type {TestInfo} from '@playwright/test';
import type {Context} from 'mocha';
import addContext from 'mochawesome/addContext';

const isTestInfo = (testObj: Context | TestInfo): testObj is TestInfo => typeof (testObj as TestInfo).attach === 'function';

/**
 * @module TestContextHelper
 * @description Helper for the test context, with Mocha (mochawesome) and Playwright
 */
export default {
  /**
   *
   * @param testObj {Context|TestInfo} Mocha step context or Playwright test info
   * @param title {string} Key of the context to add
   * @param value {string} Specific context value for the step
   * @param baseContext {?string} File contest based on file location
   * @return {Promise<void>}
   */
  async addContextItem(
    testObj: Context | TestInfo,
    title: string,
    value: string,
    baseContext: string | undefined = undefined,
  ): Promise<void> {
    const contextValue: string = baseContext === undefined ? value : `${baseContext}_${value}`;

    if (isTestInfo(testObj)) {
      await testObj.attach(title, {body: contextValue, contentType: 'text/plain'});
    } else {
      addContext(testObj, {title, value: contextValue});
    }

    // Throw an error in step to not execute the rest of it
    if (global.GENERATE_FAILED_STEPS) {
      // An expected failure does not stop the next steps of a serial group
      if (isTestInfo(testObj)) {
        testObj.fail();
      }
      throw Error('This error is thrown to just generate a report with failed steps');
    }
  },
};
