# Install Component

## Purpose

The default data a fresh install writes (hooks, tabs, configuration, feature flags, order states, meta pages...) and the installer that loads it. Does not upgrade an existing shop: that is the `autoupgrade` module, which must receive every change made here.

## Layers

| Layer | Path |
|-------|------|
| Default data, one XML per entity | `install-dev/data/xml/` |
| Translated default data | `install-dev/langs/{iso}/data/` |
| Schema | `install-dev/data/db_structure.sql` |
| Installer and XML loader | `src/PrestaShopBundle/Install/` |

## Non-obvious patterns

- **A fresh install and an upgraded shop must end up with the same data.** The installer reads these XML files; an upgraded shop only gets what `upgrade/sql/{version}.sql` of the `autoupgrade` module applies. A default row added, changed or removed here needs its statement in that script, in a module PR linked from the core one. Example: the dashboard flag and its six `displayAdminDashboard*` hooks of PrestaShop/PrestaShop#42077, ported in PrestaShop/autoupgrade#1875.
- **The script goes to the `autoupgrade` branch that ships the target core version**, not always `dev`: `9.3.0.sql` lives on `7.6.x`. Check where the latest `upgrade/sql/{version}.sql` of that line is before opening the module PR.
- **Same wording as the XML.** Labels and descriptions of the upgrade statement are copied from the XML (or its `langs/` translation), or an upgraded shop shows different texts than a new one.
- **Idempotent, no hard-coded ids.** XML ids are symbolic (`id="dashboard"`), the database ids are auto-increments: write `INSERT ... ON DUPLICATE KEY UPDATE` / `INSERT IGNORE` keyed on the natural key (`name`). The script calls the module's PHP helpers with `/* PHP:function(...); */;` lines (`add_configuration_if_not_exists`, `add_column`, `add_hook`), and a translated row gets a dedicated `ps_{version}_*` function in `upgrade/php/` (e.g. `ps_910_init_cart_rule_type_lang_translations`), so every installed language gets its name.
- **Schema changes follow the same rule**: `db_structure.sql` is what a new shop gets, the upgrade script what an existing one gets (`.ai/bin/check-conventions.php` flags a `db_structure.sql` change). `install-dev/data/db_data.sql` holds no data.
- **Demo data is out of scope**: `install-dev/fixtures/` (the `fashion` catalog) is only written when the demo is installed and is never upgraded.

## Canonical examples

- `src/PrestaShopBundle/Install/XmlLoader.php` — loads `data/xml/` and the `langs/{iso}/data/` translations
- `install-dev/data/xml/feature_flag.xml` — a default row a migration adds, with its upgrade statement in `autoupgrade`

## Skills

- [`write-upgrade-sql-script`](../Migration/skills/write-upgrade-sql-script/SKILL.md) — the upgrade statement for a schema or default data change
