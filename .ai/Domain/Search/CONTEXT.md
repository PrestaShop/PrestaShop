# Search Domain

## Purpose

Handles product search indexation (triggering full or partial reindexing, counting indexed products) and the search settings (indexation, search options, weights) for the back-office and the Admin API. It does NOT implement front-office search UI rendering — that is handled by `src/Core/Product/Search/` and `SearchProductSearchProvider`.

## Layers

| Layer | Path |
|-------|------|
| Core CQRS | `src/Core/Domain/Search/` |
| Adapter | `src/Adapter/Search/` |
| Legacy ObjectModel | `classes/Search.php`, do not add logic here |

## Non-obvious patterns

- Reindexation is a fire-and-forget command. `GetIndexedProductsCount` takes a `ShopConstraint` and counts active products visible in search (`both`/`search`): with a single shop, that shop's product settings; otherwise each product once, with its default shop settings (legacy `Shop::addSqlAssociation()` parity).
- The search settings (`PS_SEARCH_*`) are plain `ps_configuration` values. The back office saves them with the `AbstractMultistoreConfiguration` classes of `src/Adapter/Search/Configuration/` (shop from the context, override checkboxes, every field required for all shops); `GetSearchSettings` / `UpdateSearchSettingsCommand` read and write them for the `ShopConstraint` they carry, with the keys of those classes (`FIELD_TO_KEY`): the command is a partial update (only the settings set are written, so a shop keeps following the all shops value of the others), its setters apply the rules of the form types (positive or zero numbers, no `<>{}` in the blacklist), and a list of shops is refused (`SearchSettingsValidator`), since a configuration value is stored for all shops, a shop group or a shop.
- The cron indexation URL is anonymous and protected by a slice of the cookie key (`AdminSearchController::TOKEN_CHECK_*`); keep that slice unchanged or merchants' existing crontabs break. The new cron route deliberately has no `_legacy_link`: legacy cron URLs keep hitting `AdminSearch` directly instead of getting a redirect that a cron HTTP client may not follow.
- `SearchIndexationCommand` accepts an optional `ProductId` and `ShopConstraint`, allowing single-product or shop-scoped reindexation in addition to full reindex.
- `src/Adapter/Search/SearchProductSearchProvider.php` is a front-office concern that happens to live in this adapter but has nothing to do with the CQRS indexation flow.
- `SearchIndexationHandlerInterface` is declared in Core (`CommandHandler/`), not in Adapter — the adapter provides the concrete implementation.

## Canonical examples

- `src/Core/Domain/Search/Command/SearchIndexationCommand.php` + `src/Adapter/Search/CommandHandler/SearchIndexationHandler.php`
- `GetIndexedProductsCount` query + `src/Adapter/Search/Repository/IndexedProductsRepository.php`: the shop-constrained count (`ShopConstraint`)
- `src/Adapter/Search/Configuration/*`: settings of *Shop Parameters > Search* (`AbstractMultistoreConfiguration`)
- `UpdateSearchSettingsCommand` + `src/Adapter/Search/CommandHandler/UpdateSearchSettingsHandler.php`: a partial update of configuration values for a `ShopConstraint`

## Related

- [CQRS Component](../../Component/CQRS/CONTEXT.md)
- [Shop Domain](../Shop/CONTEXT.md) — `ShopConstraint` is used to scope indexation
- `tests/Integration/Behaviour/Features/Scenario/Search/` — Behat behavior scenarios
