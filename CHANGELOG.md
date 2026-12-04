# Release Notes for Church Events & Groups Sync

## 1.0.0 - 2026-12-04

### Added
- Connect Planning Center from the utility page with Planning Center sign-in. No keys to copy, and access tokens are stored encrypted. Access renews on its own and can be disconnected at any time.
- Planning Center client that reads upcoming public events (Calendar) and public groups (Groups).
- "Use sample data" setting, with a fictional church's events and groups, for trying the plugin without a Planning Center account.
- `church-events-groups/preview/events` and `church-events-groups/preview/groups` console commands that list what would sync, without changing anything.
- Setup that creates Events and Groups sections with their fields, from Utilities → Church Events & Groups Sync or `php craft church-events-groups/setup`.
- Sync that writes public events and groups into those sections, from the utility's "Sync now" button (queued) or `php craft church-events-groups/sync` (for cron).
- Events or groups that stop being public in Planning Center are disabled, not deleted, and re-enabled if they come back. Entries disabled or trashed by hand are left alone.
- "Days ahead" setting for how far ahead to sync events.
- Recent sync history on the utility page.
- Front-end pages: events list, month calendar, event detail, groups list with type and online/in-person filters, and group detail.
- Reusable components (`event-list`, `calendar`, `group-list` and cards) for building your own pages, plus `craft.churchSync` helpers.
- Styling through `--pco-*` CSS variables, at zero specificity so your own CSS always wins.
- Settings for the layout template and the events and groups page paths.
