# PrestaShop UI Tests

## Requirement

Before begin working on tests, make sure you have installed

* [nodejs](https://nodejs.org/) v10.x or newer
* [npm](https://www.npmjs.com/) v6.x or newer

## How to install your environment

```bash
# Clone Prestashop
git clone https://github.com/PrestaShop/PrestaShop/
# Install dependencies in UI folder
cd tests/UI/
npm ci
```

## How to run tests locally (linux distribution)

We must first install the dependencies necessary for the execution of the tests.

```bash
# Install dependencies in UI folder
cd tests/UI/
npm ci
npx playwright install --with-deps
```

Subsequently, we can use the envFile to define the test environment variables,
to do this we copy the .env.ci file renaming it .env, and we edit the values we want.
Another option is to pass the variables directly via command line.
The list of parameters is visible in the section [Available command line parameters](#available-command-line-parameters)

```bash
cp .env.ci .env
```

We can then launch our tests.

```bash
npm run test:all
```

We can launch a particular scenario, for this we can see the list in the script part of the package.json.

```bash
npm run test:functional:BO:orders
```

### Playwright Test runner

The campaigns are being migrated from Mocha to the Playwright Test runner
([#43747](https://github.com/PrestaShop/PrestaShop/issues/43747)).
The migrated ones are listed in `playwright.campaigns.json`: their `test:*` scripts run Playwright,
and `test:all` runs both runners.

```bash
# All the migrated campaigns
npm run test:playwright
# One file, with the Playwright UI or step by step
npx playwright test campaigns/functional/BO/00_login/02_login.ts --ui
npx playwright test campaigns/functional/BO/00_login/02_login.ts --debug
# Trace of a failed test
npx playwright show-trace screenshots/playwright/<test folder>/trace.zip
```

Playwright also writes `mochawesome-report/mochawesome.json`, in the format expected by the nightly board.

To migrate a campaign:

1. `npm run migrate:playwright -- campaigns/<folder>` (`--common` for common tests). A file using something the
   script does not convert is left untouched with the reason: migrate it by hand.
2. Rename the steps sharing a title in the same suite (listed by `npm run check:step-identifiers`): Playwright
   refuses to load such a file. Never change a `testIdentifier`, the nightly board compares the executions with it.
3. Add the folder to `playwright.campaigns.json`, and replace `test:specific` by `test:playwright` in its script.
4. Check that `GENERATE_FAILED_STEPS=true npm run test:<campaign>` gives the same steps and `testIdentifier` values
   as with Mocha.

## How to run the campaigns on GitHub

The **UI tests campaigns** workflow (`.github/workflows/ui_tests.yml`) runs the campaigns on your fork of PrestaShop,
with the GitHub runners of your account. It tests your branch merged into the target branch of its pull request, so
selecting your branch is enough. Run it for MySQL and for MariaDB, then paste the links of both runs in your pull request.

Requirements:

* GitHub Actions are enabled on your fork (its **Actions** tab asks for it the first time)
* the `develop` branch of your fork is up to date, the workflow is not listed otherwise
* your branch is up to date with its target branch: the run stops when its workflow is not the one of the target branch

A branch of your fork is updated with its **Sync fork** button, or from the command line:

```bash
gh repo sync <your account>/PrestaShop --branch develop
```

### Your pull request, from the browser

1. On your fork, open the **Actions** tab and select the **UI tests campaigns** workflow
2. Click on **Run workflow** and select your branch in **Use workflow from**
3. Select the database and click on **Run workflow**

### Your pull request, from the command line

With the [GitHub CLI](https://cli.github.com/), from the branch of your pull request:

```bash
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref "$(git branch --show-current)" -f DB_SERVER=mysql
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref "$(git branch --show-current)" -f DB_SERVER=mariadb
# The links of the runs
gh run list --repo <your account>/PrestaShop --workflow ui_tests.yml --limit 2
```

`--repo` must be your fork, the GitHub CLI may target the PrestaShop repository otherwise.

### The pull request of someone else

The workflow is the same on every version branch: the default branch of your fork tests a pull request whatever its
target branch, as long as it is up to date (**Sync fork**).

1. On your fork, open the **Actions** tab, select the **UI tests campaigns** workflow and click on **Run workflow**
2. Fill **Pull request to test** with its number, select the database and click on **Run workflow**

From the command line:

```bash
gh repo sync <your account>/PrestaShop --branch develop
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref develop -f PR_NUMBER=12345 -f DB_SERVER=mysql
```

The run stops before any campaign when the selected branch does not have the workflow of the pull request, for example
while a change of the workflow has not reached every version branch: its error gives the branch to select instead. A
pull request that changes the workflow itself is launched from a copy of its branch on your fork, still with its number:

```bash
gh pr checkout 12345
git push origin HEAD:refs/heads/pr-12345
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref pr-12345 -f PR_NUMBER=12345 -f DB_SERVER=mysql
```

### Other use cases

| Use case                        | Browser                                                                | Command line                             |
|---------------------------------|------------------------------------------------------------------------|------------------------------------------|
| Some campaigns only             | Fill **Campaigns to run** with their names, separated by commas        | `-f CAMPAIGN=sanity,functional:BO:login` |
| A branch without a pull request | Select the branch: it is tested as it is on your fork, update it first | `--ref my-branch`                        |

The campaigns of a version are listed in `tests/UI/campaigns.json`, with the runner and the databases of its UI tests.
The PHP version is the highest one the version supports, unless you select another one.

Launching the workflow again on the same branch with the same inputs cancels the run still in progress.

The failed campaigns are run again automatically, a few times, because some scenarios are flaky. A re-run tests the
latest commits of your branch, so you can push a fix and run the failed campaigns again. The last job of the run fails
when your branch changed since the launch: the campaigns then tested several commits, launch a new run to validate your
pull request.

## Available command line parameters

### PrestaShop parameters

| Parameter          | Description                                                                                 |
|--------------------|---------------------------------------------------------------------------------------------|
| URL_FO             | URL of your PrestaShop website Front Office (default to **`http://localhost/prestashop/`**) |
| URL_BO             | URL of your PrestaShop website Back Office (default to **`URL_FO + admin-dev/`**)           |
| URL_INSTALL        | URL of the Install folder (default to **`URL_FO + install-dev/`**)                          |
| ENABLE_SSL         | Enable SSL (default to **`false`**)                                                         |
| FIRSTNAME          | Firstname of your admin employee (default to **`demo`**)                                    |
| LASTNAME           | Lastname of your admin employee (default to **`demo`**)                                     |
| LOGIN              | LOGIN of your PrestaShop website (default to **`demo@prestashop.com`**)                     |
| PASSWD             | PASSWD of your PrestaShop website (default to **`prestashop_demo`**)                        |
| SHOP_NAME          | Shop Name of tour PrestaShop (default to **`Prestashop`**)                                  |
| DB_SERVER          | The Database server address (default to **`127.0.0.1`**)                                    |
| DB_USER            | Login user of your MySql (default to **`root`**)                                            |
| DB_NAME            | Name of the MySql database (default to **`prestashop_db`**)                                 |
| DB_PASSWD          | Password for your MySql (default to **`empty`**)                                            |
| DB_PREFIX          | Prefix for the database tables (default to **`tst_`**)                                      |
| PS_PARAMETERS_FILE | Parameters files (default to **`app/config/parameters.php`**)                               |

### Maildev parameters

| Parameter   | Description                                                       |
|-------------|-------------------------------------------------------------------|
| SMTP_SERVER | The smtp server address for maildev (default to **`172.20.0.4`**) |
| SMTP_PORT   | The smtp port for maildev (default to **`1026`**)                 |

### Admin API parameters

| Parameter         | Description                                                   |
|-------------------|---------------------------------------------------------------|
| URL_API           | The Admin API base URL (default to **`URL_FO + admin-api/`**) |
| CLIENT_ID_API     | The API Client client ID                                      |
| CLIENT_SECRET_API | The API Client client secret                                  |

To run the API tests you need to create an API Client before you run the related tests, and the env variables should be adpted to use the appropriate Client ID and secret.

You can create an API Client with this command at the root of your project (where `{clientId}` and `{secret}` are placeholders to fill):

```bash
php ./bin/console prestashop:api-client create {clientId} --all-scopes --name='Test client' --description='Test client with all scopes' --timeout=3600 --secret={secret}
```

### Keycloak parameters

| Parameter               | Description                                                                                              |
|-------------------------|----------------------------------------------------------------------------------------------------------|
| KEYCLOAK_URL_EXTERNAL   | The external URL for Keycloak (default to **`http://localhost:8003`**) (outside Docker)                  |
| KEYCLOAK_URL_INTERNAL   | The internal URL for Keycloak (default to **`http://keycloak:8080`**) (inside Docker)                    |
| KEYCLOAK_ADMIN_USER     | The admin user for connecting to Keycloak (default to **`admin`**)                                       |
| KEYCLOAK_ADMIN_PASS     | The admin password for connecting to Keycloak (default to **`admin`**)                                   |
| KEYCLOAK_CLIENT_ID      | The Client ID for using in PrestaShop & Keycloak (default to **`prestashop-keycloak`**)                  |
| KKEYCLOAK_CLIENT_SECRET | The Client Secret for using in PrestaShop & Keycloak (default to **`O2kKN0fprCK2HWP6PS6reVbZThWf5LFw`**) |

### Playwright parameters

| Parameter | Description                                                                                                             |
|-----------|-------------------------------------------------------------------------------------------------------------------------|
| BROWSER   | Specific browser to launch for tests (default to **`chromium`**)                                                        |
| HEADLESS  | Boolean to run tests in [headless mode](https://en.wikipedia.org/wiki/Headless_software) or not (default to **`true`**) |
| SLOW_MO   | Integer to slow down Playwright operations by the specified amount of milliseconds (default to 5 milliseconds)          |

Before running tests, you should install your shop manually or run the install script *
*`campaigns/sanity/01_installShop/*`** with the [`test:specific` command](README.md#specific-test).

## Sanity tests

This campaign includes a non-exhaustive set of tests and will ensure that the most important functions work.

### Launch all scripts

If you want to run all sanity tests, you can run scripts in **`campaigns/sanity/*`**

#### With default values

```bash
npm run test:sanity
```

#### With custom values

You can add parameters that you need in the beginning of your command

```bash
HEADLESS=false URL_BO="Your_Shop_URL_BO" URL_FO="Your_Shop_URL_FO" npm run test:sanity
```

### Stop tests when first step in failed

If you want to run all sanity tests "safely", you can use the Travis-specific command : this will add the Mocha `--bail`
parameter which stops the campaign when the first test fails.

```bash
npm run test:sanity:fast-fail
```

## Functional tests

This campaign verifies that each function of the software application operate in conformance with the functional
requirements.
Each and every functionality of the system is tested by providing appropriate input, verifying the output, and comparing
the actual results with the expected results.

```bash
URL_FO="Your_Shop_URL_FO" npm run test:functional
```

## Specific test

If you want to run only one test from a campaign or a couple of tests in the same folder, you can use **`test:specific`
** command.

To specify which test to run, you can add the **`TEST_PATH`** parameter in the beginning of the command

```bash
# To run the **Filter Products** test from sanity campaign
TEST_PATH="sanity/03_productsBO/01_filterProducts" URL_FO="Your_Shop_URL_FO" npm run test:specific
# To run all **Products BO** tests
TEST_PATH="sanity/03_productsBO/*" URL_FO="Your_Shop_URL_FO" npm run test:specific
```

## LinkChecker

This script will detect not found and erroneous pages, by crawling your back office and front office. It's still a Work
In Progress.

### Launch script

If you want to run the links checker test you can run the script **`tools/linkchecker.ts`**.
It uses a `urls.ts` file describing all the URLs it can crawl.

You **must** disable the Security Token before running this script ! Add this line in your `.htaccess` file:

```bash
SetEnv _TOKEN_ disabled
```

#### With default values

```bash
npm run check:links
```

Enjoy :wink: :v:
