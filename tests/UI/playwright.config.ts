import {defineConfig} from '@playwright/test';
import {config} from 'dotenv';
import playwrightCampaigns from './playwright.campaigns.json';

config({quiet: true});

// Shared by the workers (inherited environment): a worker restarted after a failure reloads
// the campaign with the same Faker data
process.env.FAKER_SEED ??= Date.now().toString();

const browserName: string = process.env.BROWSER ?? 'chromium';
const browserLang: string = process.env.BROWSER_LANG ?? 'en-GB';
const browserWidth: number | null = process.env.BROWSER_WIDTH ? parseInt(process.env.BROWSER_WIDTH, 10) : null;
const browserHeight: number | null = process.env.BROWSER_HEIGHT ? parseInt(process.env.BROWSER_HEIGHT, 10) : null;

const chromiumArgs: string[] = [
  `--lang=${browserLang}`,
  browserWidth && browserHeight ? `--window-size=${browserWidth},${browserHeight}` : '--start-maximized',
  '--no-sandbox',
  '--disable-setuid-sandbox',
];

export default defineConfig({
  testDir: '.',
  // Globs are matched against absolute paths. A campaign script narrows the run with TEST_PATH, as with Mocha
  testMatch: process.env.TEST_PATH
    ? `**/campaigns/${process.env.TEST_PATH}`
    : playwrightCampaigns.map((campaign: string) => `**/${campaign}`),
  // Traces and screenshots of the failed tests, in the folder already uploaded by the CI on failure
  outputDir: `${process.env.SCREENSHOT_FOLDER ?? './screenshots'}/playwright`,
  // Campaigns share one shop and its database
  fullyParallel: false,
  workers: 1,
  // The nightly reruns the failed campaigns itself
  retries: 0,
  forbidOnly: !!process.env.CI,
  // Same as Mocha: no global timeout, the page objects have their own
  timeout: 0,
  reporter: [
    ['list'],
    ['./tools/reporters/mochawesome.ts', {outputFile: 'mochawesome-report/mochawesome.json'}],
    ['json', {outputFile: 'playwright-report/report.json'}],
    ['html', {outputFolder: 'playwright-report/html', open: 'never'}],
  ],
  use: {
    browserName: browserName as 'chromium' | 'firefox' | 'webkit',
    headless: process.env.HEADLESS ? JSON.parse(process.env.HEADLESS) : true,
    launchOptions: {
      slowMo: process.env.SLOW_MO ? parseInt(process.env.SLOW_MO, 10) : 5,
      args: browserName === 'chromium' ? chromiumArgs : [],
    },
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
});
