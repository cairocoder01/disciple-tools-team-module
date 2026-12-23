# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) and other coding agents when working with code in this repository.

## Project Overview

Disciple.Tools - Team Module is a WordPress **plugin** that requires the Disciple.Tools theme (>= 1.37.0) and PHP 8.2+.
It adds a `teams` post type and team-based access: a user sees the contacts, groups and other records assigned to the
teams their contact is a member of. It also adds the Team Member, Team Collaborator, Team Leader and Teams Admin roles.

Nearly all logic is in `post-type/module-base.php` (`Disciple_Tools_Team_Module_Base`, extends `DT_Module_Base`):
post type and role registration, the `members` / `member_teams` / `teams` connection fields, list filters, and the
access filters. Other files:

- `disciple-tools-team-module.php`: plugin bootstrap, theme version check
- `post-type/loader.php`: registers the module with `dt_post_type_modules`
- `magic-link/templates/assigned-to-team.php`: magic link listing a contact's team contacts
- `admin/admin-menu-and-tabs.php`: admin page, where admins choose the post types teams apply to

## Team permissions

**Before changing team membership, team access, the role definitions, or any `dt_post_create_fields` /
`dt_post_update_fields` / `dt_can_*_permission` / `dt_filter_access_permissions` code, read
[`docs/team-permissions.md`](docs/team-permissions.md).** It records:

- which connections count as membership and assignment;
- who may add a contact to a team on each path (team field, contact update, contact create, create-from-team, merge);
- the assumptions the model relies on, and the rejected "mark unmanaged memberships" design;
- the use-case checklist to run after a change, since there are no automated tests for it.

If a change alters any of those rules, update that document in the same change.

## Commands

```bash
composer install                 # PHPCS + WPCS (dev)
vendor/bin/phpcs                 # lint, per phpcs.xml
./test/test_phpcs.sh             # same, as CI runs it
vendor/bin/phpcbf                # auto-fix PHPCS violations
./test/test_for_syntax_errors.sh # php -l over every non-vendor PHP file
```

CI (`.github/workflows/ci.yml`) runs the syntax check, an install test, and PHPCS on PHP 8.2 and 8.6.

### PHPUnit

The scaffolding exists (`phpunit.xml.dist`, `test/bootstrap.php`, `test/install-wp-tests.sh`, `test/testcase.php`)
but is not wired up: PHPUnit is not in `composer.json`, CI does not run it, and `test/testcase.php` uses pre-PHPUnit 8
`setUp()` / `tearDown()` signatures. Test files must be named `test/unit-test-*.php`.

## Conventions

- WordPress coding standards with 4-space indentation, enforced by PHPCS.
- User-facing strings use the `disciple-tools-team-module` text domain.
- Read and write records through `DT_Posts`, not `wp_insert_post` or raw `$wpdb` writes. Raw `$wpdb` reads must use
  `$wpdb->prepare()`.

## Release

Bump `Version` in the `disciple-tools-team-module.php` header and `version` / `last_updated` in `version-control.json`,
then push a tag matching `*.*`. `.github/workflows/release.yml` builds and publishes the release zip.
