import {execSync} from 'child_process';
import {readFileSync, unlinkSync, existsSync} from 'fs';

const commandTest: (command: string, output: string) => string = (
  command: string,
  output: string,
) => `HEADLESS=true GENERATE_FAILED_STEPS=true npm run test:${command} >> ${output}`;
const allLog: string = 'all.log';
const campaignLog: string = 'campaign.log';
const workflowPath: string = '../../.github/workflows/ui_tests.yml';

/**
 * The campaigns run in CI are the options of the CAMPAIGN input of the UI tests workflow
 */
function getWorkflowCampaigns(): string[] {
  const lines: string[] = readFileSync(workflowPath).toString().split('\n');
  const inputLine: number = lines.findIndex((line: string) => /^\s+CAMPAIGN:\s*$/.test(line));
  const optionsLine: number = lines.findIndex(
    (line: string, index: number) => inputLine !== -1 && index > inputLine && /^\s+options:\s*$/.test(line),
  );
  const options: string[] = [];

  for (let i = optionsLine + 1; optionsLine !== -1 && i < lines.length; i++) {
    const option: RegExpMatchArray | null = lines[i].match(/^\s+-\s+'([^']+)'\s*$/);

    if (!option) {
      break;
    }
    options.push(option[1]);
  }

  // `All` is not a campaign, it runs all the others
  const workflowCampaigns: string[] = options.filter((option: string) => option !== 'All');

  if (workflowCampaigns.length === 0) {
    throw new Error(`No campaign found in the options of the CAMPAIGN input of ${workflowPath}`);
  }

  return workflowCampaigns;
}

const campaigns: string[] = getWorkflowCampaigns();

let countTestsAll: number = 0;
let countTestsCampaigns: number = 0;

function exec(command: string, output: string): void {
  console.log(`${output} > Execute the \`test:${command}\` campaign`);
  try {
    execSync(commandTest(command, output));
  } catch (e) { // eslint-disable-line @typescript-eslint/no-unused-vars
    /* empty */
  }
}

// Init
process.setMaxListeners(Infinity);

// Remove if exists
if (existsSync(allLog)) {
  console.log(`Remove the file ${allLog}`);
  unlinkSync(allLog);
}
if (existsSync(campaignLog)) {
  console.log(`Remove the file ${campaignLog}`);
  unlinkSync(campaignLog);
}

// Execute the `test:all` campaign
exec('all', 'all.log');

// Execute all campaigns of the workflow
campaigns.forEach((campaign: string) => {
  exec(campaign, 'campaign.log');
});

// Check campaign.log
const allFile = readFileSync(allLog).toString();
const allResult = [...allFile.matchAll(/([0-9]+) failing/gm)];

if (allResult.length === 1) {
  countTestsAll = parseInt(allResult[0][1], 10);
}

// Check campaign.log
const campaignFile = readFileSync(campaignLog).toString();
const campaignResults = [...campaignFile.matchAll(/([0-9]+) failing/gm)];

console.log('> Report campaign');
for (let key = 0; key < campaignResults.length; key++) {
  const campaignResult: RegExpMatchArray = campaignResults[key];
  const countTests: number = parseInt(campaignResult[1], 10);

  countTestsCampaigns += countTests;

  console.log(`>> ${campaigns[key]}: ${countTests}`);
}

// Conclusion
console.log('');
console.log(`Global campaign  >>> ${countTestsAll} tests`);
console.log(`Partial campaign >>> ${countTestsCampaigns} tests`);

if (countTestsAll !== countTestsCampaigns) {
  process.exit(1);
}
