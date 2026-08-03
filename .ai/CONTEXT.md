# PrestaShop — AI Context (Root)

> For folder structure and navigation, see [STRUCTURE.md](STRUCTURE.md).
> For cross-domain naming traps and identity gotchas, see [GOTCHAS.md](GOTCHAS.md).
> For multi-store scoping (ShopConstraint, AbstractMultistoreConfiguration), see [MULTISTORE.md](MULTISTORE.md).
> For the service-container / kernel topology (3 Symfony kernels vs the hand-built FO legacy container, and where service definitions live), see [CONTAINERS.md](CONTAINERS.md).
> For reviewing a pull request (severity and format of a finding), see [REVIEW.md](REVIEW.md).

## Project overview

PrestaShop is an open-source e-commerce platform built on Symfony. It follows a progressive migration from a legacy architecture (ObjectModel, legacy controllers) toward a modern Domain-Driven Design approach (CQRS, Symfony controllers, Doctrine).

## Branching & Versioning

PrestaShop follows [SemVer](https://semver.org/). Active branches merge upward: `9.2.x` → `develop`. Target the lowest applicable branch.

- **`9.2.x`**: Next release (9.2.0). Bug fixes and improvements go here.
- **`develop`**: Next minor (9.3.0). New features go here. No breaking changes.
- **`8.2.x`**: LTS, security fixes only. Rarely modified.

`9.1.x` was closed and deleted once 9.1.5 was finalised, so nothing targets it any more.

Breaking changes are only allowed in major versions. See [ADR 0017](https://github.com/PrestaShop/adr/blob/master/0017-backward-compatibility-promise.md) for the backward compatibility promise. More architecture decisions at https://github.com/PrestaShop/adr.

## Architecture layers

| Layer | Location | Role |
|-------|----------|------|
| Core Domain | `src/Core/Domain/` | Business logic: Commands, Queries, Handlers, ValueObjects, Exceptions |
| Core Components | `src/Core/` (non-Domain) | Shared infrastructure: Grid, Form, Hook, Translation, etc. |
| Adapter | `src/Adapter/` | Bridges between Core and legacy code or external systems |
| PrestaShopBundle | `src/PrestaShopBundle/` | Symfony bundle: controllers, form types, Twig extensions, DI config |
| Legacy | `classes/`, `controllers/` | Legacy ObjectModel classes and controllers — do not extend, migrate instead |
| Legacy BO theme | `admin-dev/themes/default/` | Legacy back-office theme for non-migrated pages |
| Admin front-end | `admin-dev/themes/new-theme/` | Back-office UI: Vue.js components, JavaScript, SCSS |
| Front-office themes | `themes/` | Customer-facing Smarty templates |
| Modules | `modules/` | Native and third-party modules |
| Tests | `tests/` | PHPUnit (unit/integration), Behat (behavior), Playwright (UI) |

## Coding standards

- Every PHP file: `declare(strict_types=1);`
- Classes `final` by default; all parameters, return types, and properties must be typed
- No ObjectModel in new code — use Doctrine entities or CQRS commands
- All services defined in YAML; no `new` in controllers
- No `Db::getInstance()` in new code — use Doctrine repositories
- New repository/DBAL queries use the QueryBuilder (never string-built SQL, whatever the surrounding file's historical style); single-row lookups add `setMaxResults(1)`. When the matched column has no unique constraint, prefer returning ALL matches (`fetchFirstColumn()` + `ORDER BY <pk> ASC`) so the caller can detect ambiguity instead of silently picking the oldest row
- No business logic in controllers — delegate to Handlers
- Catch specific domain exceptions, not generic `\Exception`
- A UUID primary key column is named `<entity>_uuid` (e.g. `import_job_uuid`), stored as `char(36)` and human-readable — the `id_` prefix signals the integer convention and misleads on a UUID, and the hand-written install schema is read directly by developers
- Keep comments and docblocks minimal: never restate what the code says, and prefer making the code self-explanatory. Comment only where real complexity remains, and then explain the *why* in as few words as possible
- Run `php vendor/bin/php-cs-fixer fix` to apply coding style (config: `.php-cs-fixer.dist.php`)
- Run `php vendor/bin/phpstan analyse` for static analysis (config: `phpstan.neon.dist`)

## CQRS pattern

- **Commands** — write intentions dispatched via `CommandBus`
- **Queries** — read intentions dispatched via `QueryBus`
- **Handlers** — implement logic; never call other handlers (compose at controller level)
- Handler interfaces in `src/Core/Domain/{Domain}/CommandHandler|QueryHandler/`
- Concrete implementations in `src/Adapter/{Domain}/CommandHandler|QueryHandler/`
- An identity value object wrapping a UUID is named `<Entity>Uuid` (e.g. `ImportJobUuid`), never `<Entity>Id`: the `Id` names wrap an auto-increment key and validate "positive integer", a UUID is an externally generated token with a different rule and no ordering guarantee. The name carries through constructor parameters, getters, DTO fields and repository lookups

## Testing

| Type | Framework | Location |
|------|-----------|----------|
| Unit | PHPUnit | `tests/Unit/` |
| Integration | PHPUnit | `tests/Integration/` |
| Behavior | Behat | `tests/Integration/Behaviour/` |
| UI | Playwright | `tests/UI/` |

- **New behavior / bug fix must come with a test.** Add or adjust a test on the class actually touched (unit when the class lends itself to it, integration otherwise); prefer Behat for command/handler behavior; if an existing E2E covers the area, unskip it and re-run rather than leaving a `@todo`/skip in place.
- **Tests never shape the production code.** Do not add a constructor parameter, an injected closure, a widened visibility or a dependency only so a test can reach the code: a seam the production code itself benefits from (an injected clock, a filesystem, a repository interface) is design, a parameter only the test passes is not. A class that is not suited to unit tests (cache clearing, file locks, kernel boot…) gets an integration test instead; when no test is realistic, the PR says why and how the change was verified.

## PR hygiene

Common slips unrelated to the feature itself — check before pushing:

- **No unrelated lock-file changes.** A PR must not carry `composer.lock` / `package-lock.json` updates for dependencies it doesn't intentionally bump (a stray `composer install` often rewrites them). Restore them, or squash them out before review.
- **No IDE / local config files** (`.idea/`, editor settings) and no stray blank-line or missing-end-of-line changes.
- **Keep lists alphabetically sorted** (interface members, imports where applicable, enum-like lists) — not all of this is caught by php-cs-fixer.
- **Squash noise commits** (review fixups, reverts) so history stays readable.
- **Target the lowest applicable branch** (`9.2.x` for bug fixes, `develop` for features) — see Branching & Versioning above.

`php .ai/bin/check-conventions.php <target branch>` checks a branch diff before pushing: the context files it falls under, the slips above that a script can see, and the coding standards of the added code.

## Skills

| Skill | Path | Trigger |
|-------|------|---------|
| `create-skill` | [skills/create-skill/SKILL.md](skills/create-skill/SKILL.md) | "create a skill for …" |
| `domain-context-generator` | [skills/domain-context-generator/SKILL.md](skills/domain-context-generator/SKILL.md) | "generate context for [Domain]" |
| `component-context-generator` | [skills/component-context-generator/SKILL.md](skills/component-context-generator/SKILL.md) | "generate context for [Component]" |
| `create-pr` | [skills/create-pr/SKILL.md](skills/create-pr/SKILL.md) | "create a PR", "open a pull request", "submit a PR" |
| `review-pr` | [skills/review-pr/SKILL.md](skills/review-pr/SKILL.md) | "review PR #N", "review this pull request", "pre-review my PR" |

## Domain contexts

The 58 domains listed below have a context file at `Domain/{DomainName}/CONTEXT.md`. Read the relevant one before working in a domain. `src/Core/Domain/` also holds folders of shared classes (`Exception`, `QueryResult`, `ValueObject`, `TaxRule`) and domains that do not have one yet: `B2bRole`, `BusinessEntity`, `CustomerB2b`, `ExtraProperty`, `Import`, `QuickAccess`.

Domains: Address, Alias, ApiClient, Attachment, AttributeGroup, Carrier, Cart, CartRule, CatalogPriceRule, Category, CmsPage, CmsPageCategory, Combination (code lives under `src/Core/Domain/Product/Combination/`), Configuration, Contact, Country, CreditSlip, Currency, Customer, CustomerMessage, CustomerService, Discount, Employee, Feature, Hook, ImageSettings, Language, MailTemplate, Manufacturer, Meta, Module, Notification, Order, OrderMessage, OrderReturn, OrderReturnState, OrderState, Position, Product, Profile, Search, SearchEngine, Security, Shipment, Shop, ShowcaseCard, SqlManagement, State, Store, Supplier, Tab, Tag, Tax, TaxRulesGroup, Theme, Title, Webservice, Zone

## Component contexts

All 30 shared infrastructure components have a context file at `Component/{ComponentName}/CONTEXT.md`.

Components: AdminAPI, BackOfficeHelp, Behat, Configuration, Console, Context, ContextStateManager, Controller, Cookie, CQRS, Database, Export, ExtraProperty, FacetedSearch, Forms, Grid, Hook, Import, Install, Javascript, Link, Locale, MailTemplate, Migration, Playwright, PositionUpdater, Router, Smarty, TinyMCE, Twig

## Which context to read

Match the task against this table before touching code; a task that mentions a keyword or a path in the second column needs the contexts in the third one. The domain context of the entity involved is always read too. A skill does not replace this table: read the contexts of the matching rows, the domain context included, before following its steps.

| Topic | Keywords / paths | Read |
|-------|------------------|------|
| Admin API (REST endpoints) | "Admin API", "endpoint", "API resource", `/admin-api/`, scopes, OpenAPI, Swagger, `ps_apiresources`; paths: rule [rules/admin-api.md](rules/admin-api.md) | [Component/AdminAPI/CONTEXT.md](Component/AdminAPI/CONTEXT.md) (core infrastructure), then `modules/ps_apiresources/.ai/CONTEXT.md` (endpoint conventions) and `modules/ps_apiresources/.ai/REVIEW.md` when reviewing. Endpoint inventory: [generated/api-resources.md](generated/api-resources.md) |
| Commands, queries, handlers | `src/Core/Domain/**`, `src/Adapter/**/CommandHandler`, `QueryHandler` | [Component/CQRS/CONTEXT.md](Component/CQRS/CONTEXT.md) |
| Back-office listings | grid, `QueryBuilder`, `Filters`, `src/Core/Grid/**` | [Component/Grid/CONTEXT.md](Component/Grid/CONTEXT.md) |
| Back-office forms | form type, `FormDataProvider`, `FormDataHandler`, `src/PrestaShopBundle/Form/**` | [Component/Forms/CONTEXT.md](Component/Forms/CONTEXT.md) |
| Symfony controllers, routing | `src/PrestaShopBundle/Controller/Admin/**`, `routing/admin/**` | [Component/Controller/CONTEXT.md](Component/Controller/CONTEXT.md), [Component/Router/CONTEXT.md](Component/Router/CONTEXT.md) |
| Multistore | `ShopConstraint`, `shopId`, shop association | [MULTISTORE.md](MULTISTORE.md) |
| Behat / Playwright tests | `tests/Integration/Behaviour/**`, `tests/UI/**` | [Component/Behat/CONTEXT.md](Component/Behat/CONTEXT.md), [Component/Playwright/CONTEXT.md](Component/Playwright/CONTEXT.md) |
| Legacy to Symfony migration | `AdminXController`, ObjectModel removal, feature flags | [Component/Migration/CONTEXT.md](Component/Migration/CONTEXT.md) |
| Hooks | `dispatchHook`, `hook.xml` | [Component/Hook/CONTEXT.md](Component/Hook/CONTEXT.md) |
| Default install data | `install-dev/data/xml/`, `install-dev/langs/*/data/`, `db_structure.sql`, upgrade script, `autoupgrade` | [Component/Install/CONTEXT.md](Component/Install/CONTEXT.md) |
| Extra properties (custom fields) | `ExtraProperty`, `extra_property_definition` | [Component/ExtraProperty/CONTEXT.md](Component/ExtraProperty/CONTEXT.md) |

### Cross-repository work: `ps_apiresources`

The Admin API endpoints live in the `ps_apiresources` module, installed by composer under `modules/ps_apiresources/` (gitignored). On a developer machine that folder is often a symlink to a separate clone, and a tool started in this repository does not necessarily load the module's own entry points (`CLAUDE.md`, path rules): read `modules/ps_apiresources/.ai/CONTEXT.md` explicitly, and refer to module files through the `modules/ps_apiresources/...` path (a tool-specific way to load the module clone as a second root is in [STRUCTURE.md](STRUCTURE.md)). The module skills are exposed here through chained symlinks ([STRUCTURE.md](STRUCTURE.md) → "Adding a module-owned skill"). A core change that the module depends on is paired with a module PR: see the `link-apiresources-fork` skill.

## Generated indexes

Pre-built snapshots in `generated/` — useful when no PHP runtime is available (web-based assistants, CI contexts). Regenerate with `bash bin/generate-ai-index.sh`.

When PHP is available, prefer the authoritative live sources:
- CQRS commands/queries: `./bin/console prestashop:list:commands-and-queries`
- Routes: `./bin/console debug:router`
- Hooks: `app/Resources/hooks/hook.xml`
- Entities: read Doctrine entity files directly under `src/PrestaShopBundle/Entity/`

| File | Contents | When to use |
|------|----------|-------------|
| [generated/cqrs.md](generated/cqrs.md) | All Commands + Queries grouped by domain | Before adding a Command/Query — check it doesn't already exist |
| [generated/routes.md](generated/routes.md) | Symfony admin/API routes | Before adding a route or looking up a controller action |
| [generated/entities.md](generated/entities.md) | Doctrine entity columns and relations | Before writing a query or migration |
| [generated/hooks.md](generated/hooks.md) | Hook names discovered in source | Before dispatching or listening to a hook |
| [generated/api-resources.md](generated/api-resources.md) | Admin API endpoints per domain, from `modules/ps_apiresources` when it is installed | Before adding an endpoint or looking up which resource exposes a domain |
