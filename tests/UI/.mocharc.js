const playwrightCampaigns = require('./playwright.campaigns.json');

module.exports = {
  require: [
    'tsconfig-paths/register',
  ],
  slow: 45000,
  timeout: 0,
  reporter: 'mochawesome',
  extension: ['ts'],
  recursive: true,
  // Campaigns migrated to the Playwright Test runner
  ignore: playwrightCampaigns,
};
