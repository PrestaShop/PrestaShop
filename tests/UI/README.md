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
npm install
```

## How to run the campaigns on GitHub

The **UI tests campaigns** workflow (`.github/workflows/ui_tests.yml`) runs the campaigns on your fork of PrestaShop,
with the GitHub runners of your account. It tests your branch merged into the target branch of its pull request, so
selecting your branch is enough. Paste the link of the run in your pull request.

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
3. Click on **Run workflow**

### Your pull request, from the command line

With the [GitHub CLI](https://cli.github.com/), from the branch of your pull request:

```bash
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref "$(git branch --show-current)"
# The link of the run
gh run list --repo <your account>/PrestaShop --workflow ui_tests.yml --limit 1
```

`--repo` must be your fork, the GitHub CLI may target the PrestaShop repository otherwise.

### The pull request of someone else

The workflow is the same on every version branch: the default branch of your fork tests a pull request whatever its
target branch, as long as it is up to date (**Sync fork**).

1. On your fork, open the **Actions** tab, select the **UI tests campaigns** workflow and click on **Run workflow**
2. Fill **Pull request to test** with its number and click on **Run workflow**

From the command line:

```bash
gh repo sync <your account>/PrestaShop --branch develop
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref develop -f PR_NUMBER=12345
```

The run stops before any campaign when the selected branch does not have the workflow of the pull request, for example
while a change of the workflow has not reached every version branch: its error gives the branch to select instead. A
pull request that changes the workflow itself is launched from a copy of its branch on your fork, still with its number:

```bash
gh pr checkout 12345
git push origin HEAD:refs/heads/pr-12345
gh workflow run ui_tests.yml --repo <your account>/PrestaShop --ref pr-12345 -f PR_NUMBER=12345
```

### Other use cases

| Use case                        | Browser                                                                | Command line                             |
|---------------------------------|------------------------------------------------------------------------|------------------------------------------|
| Some campaigns only             | Fill **Campaigns to run** with their names, separated by commas        | `-f CAMPAIGN=sanity,functional:BO:login` |
| A branch without a pull request | Select the branch: it is tested as it is on your fork, update it first | `--ref my-branch`                        |

The campaigns of this version are listed in `tests/UI/campaigns.json`, with the runner and the database of its UI tests.
The PHP version is the highest one the version supports, unless you select another one. The form of the workflow is the
same for every version, some of its options do not apply to this one: the tests only run on MySQL and with PHP 7.2 to
8.1 (the run stops before any campaign otherwise), and a campaign always runs until its last test.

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
| SMTP_PORT   | The smtp port for maildev (default to **`1025`**)                 |

### Keycloak parameters

| Parameter             | Description                                                                              |
|-----------------------|------------------------------------------------------------------------------------------|
| KEYCLOAK_URL_EXTERNAL | The external URL for Keycloak (default to **`http://127.0.0.1:8003`**) (outside Docker)  |
| KEYCLOAK_URL_INTERNAL | The internal URL for Keycloak (default to **`http://keycloak:8080`**) (inside Docker)    |
| KEYCLOAK_ADMIN_USER   | The admin user for connecting to Keycloak (default to **`admin`**)                       |
| KEYCLOAK_ADMIN_PASS   | The admin password for connecting to Keycloak (default to **`admin`**)                   |
| KEYCLOAK_CLIENT_ID    | The Client ID for using in PrestaShop & Keycloak (default to **`prestashop_client_id`**) |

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

## Documentation

To help contributors find more documentation about UI tests, [JS-DOC](https://jsdoc.app/) was added on these
directories:

- `pages`
- `campaigns/data/faker`
- `campaigns/utils`

### Before generating documentation

[jsdoc-to-markdown](https://github.com/jsdoc2md/jsdoc-to-markdown) is the library used, it will create `.md` files using
js files from the above directories.

To install `jsdoc-to-markdown` :

```shell
cd tests/UI
npm install
```

### Generate documentation

By running the command below, it will generate jsdoc on `.doc` directory.

```shell
bash scripts/generate-jsdoc.sh
```

Enjoy :wink: :v:
