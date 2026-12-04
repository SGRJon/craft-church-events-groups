# Planning Center Sync for Craft CMS

Pulls events from Planning Center Calendar and groups from Planning Center Groups into Craft entries, so church staff stop copying events by hand.

> Status: in development. Reads from Planning Center and previews what would sync. Writing into Craft entries, templates and full docs are coming.

## Requirements

- Craft CMS 5.3 or later
- PHP 8.2 or later
- A Planning Center account with Calendar and/or Groups

## Setup

1. In Planning Center, open **Developers** and create a Personal Access Token.
2. Add the two values to your site's `.env` file:

   ```
   PCO_APP_ID="your application id"
   PCO_SECRET="your secret"
   ```

3. In Craft, go to **Settings → Plugins → Planning Center Sync** and enter `$PCO_APP_ID` and `$PCO_SECRET`.

Enter the variable names, not the values themselves. Craft saves plugin settings in project config files, which usually go into git.

## What counts as public

The plugin only pulls what a church has made public in Planning Center:

- **Events:** published to Church Center, approved, not link-only, and that date isn't canceled.
- **Groups:** visibility set to Public, and not archived. Meeting times are hidden when the group leader has turned off "publicly display meeting schedule."

## Preview what will sync

These commands list what the plugin sees in Planning Center. They don't change anything in Craft.

```
php craft planning-center-sync/preview/events --days=60
php craft planning-center-sync/preview/groups
```

If an event is missing here, the reason is in Planning Center (hidden, pending approval, link-only or canceled), not in Craft.

## Local development

See `dev/README.md`.
