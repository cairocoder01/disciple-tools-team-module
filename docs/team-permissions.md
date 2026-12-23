# Team membership and access permissions

How the Team Module decides which teams a user belongs to, what that membership gives them, and who may add a
contact to a team. Read this before changing anything in `post-type/module-base.php` that touches team connections,
the role definitions, or the access filters.

There are no automated tests for these rules yet. The [use cases](#use-cases) below are the checklist to run by hand
(or turn into PHPUnit tests) after a change.

## Two kinds of team connection

| Connection | p2p key | `p2p_from` | `p2p_to` | Fields | Meaning |
|---|---|---|---|---|---|
| Membership | `teams_to_contacts` | contact | team | `member_teams` on contacts, `members` on teams | The contact (and the user linked to it) belongs to the team |
| Assignment | `{post_type}_to_teams` | team | record | `teams` on every [enabled post type](#which-post-types-teams-apply-to) | The team has access to the record |

A user's teams are read from the membership connections of the contact linked to the user (the user option
`corresponds_to_contact`). A team's records are the records assigned to it. Only these connections count:
membership must be `teams_to_contacts`, and assignment must be a key ending in `_to_teams`. Any other connection to a
team, or from the user's contact, grants nothing (#18).

## Which post types teams apply to

An admin chooses the post types on the plugin's admin page (Extensions (D.T) > Team Module). The option
`dt_team_module_disabled_post_types` stores the post types switched *off*, so teams apply to every post type by default,
including ones registered later. `is_enabled_for_post_type()` is the single check; it is false for `teams` itself.

- **Contacts are always on** (`required_post_types()`): membership is stored on contacts, so switching them off would
  break every team. The checkbox is disabled, and `get_disabled_post_types()` ignores contacts even if they are saved.
- **A disabled post type** has no `teams` field, no team list filters, and no team-based access: none of the access
  filters below apply to it, so team members see its records only through their other permissions (#8).
- **Existing assignments are kept.** The `{post_type}_to_teams` rows stay in the database and grant access again when
  the post type is re-enabled. Nothing is deleted on save.
- **Saved filters and links break while it is off.** A saved filter or list URL that filters a disabled post type by
  `teams` fails, because the field no longer exists. It works again once the post type is re-enabled.
- **A post type that is not registered when the page is saved stays as it was.** Its plugin may be inactive; it keeps
  its saved state for when the plugin comes back.
- **The "Default Filters" tab is not part of the setting.** Post types without their own `all` tab still get it (with
  an All filter) from this plugin when teams are switched off for them; only the team filters go.
- **Saving clears the theme's cached field and post type settings** (`{post_type}_field_settings`,
  `{post_type}_type_settings`, and `{post_type}_post_type_settings_{locale}` for every WordPress and D.T language) for
  the post types that changed, so the `teams` field updates at once on sites with a persistent object cache.

## Roles and capabilities

Defined in `dt_set_roles_and_permissions()`.

| Role | Team-related capabilities | Effect |
|---|---|---|
| Team Member | `access_specific_teams`, `list_all_teams` | Sees records assigned to their teams; can list every team but cannot view or edit teams |
| Team Collaborator | Team Member + `dt_all_access_contacts`, `view_any_groups`, `update_any_groups` | Also sees all access contacts and groups |
| Team Leader | Team Collaborator + `access_teams`, `view_any_teams`, `update_my_teams` | Can view all teams, edit only the teams they are a member of |
| Teams Admin | Team Collaborator + `access_teams`, `create_teams`, `view_any_teams`, `update_any_teams` | Can create and edit every team |
| Administrator, D.T Admin | `access_teams`, `create_teams`, `view_any_teams`, `update_any_teams` added | Same as Teams Admin |

## How access is computed

Team-based access to records (the list query and single record rules) applies only to
[enabled post types](#which-post-types-teams-apply-to).

- **List queries** (`dt_filter_access_permissions`): for a user with `access_specific_teams` and without
  `view_any_{post_type}`, adds a `teams` condition with the user's team IDs from `get_user_teams()`.
- **Single records** (`can_view_permission_filter`, `dt_can_update_permission` → `can_view_update_post`): a user with
  `access_specific_teams` may view and update a record assigned to one of their teams.
- **Teams themselves** (`dt_can_update_permission`): a user with `update_my_teams` may update a team only if they are a
  member of it. The filter replaces the theme's answer, but the theme's `can_update` returns true for `update_any_teams`
  and for a team shared with the user before the filter runs, so a share also grants permission over the team.
- **List filter counts** (`get_my_teams_count`): counts records assigned to the user's teams through membership
  connections only.
- **Magic link** (`magic-link/templates/assigned-to-team.php`): lists the contacts assigned to the teams of the
  contact the link belongs to. It reads `teams_to_contacts` directly.

## Who may add a contact to a team

"Permission over the team" means `DT_Posts::can_update( 'teams', $team_id )`: `update_any_teams`, the team being
shared with the user, or `update_my_teams` and membership of that team. A team given by title instead of ID needs
`update_any_teams`.
The check is `can_add_to_team()`.

| Path | Check | Without permission |
|---|---|---|
| Team record, `members` field | Theme: `can_update` on the team being edited | Refused by the theme |
| Contact record, `member_teams` update (`dt_post_update_fields`) | `can_add_to_team()` for each team being added | `403` "You do not have permission to add this contact to that team" (#18) |
| New contact with `member_teams` (`dt_post_create_fields`) | `can_add_to_team()` for each team | Team dropped, contact still created (#18) |
| New contact created from a team's Members field (`additional_meta.created_from` + `add_connection`) | `can_add_to_team()` on `created_from` | `add_connection` dropped, contact still created without the team |
| Contact merge | The theme runs the merge's `update_post` as the merging user, so the `member_teams` update check applies to memberships copied from the duplicate | `403`, merge not saved |
| Server-side code (no current user: cron, CLI, other plugins) | None | Allowed. Callers are trusted |

Removing a contact from a team, and re-sending a team the contact already belongs to, are never checked.

### Why create drops instead of refusing

`dt_post_create_fields` cannot return an error, so teams the user may not add to are removed and the contact is still
created. The `additional_meta` path has to be handled in the same filter because the theme turns `created_from` /
`add_connection` into a `member_teams` value *after* the filter runs; the filter removes `add_connection` so that
conversion never happens. `dt_create_post_check_proceed` could refuse the create instead; it was not used because the
plan is to hide the Members fields from users who cannot add members, which makes the silent drop an API-only case.
Hiding a field is not enforcement: keep these server-side checks when that happens.

### Assumptions this relies on

- **Every membership was written by someone with permission over the team.** That is why existing memberships, and
  the memberships a user inherits when linked to a contact, are trusted without any stored marker.
- **Linking a user to a contact is restricted to user managers.** Whoever can change `corresponds_to_contact` decides
  which memberships a user inherits. This is enforced by the theme, not by this plugin.

## Rejected approach: marking unmanaged memberships

An earlier version of #18 stored p2p meta (`dt_membership_unmanaged`, `dt_membership_unmanaged_for`) on memberships
written without permission, and ignored marked memberships when computing access. It was dropped because:

- a marked membership looked identical to a working one, so nobody could tell a member had no access;
- the only fix was for a team manager to remove the membership and add it again;
- it needed user-meta hooks around linking and still missed paths (merge).

Blocking the write at every entry point, as above, replaced it. Do not reintroduce per-connection permission state
without a visible UI for it.

## Use cases

Set up: team X, team Y; a Team Leader whose contact is a member of Y; a Team Member; a Teams Admin.

| # | Actor | Action | Expected |
|---|---|---|---|
| 1 | Team Member | Update a contact's `member_teams` to add X | `403`, no membership |
| 2 | Team Leader | Update a contact's `member_teams` to add X | `403`, no membership |
| 3 | Team Leader | Update a contact's `member_teams` to add Y | Membership added |
| 4 | Teams Admin / Administrator | Update a contact's `member_teams` to add X | Membership added |
| 5 | Team Member | Create a contact with `member_teams` X | Contact created, not in X |
| 6 | Team Leader | Create a contact with `member_teams` X and Y | Contact created, in Y only |
| 7 | Team Member | Create a contact with `additional_meta: { created_from: X, add_connection: "members" }` | Contact created, not in X |
| 8 | Team Leader | Same as 7 with Y | Contact created, in Y |
| 9 | Teams Admin | Same as 7 with X | Contact created, in X |
| 10 | Team Leader | Edit team X's `members` | Refused (theme) |
| 11 | Any | Remove a team from a contact's `member_teams` | Allowed if the user can update the contact |
| 12 | Team Member in X | View a contact assigned to X | Allowed |
| 13 | Team Member in X | View a contact connected to X by a non-team connection only | Not allowed |
| 14 | Team Member in X | List filter "Team" count | Counts only records assigned to the member's teams |
| 15 | Existing member of X (from before #18) | View records assigned to X | Allowed, unchanged |
| 16 | Admin | Uncheck groups on the admin page | Groups have no Teams field and no team list filters; contacts keep theirs |
| 17 | Team Member in X | With groups unchecked, view or list a group assigned to X | Not allowed, not listed |
| 18 | Team Member in X | Re-check groups, view or list the same group | Allowed and listed again |
| 19 | Admin | Try to uncheck contacts | Checkbox disabled; contacts stay enabled even if the option lists them |
