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
const campaignsPath: string = 'campaigns.json';
// The campaigns run in CI, read by the UI tests workflow too
const {campaigns}: {campaigns: string[]} = JSON.parse(readFileSync(campaignsPath).toString());

if (!Array.isArray(campaigns) || campaigns.length === 0) {
  throw new Error(`No campaign found in ${campaignsPath}`);
}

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

// Execute all campaigns of the workflow
console.log('> Report campaign');
campaigns.forEach((campaign: string) => {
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
