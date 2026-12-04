import {randomUUID} from 'crypto';
import fs from 'fs';
import path from 'path';
import {stripVTControlCharacters} from 'util';
import type {
  FullConfig,
  FullResult,
  Reporter,
  Suite,
  TestCase,
  TestResult,
} from '@playwright/test/reporter';

type MochawesomeState = 'passed' | 'failed' | 'pending' | 'skipped';

type MochawesomeTest = {
  title: string
  fullTitle: string
  timedOut: boolean
  duration: number
  state: MochawesomeState
  speed: string
  pass: boolean
  fail: boolean
  pending: boolean
  context: string | null
  code: string
  err: {message?: string, estack?: string}
  uuid: string
  parentUUID: string
  isHook: boolean
  skipped: boolean
}

type MochawesomeSuite = {
  uuid: string
  title: string
  fullFile: string
  file: string
  beforeHooks: []
  afterHooks: []
  tests: MochawesomeTest[]
  suites: MochawesomeSuite[]
  passes: string[]
  failures: string[]
  pending: string[]
  skipped: string[]
  duration: number
  root: boolean
  rootEmpty: boolean
  _timeout: number
}

type ReporterOptions = {
  outputFile?: string
}

/**
 * Writes a mochawesome-compatible JSON report, so that campaigns run by Playwright
 * go through the same merge and nightly board import as the Mocha ones.
 */
export default class MochawesomeReporter implements Reporter {
  private config!: FullConfig;

  private rootSuite!: Suite;

  private startTime: Date = new Date();

  private readonly outputFile: string;

  constructor(options: ReporterOptions = {}) {
    this.outputFile = process.env.PW_MOCHAWESOME_FILE ?? options.outputFile ?? 'mochawesome-report/mochawesome.json';
  }

  printsToStdio(): boolean {
    return false;
  }

  onBegin(config: FullConfig, suite: Suite): void {
    this.config = config;
    this.rootSuite = suite;
    this.startTime = new Date();
  }

  onEnd(result: FullResult): void {
    const root: MochawesomeSuite = this.createSuite('', '', true);

    this.rootSuite.suites.forEach((projectSuite: Suite) => {
      projectSuite.suites.forEach((fileSuite: Suite) => {
        this.fillSuite(root, fileSuite, fileSuite.location?.file ?? '');
      });
    });
    root.rootEmpty = root.tests.length === 0;

    const tests: MochawesomeTest[] = this.getAllTests(root);
    const passes: number = tests.filter((test) => test.state === 'passed').length;
    const pending: number = tests.filter((test) => test.state === 'pending').length;
    const failures: number = tests.filter((test) => test.state === 'failed').length;
    const skipped: number = tests.filter((test) => test.state === 'skipped').length;
    const end: Date = new Date(this.startTime.getTime() + result.duration);

    const report = {
      stats: {
        suites: root.suites.length,
        tests: tests.length,
        passes,
        pending,
        failures,
        start: this.startTime.toISOString(),
        end: end.toISOString(),
        duration: Math.round(result.duration),
        testsRegistered: tests.length,
        passPercent: tests.length ? (passes * 100) / tests.length : 0,
        pendingPercent: tests.length ? (pending * 100) / tests.length : 0,
        other: 0,
        hasOther: false,
        skipped,
        hasSkipped: skipped > 0,
      },
      results: [root],
      meta: {
        mocha: {version: 'playwright'},
        mochawesome: {options: {}, version: 'playwright'},
        marge: {options: {}, version: 'playwright'},
      },
    };

    const configDir: string = this.config.configFile ? path.dirname(this.config.configFile) : process.cwd();
    const outputFile: string = path.resolve(configDir, this.outputFile);
    fs.mkdirSync(path.dirname(outputFile), {recursive: true});
    fs.writeFileSync(outputFile, JSON.stringify(report, null, 2));
  }

  private createSuite(title: string, file: string, root: boolean = false): MochawesomeSuite {
    return {
      uuid: randomUUID(),
      title,
      fullFile: file,
      file: file ? `/${path.relative(this.config.rootDir, file).split(path.sep).join('/')}` : '',
      beforeHooks: [],
      afterHooks: [],
      tests: [],
      suites: [],
      passes: [],
      failures: [],
      pending: [],
      skipped: [],
      duration: 0,
      root,
      rootEmpty: false,
      _timeout: 0,
    };
  }

  /**
   * Anonymous describe blocks (used to group the steps run in serial mode) do not
   * exist with Mocha: their content is merged into the parent suite.
   * Every suite gets the campaign file, as with Mocha, even when declared by a common test.
   */
  private fillSuite(target: MochawesomeSuite, suite: Suite, file: string): void {
    suite.tests.forEach((test: TestCase) => this.addTest(target, test));

    suite.suites.forEach((child: Suite) => {
      if (child.title === '') {
        this.fillSuite(target, child, file);
        return;
      }

      const childSuite: MochawesomeSuite = this.createSuite(child.title, file);
      this.fillSuite(childSuite, child, file);
      childSuite.duration = childSuite.tests.reduce((duration: number, test: MochawesomeTest) => duration + test.duration, 0);
      target.suites.push(childSuite);
    });
  }

  private addTest(suite: MochawesomeSuite, test: TestCase): void {
    const result: TestResult | undefined = test.results[test.results.length - 1];
    const state: MochawesomeState = this.getState(test, result);
    const identifier = result?.attachments.find((attachment) => attachment.name === 'testIdentifier');
    const error = result?.errors[0] ?? result?.error;
    const uuid: string = randomUUID();

    suite.tests.push({
      title: test.title,
      fullTitle: test.titlePath().slice(3).filter((title) => title !== '').join(' '),
      timedOut: result?.status === 'timedOut',
      duration: result?.duration ?? 0,
      state,
      speed: 'fast',
      pass: state === 'passed',
      fail: state === 'failed',
      pending: state === 'pending',
      context: identifier?.body ? JSON.stringify({title: identifier.name, value: identifier.body.toString()}, null, 2) : null,
      code: '',
      err: state === 'failed' && error ? {
        message: stripVTControlCharacters(error.message ?? ''),
        estack: stripVTControlCharacters(error.stack ?? error.message ?? ''),
      } : {},
      uuid,
      parentUUID: suite.uuid,
      isHook: false,
      skipped: state === 'skipped',
    });

    if (state === 'passed') {
      suite.passes.push(uuid);
    } else if (state === 'failed') {
      suite.failures.push(uuid);
    } else if (state === 'pending') {
      suite.pending.push(uuid);
    } else {
      suite.skipped.push(uuid);
    }
  }

  /**
   * `pending` is an explicit skip (`test.skip()`), as `this.skip()` with Mocha.
   * `skipped` is a step not run because a previous step of its serial group failed.
   */
  private getState(test: TestCase, result: TestResult | undefined): MochawesomeState {
    if (!result) {
      return test.expectedStatus === 'skipped' ? 'pending' : 'skipped';
    }

    switch (result.status) {
      case 'passed':
        return test.expectedStatus === 'failed' ? 'failed' : 'passed';
      case 'skipped':
        return test.expectedStatus === 'skipped' ? 'pending' : 'skipped';
      default:
        return 'failed';
    }
  }

  private getAllTests(suite: MochawesomeSuite): MochawesomeTest[] {
    return suite.tests.concat(...suite.suites.map((child) => this.getAllTests(child)));
  }
}
