# Tax Domain

## Purpose

Manages individual tax rates (percentage + name) applied to products and orders. Does NOT handle tax rule grouping (see TaxRulesGroup) or ecotax calculation logic beyond reset utility.

## Layers

| Layer | Path |
|-------|------|
| Core CQRS | `src/Core/Domain/Tax/` — Commands, Queries, QueryResults, ValueObjects, Exceptions |
| Adapter | `src/Adapter/Tax/` — handler implementations, `TaxComputer`, ecotax sub-package |
| Back-office UI | `src/PrestaShopBundle/Controller/Admin/Improve/International/TaxController.php`, `src/Core/Grid/Definition/Factory/TaxGridDefinitionFactory.php` |

## Non-obvious patterns

- Handlers extend `AbstractTaxHandler` which wraps the legacy `Tax` ObjectModel — there is no Doctrine repository; all persistence goes through the legacy ObjectModel.
- `src/Adapter/Tax/Ecotax/ProductEcotaxResetter.php` implements `Core\Tax\Ecotax\ProductEcotaxResetterInterface` (defined outside the Domain folder in `src/Core/Tax/`), used when resetting ecotax on products — this is a cross-cutting concern, not a CQRS command.
- `src/Core/Tax/TaxOptionsConfiguration.php` sits outside the Domain folder and handles the global "enable taxes" configuration setting.
- `src/Adapter/Tax/TaxationResolver.php` is the single source of truth for how a sale is taxed: taxes enabled or not, address the taxes are based on, country used without address, VAT number exemption, tax excluded display. New code never reads `PS_TAX`, `PS_TAX_ADDRESS_TYPE` or `VATNUMBER_*` directly (remaining direct `PS_TAX` reads: `TaxRulesTaxManager` and the BO product form, which read it for a given shop constraint): inject the resolver in Symfony services (its API takes identifiers and returns a `Core\Tax\Taxation`); legacy classes reach it with `ServiceLocator` or through the thin facades `Cart::getTaxAddressId()` / `Order::getTaxAddressId()`. It is declared in `adapter/common.yml` because the FO legacy container needs it, and bound as shared in `Core\ContainerBuilder`.

## Canonical examples

- `src/Core/Domain/Tax/Command/AddTaxCommand.php` + `src/Adapter/Tax/CommandHandler/AddTaxHandler.php`

## Related

- [CQRS Component](../../Component/CQRS/CONTEXT.md)
- [Forms Component](../../Component/Forms/CONTEXT.md)
- [Grid Component](../../Component/Grid/CONTEXT.md)
- `tests/Integration/Behaviour/Features/Scenario/Tax/` — Behat behavior scenarios
