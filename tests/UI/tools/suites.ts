import {execSync} from 'child_process';
import {
  existsSync,
  readdirSync,
  readFileSync,
  rmSync,
} from 'fs';
import path from 'path';

type JsonReportSuite = {
  tests: object[],
  suites: JsonReportSuite[],
}
type JsonReport = {
  results: JsonReportSuite[],
}

const commandTest: (command: string, output: string) => string = (
  command: string,
  output: string,
) => `HEADLESS=true GENERATE_FAILED_STEPS=true npm run test:${command} >> ${output}`;
const reportDir: string = 'mochawesome-report';
const campaignsNightly: string[] = [
  'cldr',
  'sanity',
  'functional:BO:login',
  'functional:BO:dashboard',
  'functional:BO:orders:01:0-1',
  'functional:BO:orders:01-create-orders',
  'functional:BO:orders:01-view-and-edit-order',
  'functional:BO:orders:02',
  'functional:BO:orders:03-05',
  'functional:BO:catalog:01-02',
  'functional:BO:catalog:03-04',
  'functional:BO:catalog:05-06',
  'functional:BO:catalog:07-08',
  'functional:BO:customer:01',
  'functional:BO:customer:02-03',
  'functional:BO:customer-service',
  'functional:BO:modules',
  'functional:BO:design',
  'functional:BO:shipping',
  'functional:BO:payment',
  'functional:BO:international:01',
  'functional:BO:international:02',
  'functional:BO:international:03-04',
  'functional:BO:shop-parameters:01-02',
  'functional:BO:shop-parameters:03-04',
  'functional:BO:shop-parameters:05-07',
  'functional:BO:advanced-parameters:01-06',
  'functional:BO:advanced-parameters:07-10',
  'functional:BO:advanced-parameters:11-12',
  'functional:BO:header',
  'functional:BO:community',
  'functional:FO:classic:01-03',
  'functional:FO:classic:04-07',
  'functional:FO:classic:08-12',
  'functional:FO:hummingbird:01-03',
  'functional:FO:hummingbird:04-07',
  'functional:FO:hummingbird:08-12',
  'functional:API',
  'functional:WS',
  'modules:01-09',
  'modules:10-19',
  'modules:20-29',
  'modules:30-39',
  'regression',
  'audit',
];

let countTestsAll: number = 0;
let countTestsCampaigns: number = 0;

const countSuiteTests = (suite: JsonReportSuite): number => suite.tests.length
  + suite.suites.reduce((count: number, child: JsonReportSuite) => count + countSuiteTests(child), 0);

/**
 * Count the tests of the reports written by the last run (Mocha and Playwright), then remove them
 */
function countReportTests(): number {
  if (!existsSync(reportDir)) {
    return 0;
  }
  const count: number = readdirSync(reportDir)
    .filter((file: string) => file.endsWith('.json'))
    .reduce((total: number, file: string) => {
      const report: JsonReport = JSON.parse(readFileSync(path.join(reportDir, file)).toString());

      return total + report.results.reduce((sum: number, suite: JsonReportSuite) => sum + countSuiteTests(suite), 0);
    }, 0);
  rmSync(reportDir, {recursive: true, force: true});

  return count;
}

function exec(command: string): number {
  console.log(`> Execute the \`test:${command}\` campaign`);
  try {
    execSync(commandTest(command, '/dev/null'));
  } catch (e) { // eslint-disable-line @typescript-eslint/no-unused-vars
    /* empty */
  }

  return countReportTests();
}

// Init
process.setMaxListeners(Infinity);
rmSync(reportDir, {recursive: true, force: true});

// Execute the `test:all` campaign
countTestsAll = exec('all');

// Execute all campaigns of the nightly
console.log('> Report campaign');
campaignsNightly.forEach((campaign: string) => {
  const countTests: number = exec(campaign);

  countTestsCampaigns += countTests;
  console.log(`>> ${campaign}: ${countTests}`);
});

// Conclusion
console.log('');
console.log(`Global campaign  >>> ${countTestsAll} tests`);
console.log(`Partial campaign >>> ${countTestsCampaigns} tests`);

if (countTestsAll !== countTestsCampaigns) {
  process.exit(1);
}
