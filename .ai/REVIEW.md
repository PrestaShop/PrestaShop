# PrestaShop Core: review checklist

How a pull request on the Core is rated and commented, whoever reviews it: a person, an AI assistant
following the `review-pr` skill, or CodeRabbit, which gets this file as a guideline on every file. The
conventions live in [`CONTEXT.md`](CONTEXT.md) and the domain and component contexts it indexes; this file
does not repeat them. It says how to review, what to check and where the rule is, what not to flag, how to
rate and write a finding, and how to keep the automated review right.

## How to review

- **The procedure** (gathering the PR and its CI, choosing the contexts with `check-conventions.php`,
  reading the final code, running the PR, verifying each finding, posting) is the
  [`review-pr` skill](skills/review-pr/SKILL.md). An automated reviewer, which runs nothing, applies the
  sections below to the diff.
- **Scope**: the files the PR changes. Other files are read only to verify a finding (the classes a changed
  line calls, the sibling classes of the domain). A defect in a line the PR does not touch is a follow-up,
  reported once, never a finding.
- **The description and the threads first**: the base branch, the BC breaks, the deviations it explains,
  the "How to test", then the review comments. A point the description or a maintainer in a thread already
  settled is judged on that answer, never asked again.
- **The PR as a whole before its lines**: the target branch against the type of the change (a bug fix on
  `develop` with no reason in the description is a wrong target branch), the test, the backward
  compatibility. These rows of the Checks table are not visible on any single line of the diff.
- **The sibling path before a behaviour finding**: compare with the existing code doing the same job (the
  back-office handler for an Admin API endpoint, the legacy controller for a migrated page, the other
  branch of the same method). A behaviour the PR keeps identical to it is a follow-up, not a finding.

## Checks

A check is "compare the PR with that section of the `.ai/` files", with the evidence to open. When a line
below and the section disagree, the section wins and this file is fixed.

| Area | Rule | Evidence |
|------|------|----------|
| Backward compatibility | [`CONTEXT.md`](CONTEXT.md) → "Branching & Versioning", ADR 0017 | public signatures, service ids, hook names and parameters, template variables, `final` added to a class a released version ships non-final; the constructor of a class the Symfony container builds is not part of it (ADR 0017 → "Symfony service constructors") |
| Target branch | [`CONTEXT.md`](CONTEXT.md) → "Branching & Versioning" | the base branch against the type of the change: a bug fix on `9.2.x`, a feature on `develop` |
| Tests | [`CONTEXT.md`](CONTEXT.md) → "Testing" | a test on the class the PR changes, failing without the change; production code changed only so a test reaches it |
| Coding standards, CQRS | [`CONTEXT.md`](CONTEXT.md) → "Coding standards", "CQRS pattern" | new code: `final`, typed, no ObjectModel nor `Db::getInstance()`, no logic in a controller, handlers that never call handlers |
| Domain and component conventions | the contexts [`CONTEXT.md`](CONTEXT.md) → "Which context to read" maps to the changed files | each convention of those contexts, file by file, and the `create-*` skill a context names as the expected pattern |
| Multistore | [`MULTISTORE.md`](MULTISTORE.md) | configuration writes and queries scoped by shop: the `ShopConstraint` used, what a save from one shop and from all shops stores |
| Schema and default data | the `write-upgrade-sql-script` skill of the Migration context | a change to `db_structure.sql` or to the default data of `install-dev/data/xml/` without its `autoupgrade` upgrade script named in the description |
| Hygiene | [`CONTEXT.md`](CONTEXT.md) → "PR hygiene" | unrelated lock-file changes, IDE files, noise commits to squash, lists kept sorted |

## Do not flag

- What the CI checks: PHPStan, php-cs-fixer, ESLint, the PHPUnit, Behat and UI tests. Their results are
  read (CodeRabbit through `github-checks`); a red job is mentioned only once it is compared with the same
  job on the base branch, never restated as a finding.
- What the bots check: the table of the PR description, the title and the milestone (the PR metadata
  workflow), the labels (kanbanbot).
