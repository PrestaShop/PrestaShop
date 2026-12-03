import {createHash} from 'crypto';
import {faker, fakerFR} from '@faker-js/faker';

/**
 * Seed Faker for a campaign run by Playwright.
 *
 * Playwright restarts the worker after a failure and reloads the file: without a seed, the
 * post-conditions would get new random data and could not clean up what the scenario created.
 * The seed changes on each run (`FAKER_SEED`, set by playwright.config.ts) and per campaign.
 * @param baseContext {string} Base context of the campaign
 */
export default function seedFaker(baseContext: string): void {
  const seed: number = createHash('sha256')
    .update(`${process.env.FAKER_SEED ?? ''}_${baseContext}`)
    .digest()
    .readUInt32BE(0);

  faker.seed(seed);
  fakerFR.seed(seed);
}
