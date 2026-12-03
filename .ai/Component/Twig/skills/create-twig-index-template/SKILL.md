---
name: create-twig-index-template
description: >
  Create the Twig template for the entity listing (grid) page. Includes grid panel,
  toolbar buttons, flash messages, and optional custom column rendering. Trigger:
  "create index template for {Domain}".
needs: [create-grid-definition, create-controller-listing, create-admin-routing]
produces: "index.html.twig — back-office listing page template"
---

# create-twig-index-template

Read `@.ai/Component/Twig/CONTEXT.md` for template conventions (layout, flash messages, routes, form themes).

## 1. Index template

Create `src/PrestaShopBundle/Resources/views/Admin/{Section}/{Domain}/index.html.twig`:

```twig
{% extends '@PrestaShop/Admin/layout.html.twig' %}
{% set layoutHeaderToolbarBtn = {
  add: {
    href: path('admin_{domain}s_create'),
    desc: 'Add new {domain}'|trans({}, 'Admin.{Section}.Feature'),
    icon: 'add_circle_outline',
  },
} %}

{% block content %}
  {{ include('@PrestaShop/Admin/Common/Grid/grid_panel.html.twig', {grid: grid}) }}
{% endblock %}

{% block javascripts %}
  {{ parent() }}

  <script src="{{ asset('themes/new-theme/public/{domain}.bundle.js') }}"></script>
  <script src="{{ asset('themes/default/js/bundle/pagination.js') }}"></script>
{% endblock %}
```

The `grid` variable is passed from the controller's `indexAction` via the grid presenter. The toolbar buttons can come from the controller instead (`'layoutHeaderToolbarBtn' => [...]` in `render()`): keep one source, not both.

**Reference:** `src/PrestaShopBundle/Resources/views/Admin/Improve/International/Tax/index.html.twig` (simple), `src/PrestaShopBundle/Resources/views/Admin/Sell/Catalog/Manufacturer/index.html.twig` (two grids)

## 2. Custom grid column rendering (only if needed)

Most grids work with default column rendering. Only add a template when a column needs domain-specific HTML:

- Column templates live in `src/PrestaShopBundle/Resources/views/Admin/Common/Grid/Columns/Content/`, resolved in this order: `{grid_id}_{column_id}_{type}.html.twig`, `{grid_id}_{type}.html.twig`, `{type}.html.twig`
- Common case: image thumbnail, custom badge, formatted compound value
- Leave default columns alone — only override what's necessary
- To change the panel itself (footer, extra content), `{% embed %}` `grid_panel.html.twig` and override a `grid_panel_*` block

## Rules

Conventions (layout extension, `path()` for routes, flash messages auto-handling, toolbar buttons) are in [Twig/CONTEXT.md](../../CONTEXT.md). Skill-specific reminder:

- The `grid` variable name must match what the controller passes to `render()`
