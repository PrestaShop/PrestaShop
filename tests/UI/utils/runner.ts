import {test, type Browser, type TestInfo} from '@playwright/test';
import type {Context} from 'mocha';

/**
 * Temporary layer letting the common tests run with Mocha and with Playwright, while the
 * campaigns are migrated. To be removed with Mocha.
 */

export type StepContext = Context | TestInfo;

type HookContext = {
  browser: Browser
};

// Mocha declares its interface as globals, Playwright does not
const isPlaywright = (): boolean => typeof global.describe !== 'function';

/**
 * Declare a group of steps, run in serial mode with Playwright
 */
function describe(title: string, callback: () => void): void {
  if (isPlaywright()) {
    test.describe(title, () => {
      test.describe.configure({mode: 'serial'});
      callback();
    });
    return;
  }
  global.describe(title, callback);
}

function it(title: string, callback: (stepContext: StepContext) => Promise<void>): void {
  if (isPlaywright()) {
    test(title, async () => callback(test.info()));
    return;
  }
  global.it(title, async function () {
    await callback(this);
  });
}

function before(callback: (hookContext: HookContext) => Promise<void>): void {
  if (isPlaywright()) {
    test.beforeAll(async ({browser}) => callback({browser}));
    return;
  }
  global.before(async function () {
    await callback({browser: this.browser});
  });
}

function after(callback: (hookContext: HookContext) => Promise<void>): void {
  if (isPlaywright()) {
    test.afterAll(async ({browser}) => callback({browser}));
    return;
  }
  global.after(async function () {
    await callback({browser: this.browser});
  });
}

export {
  after,
  before,
  describe,
  it,
};
