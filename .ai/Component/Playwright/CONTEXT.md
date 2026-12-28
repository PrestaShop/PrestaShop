# Playwright Component

## Purpose

Browser-based UI acceptance tests for the back-office and front-office. Tests simulate real user interactions (navigation, form filling, clicking) and validate the DOM.

## Stack

- **Playwright** — browser automation
- **Test runner: migration in progress** from Mocha (`describe`/`it`, Chai `expect`, mochawesome) to the **Playwright Test runner** (`test`, Playwright `expect`), tracked in [#43747](https://github.com/PrestaShop/PrestaShop/issues/43747). Campaigns listed in `tests/UI/playwright.campaigns.json` run on Playwright (Mocha ignores them via `.mocharc.js`), the others still run on Mocha. A campaign is written for the runner of its folder.
- **Faker** — test data generation (via `@prestashop-core/ui-testing`)
- **TypeScript** — all test files are `.ts`

## Layers

| Layer | Location | Description |
|-------|----------|-------------|
| Campaigns | `tests/UI/campaigns/` | Test files organized by type (functional, sanity, regression) |
| Common tests | `tests/UI/commonTests/` | Reusable describe blocks (shared setup/teardown) |
| Test data | `tests/UI/data/` | XML fixtures + local data files |
| Utils | `tests/UI/utils/` | testContext, setup, browser helpers |
| Configuration | `tests/UI/playwright.config.ts`, `playwright.campaigns.json`, `.mocharc.js`, `tsconfig.json`, `.env*` | Test runners and environment config |
| CI workflows | `.github/workflows/ui_tests.yml`, `.github/workflows/ui_tests_auto_retry.yml`, `.github/actions/ui-campaign/` | Campaigns launched on GitHub (see "Campaigns in CI") |
| Runner bridge | `tests/UI/utils/runner.ts`, `tests/UI/tools/reporters/mochawesome.ts` | Temporary: common tests usable by both runners, Playwright report in the mochawesome format read by the nightly board |

## External library: `@prestashop-core/ui-testing`

Most page objects, Faker data classes, and utilities live in the external **[ui-testing-library](https://github.com/PrestaShop/ui-testing-library)**, not in the core repo.

Imported as: `@prestashop-core/ui-testing`

What it provides:
- **Page objects:** BO pages (`boTaxesPage`, `boTaxesCreatePage`, `boDashboardPage`, `boLoginPage`...), FO pages (`foHomePage`...)
- **Faker data:** `FakerTax`, `FakerProduct`, `FakerImageType`... — generate randomized test entities
- **Predefined data:** `dataTaxes`, `dataTaxOptions`... — reference to demo install fixtures
- **Utilities:** `utilsPlaywright` (browser lifecycle), `utilsFile`, `utilsCore`
- **Types:** `Page`, `BrowserContext`, `Browser`

When creating tests for a new migrated page, you typically need to create new page objects and Faker classes **in the ui-testing-library first**, then write campaigns in the core repo that import them.

## Campaign directory structure

```
tests/UI/campaigns/
├── functional/
│   ├── BO/
│   │   ├── 00_login/
│   │   ├── 02_orders/
│   │   │   ├── 01_orders/
│   │   │   └── 02_invoices/
│   │   ├── 03_catalog/
│   │   ├── 09_shipping/
│   │   ├── 11_international/
│   │   │   └── 03_taxes/
│   │   │       ├── 01_taxes/
│   │   │       │   ├── 01_filterTaxes.ts
│   │   │       │   ├── 02_CRUDTaxesInBO.ts
│   │   │       │   └── 04_taxOptionsForm.ts
│   │   │       └── 02_taxRules/
│   │   └── ...
│   ├── FO/
│   └── API/
├── sanity/
└── modules/
```

**Naming convention:** directories use `XX_descriptiveName` numbering. Files use `XX_descriptiveName.ts`. Typical file numbering: `01_filterXxx.ts` (filter), `02_CRUDXxxInBO.ts` (CRUD), `03_bulkActions.ts` (bulk), `04_sortXxx.ts` (sort), `05_tabName.ts`+ (per-tab campaigns).

## Page Object Model (POM) pattern

Page objects encapsulate page interactions. They:
- **Never assert** — they return values (strings, booleans, numbers) for the test to assert
- **Follow naming:** `bo{Feature}Page` for listing, `bo{Feature}CreatePage` for form
- **Use selector naming:** `{name}{Type}` camelCase (e.g. `submitMainFormButton`, `nameInput`, `activeToggle`)
- **Extend the appropriate BO base page** — check existing page objects for the exact inheritance pattern
- **Live in the ui-testing-library**, not in the core repo

## Test file structure (Playwright Test runner)

See `tests/UI/campaigns/functional/BO/00_login/` for the canonical examples:

- `test.describe` per campaign; the steps sharing one page run in **serial mode** (`test.describe.configure({mode: 'serial'})`): a failed step skips the next ones of its group.
- Pre/post-conditions from `commonTests` stay **outside** the serial group (they declare their own serial `describe`), and the scenario goes in an anonymous `test.describe(() => {...})`: a post-condition still runs (in a new worker) after a scenario failure. A campaign without common tests is a single serial `describe`.
- `seedFaker(baseContext)` (`@utils/faker`) right after `baseContext` when the campaign uses Faker data: the worker restarted after a failure reloads the file, the seed keeps the same data so that the post-conditions clean up what the scenario created.
- `test.beforeAll(async ({browser}) => ...)` + `utilsPlaywright.createBrowserContext(browser)`, `test.afterAll` to close it.
- Steps: `test('...', async () => {...})` with `testContext.addContextItem(test.info(), 'testIdentifier', '...', baseContext)` first.
- Assertions: `expect` from `@playwright/test` (`toContain`, `toBe`, `toBeGreaterThan`...), never Chai.
- Common tests are written with `describe`/`it`/`before`/`after` from `@utils/runner` (step callback receives the step context, hooks receive `{browser}`), so that both runners can use them.

## Test file structure (Mocha, campaigns not migrated yet)

```typescript
import testContext from '@utils/testContext';
import {expect} from 'chai';
import {
  boDashboardPage, boLoginPage, boTaxesPage, boTaxesCreatePage,
  type BrowserContext, FakerTax, type Page, utilsPlaywright,
} from '@prestashop-core/ui-testing';

const baseContext: string = 'functional_BO_international_taxes_taxes_CRUDTaxesInBO';

describe('BO - International - Taxes : CRUD Tax', async () => {
  let browserContext: BrowserContext;
  let page: Page;

  before(async function () {
    browserContext = await utilsPlaywright.createBrowserContext(this.browser);
    page = await utilsPlaywright.newTab(browserContext);
  });

  after(async () => {
    await utilsPlaywright.closeBrowserContext(browserContext);
  });

  it('should login in BO', async function () {
    await testContext.addContextItem(this, 'testIdentifier', 'loginBO', baseContext);
    await boLoginPage.goTo(page, global.BO.URL);
    await boLoginPage.successLogin(page, global.BO.EMAIL, global.BO.PASSWD);
    // ...
  });
});
```

## Key conventions

- **testIdentifier:** every `it()` step must call `testContext.addContextItem(this, 'testIdentifier', 'uniqueId', baseContext)` — enables test result tracking. Must be globally unique across all campaigns
- **baseContext:** string combining campaign path segments, e.g. `'functional_BO_international_taxes_taxes_CRUDTaxesInBO'`
- **Mocha only: use `function()` not arrow functions** in `it()`/hooks — Mocha needs `this` context. Playwright campaigns use arrow functions
- **Clean up after tests:** `afterAll` must leave the system in its pre-test state. Delete created entities, revert settings
- **Feature flag:** for pages still in beta, enable the flag in `before()` and it will be removed at GA
- **No E2E behind a disabled feature flag** — hard rule. Don't add campaigns for a page only reachable with a not-yet-GA flag; the test ships in the GA PR that promotes the flag (see [`promote-feature-flag-to-stable`](../Migration/skills/promote-feature-flag-to-stable/SKILL.md))
- **Library compatibility with older versions:** ui-testing-library code is shared across supported branches (down to `9.1.x`). A page object / helper change must not break on older versions — when behavior differs by version, branch on it rather than assuming the latest DOM. See your `ui-testing-library-versioning` note
- **Messages and selectors live in the library, never in the campaign** — assert against a page-object getter / message property exported by ui-testing-library; don't hard-code expected message strings or raw selectors in the core campaign file
- **Common tests:** reusable setup/teardown functions live in `tests/UI/commonTests/`. Import and call them to avoid duplication (e.g. `createProductTest`, `deleteProductTest`)
- **No random data in assertions:** use deterministic Faker values or predefined data for assertions
- **Toggle switches (quick-edit):** toggle status changes happen via AJAX without page reload — assert the new status directly on the grid row
- **Drag-and-drop (position):** use `page.dragAndDrop()` for position reordering campaigns
- **Per-tab campaigns:** for multi-tab forms, create a dedicated campaign per tab (`05_tabName.ts`) verifying field-by-field behavior including multilingual fields

## Campaigns in CI

- **A campaign** is a `test:<campaign>` script of `tests/UI/package.json`, run in CI on a shop installed for it
- **The campaigns of the branch** are listed in `tests/UI/campaigns.json`, with the runner and the databases of its UI tests (the runner is one of the GitHub-hosted ones `ui_tests.yml` accepts). A script added, split or renamed must be mirrored there: `npm run check:suites` fails when the list does not cover exactly the tests of `test:all`. The longest campaign sets the shortest duration of a run: split one that goes over 25 minutes
- **`.github/workflows/ui_tests.yml`** ("UI tests campaigns", launched manually on a fork) is the same file on every version branch, so a pull request can be tested from any of them. It holds nothing that depends on the version: it reads `tests/UI/campaigns.json` and `.github/workflows/workflow-matrix/complete-php-versions.json` from the tested code, and a change of the file is ported to every version branch
- **The nightly** (`cron_nightly_tests_reusable.yml`, run from `develop` on every branch) reads the same `tests/UI/campaigns.json` and runs each campaign with the `ui-campaign` action of the tested branch: nothing to add there for a new campaign
- **`.github/actions/ui-campaign`** runs one campaign on a running shop and holds what a campaign needs on this version (API client and Keycloak for the `functional:API:*` campaigns); `setup-env` installs the shop (`INSTALL_AUTO: false` for `sanity`, which tests the installer)
- **How to launch them:** `tests/UI/README.md` → "How to run the campaigns on GitHub"

## Canonical examples

- `tests/UI/campaigns/functional/BO/11_international/03_taxes/01_taxes/02_CRUDTaxesInBO.ts` — simple CRUD campaign
- `tests/UI/campaigns/functional/BO/11_international/03_taxes/01_taxes/01_filterTaxes.ts` — filter campaign

## Skills

| Skill | Trigger |
|-------|---------|
| [`create-playwright-page-objects`](skills/create-playwright-page-objects/SKILL.md) | "create page objects for {Domain}" |
| [`create-playwright-test-data`](skills/create-playwright-test-data/SKILL.md) | "create test data for {Domain}" |
| [`write-playwright-campaigns`](skills/write-playwright-campaigns/SKILL.md) | "write Playwright tests for {Domain}" |

