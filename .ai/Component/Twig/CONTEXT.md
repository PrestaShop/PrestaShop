# Twig Component

## Purpose

Back-office templating infrastructure: Twig extensions that expose PrestaShop-specific functions and filters (hooks, localization, admin links, grid columns, translations) to templates. Does not define page templates — those live in `src/PrestaShopBundle/Resources/views/Admin/`. Front-office uses Smarty, not Twig.

## Layers

| Layer | Path |
|-------|------|
| Twig extensions | `src/PrestaShopBundle/Twig/Extension/`, `src/PrestaShopBundle/Twig/` |
| Layout Twig components (PHP classes) | `src/PrestaShopBundle/Twig/Component/` |
| Layout variables (`ps` global, menu) | `src/PrestaShopBundle/Twig/Layout/` |

## Non-obvious patterns

- `LayoutExtension` implements `GlobalsInterface` — its variables (`theme`, `default_currency`, `default_currency_symbol`, `root_url`, `js_translatable`, `rtl_suffix`) are available in **every** back-office template without injection
- The `ps` global (`PrestaShopLayoutGlobalVariables`, declared under `twig.globals` in `app/config/config.yml`) exposes layout state: `ps.debugMode`, `ps.version`, `ps.baseUrl`, `ps.isRtlLanguage`…
- `HookExtension` is the only bridge from Twig to `HookDispatcherInterface` — `renderhook` is a function (and a filter), not a tag: `{{ renderhook('hookName', {id_order: id}) }}`; never call the dispatcher directly from a template
- `GridExtension` provides `column_content()` / `column_header()`, called from the shared `@PrestaShop/Admin/Common/Grid/Blocks/` partials, not from feature templates. The template is looked up in `Common/Grid/Columns/Content/` in this order: `{grid_id}_{column_id}_{type}.html.twig`, `{grid_id}_{type}.html.twig`, `{type}.html.twig`
- The layout chrome (head tag, nav bar, toolbar, quick access, notifications, footer) is made of Symfony UX Twig components: a class in `Twig/Component/`, a template in `views/Admin/Component/Layout/` (`LegacyLayout/` for the `Legacy/` ones, `LoginLayout/` for the `Login/` ones), rendered with `{{ component('Toolbar', {...}) }}`. The `Legacy/` ones serve `legacy_layout.html.twig`, which wraps non-migrated pages
- Layouts live in `views/Admin/Layout/`: `layout.html.twig` picks `Layout/default_layout.html.twig` or `Layout/light_layout.html.twig` (`lightDisplay`, or `?liteDisplaying=1`)

## Canonical examples

- `src/PrestaShopBundle/Twig/HookExtension.php`
- `src/PrestaShopBundle/Twig/Extension/GridExtension.php`
- `src/PrestaShopBundle/Twig/LayoutExtension.php`
- `src/PrestaShopBundle/Twig/Component/Toolbar.php` + `src/PrestaShopBundle/Resources/views/Admin/Component/Layout/toolbar.html.twig` — a layout Twig component
- `src/PrestaShopBundle/Resources/views/Admin/Improve/International/Tax/index.html.twig` — listing page: toolbar button, grid panel, JS bundle
- `src/PrestaShopBundle/Resources/views/Admin/Improve/International/Tax/Blocks/form.html.twig` — form block shared by `create.html.twig` and `edit.html.twig`

## Admin template conventions

- **Base layout:** all admin page templates extend `@PrestaShop/Admin/layout.html.twig` — never copy HTML structure
- **Template location:** `src/PrestaShopBundle/Resources/views/Admin/{Section}/{Domain}/` (e.g. `Tax/`, `Manufacturer/`)
- **Layout variables:** the layout reads plain template variables, usually passed by the controller in `render()`: `layoutTitle`, `layoutHeaderToolbarBtn`, `enableSidebar`, `help_link`, `showContentHeader`, `lightDisplay`
- **Layout blocks:** `content`, `content_header`, `content_footer`, `javascripts`, `extra_javascripts`, `stylesheets`, `extra_stylesheets`
- **Toolbar buttons:** there is no toolbar block. Fill `layoutHeaderToolbarBtn`, a map of `{href, desc, icon}` entries, from the controller or with `{% set layoutHeaderToolbarBtn = {...} %}` before the blocks; the `Toolbar` component renders it
- **Flash messages:** handled by the layout automatically — no need to include them manually in most cases. Types: `success`, `error`, `failure`, `warning`, `info`. Always use translatable strings with PS domains (`Admin.Notifications.Success`, etc.)
- **Grid rendering:** use `{{ include('@PrestaShop/Admin/Common/Grid/grid_panel.html.twig', {grid: grid}) }}`. To change a part of the panel, `{% embed %}` it and override a `grid_panel_*` / `grid_*_block` block. A non-standard column gets its own column type and template in `Common/Grid/Columns/Content/` (see `GridExtension` above)
- **Form rendering:** always use a single `{{ form_widget(form) }}` to render the entire form — never split into multiple `form_widget` calls for individual fields. This is critical because modules hook into the form builder to add extra fields, and a single `form_widget(form)` ensures those fields are rendered automatically. When specific parts need custom display, create a dedicated `FormType` and customize its rendering via the global PS UI kit form theme (for shared generic types) or a dedicated form theme (for very specific types). When using `NavigationTabType`, `form_widget(form)` handles tab rendering automatically — no manual tab HTML needed
- **File uploads:** forms with file fields must have `enctype="multipart/form-data"` on the `<form>` tag
- **Routes in templates:** always use `path('admin_{domain}s_create')` — never hardcode URLs
- **Translations:** page titles and labels go through `trans`; `{% trans_default_domain 'Admin.X.Feature' %}` sets the domain for the whole template
- **Form themes:** the global default is `TwigTemplateForm/bootstrap_4_horizontal_layout.html.twig`; form pages apply the PS UI kit with `{% form_theme form '@PrestaShop/Admin/TwigTemplateForm/prestashop_ui_kit.html.twig' %}`. A field needing custom rendering (e.g. image preview next to upload field) gets a scoped theme, through the directive or the `form_theme` form option (`FormThemeExtension`) — no global side effects. Block naming: `{% block _{field_id}_widget %}` for field-level overrides
- **JS assets:** no Webpack Encore here. Add a plain script tag: `{% block javascripts %}{{ parent() }}<script src="{{ asset('themes/new-theme/public/{entry}.bundle.js') }}"></script>{% endblock %}` — `{entry}` is the webpack entry key (see [Javascript Component](../Javascript/CONTEXT.md)). Keep `{{ parent() }}`: it loads the layout scripts. Grid pages also load `themes/default/js/bundle/pagination.js`

## Skills

| Skill | Trigger |
|-------|---------|
| [`create-twig-index-template`](skills/create-twig-index-template/SKILL.md) | "create index template for {Domain}" |
| [`create-twig-form-template`](skills/create-twig-form-template/SKILL.md) | "create form template for {Domain}" |

## Related

- [Locale Component](../Locale/CONTEXT.md) — `LocalizationExtension` uses `LocaleRepository`
- [Smarty Component](../Smarty/CONTEXT.md) — front-office counterpart (coexist during migration)
- [Javascript Component](../Javascript/CONTEXT.md) — webpack entries behind the `*.bundle.js` files
- [Grid Component](../Grid/CONTEXT.md), [Forms Component](../Forms/CONTEXT.md) — what the grid and form templates render
