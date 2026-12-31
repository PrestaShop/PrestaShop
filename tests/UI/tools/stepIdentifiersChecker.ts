import fs from 'fs';
import path from 'path';

type JsonReportTest = {
  context?: string,
  file: string,
  pending: boolean,
  skipped?: boolean,
  fullTitle: string,
}
type JsonReportSuite = {
  file: string,
  tests: Array<JsonReportTest>,
  suites: Array<JsonReportSuite>,
}
type JsonReportResult = {
  suites?: Array<JsonReportSuite>,
}
type JsonReport = {
  results: Array<JsonReportResult>,
}

// Get mochawesome reports: a file, or a folder with the Mocha and Playwright reports
const reportPath: string = process.env.REPORT_PATH || './mochawesome-report';
const reportFiles: string[] = fs.statSync(reportPath).isDirectory()
  ? fs.readdirSync(reportPath)
    .filter((file: string) => file.endsWith('.json'))
    .map((file: string) => path.join(reportPath, file))
  : [reportPath];
const jsonFiles: string[] = reportFiles.map((file: string) => fs.readFileSync(file).toString());

/**
 * Get all tests from json files
 * @param jsonFiles
 * @returns {[]}
 */
const getAllTests = (jsonFiles: string[]): JsonReportTest[] => {
  let allTests: JsonReportTest[] = [];

  jsonFiles.forEach((jsonFile: string): void => {
    const jsonReport: JsonReport = JSON.parse(jsonFile);

    jsonReport.results.forEach((result: JsonReportResult): void => {
      (result.suites ?? []).forEach((suite: JsonReportSuite): void => {
        allTests = allTests.concat(getTestsFromSuite(suite));
      });
    });
  });

  return allTests;
};

/**
 * Get tests from suite and nested suites
 * @param suite
 * @returns {JsonReportTest[]}
 */
const getTestsFromSuite = (suite: JsonReportSuite): JsonReportTest[] => {
  const {file} = suite;
  let tests = suite.tests || [];
  tests.forEach((test: JsonReportTest) => {
    const testReturned = test;
    testReturned.file = file;

    return testReturned;
  });

  const nestedSuites: JsonReportSuite[] = suite.suites;

  // eslint-disable-next-line no-restricted-syntax
  for (const nestedSuite of nestedSuites) {
    tests = tests.concat(getTestsFromSuite(nestedSuite));
  }

  return tests;
};

/**
 * Check for undefined context
 * @param jsonFiles
 */
const checkUndefined = (jsonFiles: string[]): boolean => {
  const allTests = getAllTests(jsonFiles);
  const undefinedContextsSteps: string[] = [];
  allTests.forEach((value: JsonReportTest): void => {
    // Skipped: not run because a previous step of its serial group failed (Playwright)
    if ((value.context === undefined || !value.context) && !value.pending && !value.skipped) {
      undefinedContextsSteps.push(value.fullTitle.trim());
    }
  });

  if (undefinedContextsSteps.length !== 0) {
    console.error(
      `Some steps (${undefinedContextsSteps.length}) are missing contexts on these scenarios: \n - ${
        undefinedContextsSteps.join('\n - ')}`,
    );
    return false;
  }
  return true;
};

/**
 * Check for doubles in mochawesome reports
 * @param {string[]} jsonFiles
 * @returns {boolean}
 */
const checkDoubles = (jsonFiles: string[]): boolean => {
  const allTests: JsonReportTest[] = getAllTests(jsonFiles);

  const reportContexts: string[] = Object.values(allTests)
    .reduce((result: string[], test: JsonReportTest) => {
      if (test.context) {
        result.push(JSON.parse(test.context ?? '').value);
      }
      return result;
    }, []);

  const contextExisting: string[] = [];
  const contextDoubles: string[] = [];
  reportContexts.forEach((value: string): void => {
    // eslint-disable-next-line no-restricted-syntax
    for (const exception of ['loginBO', 'logoutBO', 'loginFO', 'logoutFO']) {
      if (value.endsWith(exception)) {
        return;
      }
    }
    if (contextExisting.indexOf(value) !== -1) {
      contextDoubles.push(value);
      return;
    }
    contextExisting.push(value);
  });

  if (contextDoubles.length !== 0) {
    console.error(`Some test identifiers (${contextDoubles.length}) must be fixed (in double):\n - ${
      contextDoubles.join('\n - ')}`);
    return false;
  }
  return true;
};

const checkBaseContext = (jsonFiles: string[]): boolean => {
  type ReportContext = {
    file: string
    baseContext: string
  };
  const reportBaseContext: string[] = [];
  const reportContexts: ReportContext[] = getAllTests(jsonFiles)
    .reduce((result: ReportContext[], test: JsonReportTest) => {
      if (typeof test.context === 'string') {
        const value: string[] = JSON.parse(test.context).value.split('_');
        // Extract the base context from the context
        const baseContext: string = value.slice(0, value.length - 1).join('_');
        const {file} = test;

        if (baseContext && !reportBaseContext.includes(file)) {
          reportBaseContext.push(file);
          result.push({file, baseContext});
        }
      }
      return result;
    }, []);

  const baseContextErrors: string[] = [];
  reportContexts.forEach((context: ReportContext): void => {
    const contextFile = context.file.split('/');
    // Try to rebuild the baseContext from the filename
    const baseContextFile = contextFile
      .slice(2, contextFile.length)
      .map((part: string) => part
        .replace(/[0-9]{2}_/, '')
        .replace('.js', '')
        .replace('.ts', ''))
      .join('_');

    if (!context.baseContext.startsWith(baseContextFile)) {
      baseContextErrors.push(
        `File : ${context.file} - BaseContext : \`${context.baseContext}\` should start with \`${baseContextFile}\``,
      );
    }
  });

  if (baseContextErrors.length > 0) {
    console.error(
      `Some base contexts (${baseContextErrors.length}) must be fixed :\n - ${baseContextErrors.join('\n - ')}`,
    );
    return false;
  }
  return true;
};

/**
 * List the steps with the same title in the same suite of a file: Playwright refuses to load such a file, so they
 * must be renamed before migrating it. Only a warning while the file still runs on Mocha.
 * @param jsonFiles
 */
const warnDuplicateTitles = (jsonFiles: string[]): void => {
  const titles: Record<string, number> = {};

  getAllTests(jsonFiles).forEach((test: JsonReportTest) => {
    const key: string = `${test.file} > ${test.fullTitle}`;
    titles[key] = (titles[key] ?? 0) + 1;
  });

  const duplicates: string[] = Object.keys(titles).filter((key: string) => titles[key] > 1);

  if (duplicates.length > 0) {
    console.warn(
      `Some step titles (${duplicates.length}) are used more than once in the same suite, `
      + `to rename before migrating their file to Playwright:\n - ${duplicates.join('\n - ')}`,
    );
  }
};

// Run file
warnDuplicateTitles(jsonFiles);

if (!checkUndefined(jsonFiles)) {
  process.exit(1);
}

if (!checkDoubles(jsonFiles)) {
  process.exit(1);
}

if (!checkBaseContext(jsonFiles)) {
  process.exit(1);
}
