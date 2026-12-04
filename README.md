# Planning Center Sync for Craft CMS

Pulls events from Planning Center Calendar and groups from Planning Center Groups into Craft entries, so church staff stop copying events by hand.

> Status: in development. Setup and sync work. Front-end templates and full docs are coming.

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

4. Make sure your Craft site's time zone (Settings → General) matches your church's. Event times are shown in that time zone.
5. Go to **Utilities → Planning Center Sync**, press **Create sections and fields**, then **Sync now**. Setup changes project config, so commit those files and deploy them like any other schema change.

## Keeping it up to date

Ask your host to run this every hour:

```
php craft planning-center-sync/sync
```

Options: `--only=events` or `--only=groups`, and `--force` to rewrite every entry even if nothing changed. The command exits non-zero if anything failed, so cron monitoring will notice.

## How syncing works

- Planning Center is the source of truth. Edit events and groups there. Changes made to synced entries in Craft are replaced at the next sync.
- If something stops being public in Planning Center, its entry is **disabled**, not deleted. If it becomes public again, the sync turns it back on.
- If you disable an entry yourself, the sync leaves it disabled. If you move an entry to the trash, the sync won't recreate it.
- Past events stay in Craft as a record.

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
