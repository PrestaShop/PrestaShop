# Search Domain

## Purpose

Handles product search indexation (triggering full or partial reindexing, counting indexed products) for the back-office. It does NOT implement front-office search UI rendering — that is handled by `src/Core/Product/Search/` and `SearchProductSearchProvider`.

## Layers

| Layer | Path |
|-------|------|
| Core CQRS | `src/Core/Domain/Search/` |
| Adapter | `src/Adapter/Search/` |
| Legacy ObjectModel | `classes/Search.php`, do not add logic here |

## Non-obvious patterns

- Reindexation is a fire-and-forget command. The only query, `GetIndexedProductsCount`, takes a `ShopConstraint` and counts active products visible in search (`both`/`search`): with a single shop, that shop's product settings; otherwise each product once, with its default shop settings (legacy `Shop::addSqlAssociation()` parity).
- The search settings (`PS_SEARCH_*`) are plain `ps_configuration` values handled by `AbstractMultistoreConfiguration` classes in `src/Adapter/Search/Configuration/` — no CQRS command.
- The cron indexation URL is anonymous and protected by a slice of the cookie key (`AdminSearchController::TOKEN_CHECK_*`); keep that slice unchanged or merchants' existing crontabs break. The new cron route deliberately has no `_legacy_link`: legacy cron URLs keep hitting `AdminSearch` directly instead of getting a redirect that a cron HTTP client may not follow.
- `SearchIndexationCommand` accepts an optional product id (an `int`; a `ProductId` is deprecated since 9.3.0) and `ShopConstraint`, allowing single-product or shop-scoped reindexation in addition to full reindex.
- The command and `GetIndexedProductsCount` both check their `ShopConstraint` with `SearchIndexationValidator`: an unknown shop or shop group throws `SearchIndexationShopNotFoundException` / `SearchIndexationShopGroupNotFoundException`, a list of shops (`ShopCollection`) `SearchIndexationInvalidContextException` (the legacy indexation only runs on one shop, one group or all shops), so the Admin API answers the same for both.
- `src/Adapter/Search/SearchProductSearchProvider.php` is a front-office concern that happens to live in this adapter but has nothing to do with the CQRS indexation flow.
- `SearchIndexationHandlerInterface` is declared in Core (`CommandHandler/`), not in Adapter — the adapter provides the concrete implementation.

## Canonical examples

- `src/Core/Domain/Search/Command/SearchIndexationCommand.php` + `src/Adapter/Search/CommandHandler/SearchIndexationHandler.php`
- `GetIndexedProductsCount` query + `src/Adapter/Search/Repository/IndexedProductsRepository.php`: the shop-constrained count (`ShopConstraint`)
- `src/Adapter/Search/Configuration/*`: settings of *Shop Parameters > Search* (`AbstractMultistoreConfiguration`)

## Related

- [CQRS Component](../../Component/CQRS/CONTEXT.md)
- [Shop Domain](../Shop/CONTEXT.md) — `ShopConstraint` is used to scope indexation
- `tests/Integration/Behaviour/Features/Scenario/Search/` — Behat behavior scenarios
