# Profile Domain

## Purpose

Manages employee profiles (roles/groups), including CRUD operations and the assignment of tab/module permissions per profile. It does NOT handle authentication or individual employee session management (see Security domain).

## Layers

| Layer | Path |
|-------|------|
| Core CQRS | `src/Core/Domain/Profile/` — Commands, Queries, QueryResults, ValueObjects, Exceptions, Permission sub-domain |
| Adapter | `src/Adapter/Profile/` — handler implementations, `ProfileDataProvider`, Permission handlers, Employee sub-handlers |
| Legacy ObjectModel | `classes/Profile.php` (250 lines) — do not add logic here |
| Back-office UI | `src/PrestaShopBundle/Controller/Admin/Configure/AdvancedParameters/ProfileController.php`, `PermissionController.php` in the same folder |

## Non-obvious patterns

- The domain has a nested `Permission/` sub-domain (both in Core and Adapter) that reads and updates the tab and module permissions of one profile, independently from profile CRUD. Roles (`AdminProfiles`) and Permissions (`AdminAccess`) are two pages with two access rights.
- `UpdateProfilePermissionsCommand` only changes what it receives: a list that is not set or a missing row is unchanged, a row replaces all the permissions of its tab or module.
- The actions are the `create`, `read`, `update`, `delete` constants of `src/Core/Security/Permission.php`, for tabs and modules. The legacy names (`view`, `add`, `edit`, `configure`, `uninstall`) are only for the legacy code and the modules: `Access::getAuthorizationFromLegacy()` and `Module::getPermissionStatic()` accept both. New code uses the constants.
- The `create` role of a module exists in database but nothing checks it, so it is not exposed and `UpdateProfilePermissionsCommand` leaves it unchanged.
- `UpdateProfilePermissionsHandler` checks the rights of the logged-in employee, who can only change the permissions they have. Without an employee (Admin API, CLI) there is no check.
- The Adapter has an `Employee/` subdirectory with an `AbstractEmployeeHandler` — profile changes can cascade to employee-level side effects handled there.
- `ProfileSettings.php` in the Core domain holds configuration constants, not a value object.

## Canonical examples

- `src/Core/Domain/Profile/Command/AddProfileCommand.php` + `src/Adapter/Profile/CommandHandler/AddProfileHandler.php`
- `src/Core/Domain/Profile/Query/GetProfileForEditing.php` + `src/Adapter/Profile/QueryHandler/GetProfileForEditingHandler.php`

## Related

- [CQRS Component](../../Component/CQRS/CONTEXT.md)
- [Forms Component](../../Component/Forms/CONTEXT.md)
- [Grid Component](../../Component/Grid/CONTEXT.md)
- `tests/Integration/Behaviour/Features/Scenario/Profile/` — Behat behavior scenarios