- The `CHECK` lines of `php .ai/bin/check-conventions.php`: worth a look, not defects. Its `FAIL` lines are
  findings (Severity table); the CI does not run the script, so an automated reviewer finds the same
  defects on the diff.
- A changed constructor of a class the Symfony container builds (handler, repository, grid or form service),
  `final` or not: ADR 0017 → "Symfony service constructors" allows it outside a major version.
- A deviation the description explains with a reason that holds: it is no finding.
- A fix kept in place in a legacy file (`classes/`, `controllers/`) when moving it would change behaviour:
  the "do not add logic" rule is about new logic.
- Style and docblocks on self-explanatory code; a comment about what is already correct.

## Severity and comment format

| Severity | Examples | Review event |
|----------|----------|--------------|
| 🔴 Blocker | a backward compatibility break outside a major version ([`CONTEXT.md`](CONTEXT.md) → "Branching & Versioning", ADR 0017), including a signature change on a public or protected method and `final` added to a class a released version ships non-final; a wrong target branch; a new behaviour or a bug fix without a test ([`CONTEXT.md`](CONTEXT.md) → "Testing"); business logic in a controller; a new ObjectModel or `Db::getInstance()` in new code ([`CONTEXT.md`](CONTEXT.md) → "Coding standards"); lock-file changes unrelated to the PR ([`CONTEXT.md`](CONTEXT.md) → "PR hygiene"); a correctness or security defect the PR introduces | Request changes |
| 🟠 Major | a departure from a convention a `.ai/` file states; a missing test case for a path the PR changes; production code shaped for a test; a `FAIL` line of `check-conventions.php`, reported by the reviewer who ran the script | Request changes |
| 🟡 Minor | naming, wording, taste; optional, and only when few | Approve, with the points listed |
| 💡 Follow-up | a defect found on the way that the PR did not introduce, an idea out of its scope | none: never blocks |

- The level comes from the table, for a real input: a regression the PR introduces on a path in use is a
  Blocker however small the diff; a case no caller reaches, or a hardening idea, is a Minor or a follow-up.
  The proposed fix stays in proportion to the defect.
- The level says how much the finding matters; it is never raised to match the event. A review asking for
  a Blocker or a Major requests changes; a review left with Minor points only approves, so the author is
  not held up; follow-ups never change the event.
- A departure the PR description explains (a generated file, a false positive of `check-conventions.php`,
  a convention the fix cannot follow without breaking compatibility) is judged on its reason: accepted, it
  is no finding and counts as an explained deviation; rejected, it keeps its level.
- An automated reviewer only comments: the event is the human reviewer's.
- One finding per comment: its marker and level in bold first (`🟠 **Major:**`), then what breaks and for
  which input, the rule (the `.ai/` file and section), the evidence (file and line in the final branch, a
  payload, an output), the fix. Nothing about what is already correct.
- A finding no `.ai/` file states says so: the rule is added to the right `CONTEXT.md` in the same PR
  ([`STRUCTURE.md`](STRUCTURE.md) → "Maintenance").

## Maintaining the automated review

- CodeRabbit gets the root guides and this file on every file, and each Domain or Component context on the
  files it covers: `knowledge_base.code_guidelines` of `.coderabbit.yaml`, whose generated block follows
  the Layers tables ([`STRUCTURE.md`](STRUCTURE.md) → "Generated context rules"). Its review is requested with the
  `Need AI review` label (workflow `coderabbit-review.yml`, once the required checks are green) or
  `@coderabbitai full review`.
- A wrong finding is answered on its line, with the evidence and the reason: CodeRabbit records a learning
  from the reply. When the correction is general, the rule goes in the right `CONTEXT.md`, or the pattern
  in "Do not flag" here, instead: a learning applies to similar code, a guideline everywhere.
- What a human review catches and no `.ai/` file states is added to its `CONTEXT.md` in the same PR, never
  restated here; a false positive becomes a "Do not flag" line.
