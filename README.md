# Church Events & Groups Sync for Craft CMS

Works with Planning Center. Pulls events from Planning Center Calendar and groups from Planning Center Groups into Craft entries, so church staff stop copying events by hand.

Church Events & Groups Sync is built by UpSkillPros and is not affiliated with or endorsed by Planning Center.

> Status: in development. Setup, sync and front-end templates work. Full docs and Plugin Store packaging are coming.

## Requirements

- Craft CMS 5.3 or later
- PHP 8.2 or later
- A Planning Center account with Calendar and/or Groups

## Setup

1. Go to **Utilities → Church Events & Groups Sync** and press **Connect Planning Center**. You need to be a Craft admin.
2. Check that the page that opens names your website, then sign in to Planning Center and approve access to Calendar and Groups. Use a Planning Center login that can see your church's Calendar and Groups.
3. You'll land back on the utility page showing **[CONNECTED]** and your church's name.

4. Make sure your Craft site's time zone (Settings → General) matches your church's. Event times are shown in that time zone.
5. Go to **Utilities → Church Events & Groups Sync**, press **Create sections and fields**, then **Sync now**. Setup changes project config, so commit those files and deploy them like any other schema change.

There's nothing to copy into `.env` and nothing goes into project config. The connection is saved in your database, encrypted with your site's security key, so each environment (local, staging, production) connects on its own. Planning Center access lasts as long as the site keeps syncing. If nothing syncs for 90 days, press **Connect Planning Center** again.

## Keeping it up to date

Ask your host to run this every hour:

```
php craft church-events-groups/sync
```

Options: `--only=events` or `--only=groups`, and `--force` to rewrite every entry even if nothing changed. The command exits non-zero if anything failed, so cron monitoring will notice.

## Disconnecting

Press **Disconnect** on the utility page. That cancels the site's Planning Center access and keeps every synced entry as it is. A Planning Center admin can also remove the app's access from Planning Center.

## What the connect service sees

Planning Center sign-in goes through a small service run by UpSkillPros at `connect.upskillpros.com`, because the plugin can't carry the secret Planning Center requires for sign-in. That service passes access keys from Planning Center straight back to your site and doesn't store them, log them, or read any church data. Your events and groups go straight from Planning Center to your site and never pass through it.

## How syncing works

- Planning Center is the source of truth. Edit events and groups there. Changes made to synced entries in Craft are replaced at the next sync.
- If something stops being public in Planning Center, its entry is **disabled**, not deleted. If it becomes public again, the sync turns it back on.
- If you disable an entry yourself, the sync leaves it disabled. If you move an entry to the trash, the sync won't recreate it.
- Past events stay in Craft as a record.

## Pages on your site

After setup, these pages work out of the box:

| URL | What it shows |
|---|---|
| `/events` | Upcoming events as a list. `?view=month` shows a month calendar. |
| `/events/<event>` | One event, with Register and Church Center buttons when available. |
| `/groups` | Groups, filterable by type and by online or in person. |
| `/groups/<group>` | One group, with a join link and an email button. |

The paths come from the plugin settings. If your site already has a page at `/events`, your page wins.

**Use your site's design.** In the plugin settings, set **Layout template** to your site's layout (for example `_layout`). It needs a `{% block content %}`.

**Match your colors.** Set any of these in your own CSS:

```css
:root {
  --pco-accent: #8a1c1c;
  --pco-radius: 4px;
}
```

Also available: `--pco-accent-contrast`, `--pco-text`, `--pco-muted`, `--pco-border`, `--pco-surface`, `--pco-gap`, `--pco-focus`.

**Change a page.** Copy any file from the plugin's `src/templates/site/` folder into your site's `templates/church-events-groups/` folder, keeping its name. Craft uses your copy.

**Use the pieces elsewhere.** For example, the next three events on your homepage:

```twig
{% include 'church-events-groups/_components/event-list' with {
  events: craft.churchSync.upcomingEvents({ limit: 3 }).all(),
} %}
```

`craft.churchSync.upcomingEvents()` takes `limit`, `featured` and `days`. `craft.churchSync.groups()` takes `type` and `online`. Both return normal Craft entry queries.

## What counts as public

The plugin only pulls what a church has made public in Planning Center:

- **Events:** published to Church Center, approved, not link-only, and that date isn't canceled.
- **Groups:** visibility set to Public, and not archived. Meeting times are hidden when the group leader has turned off "publicly display meeting schedule."

## Preview what will sync

These commands list what the plugin sees in Planning Center. They don't change anything in Craft.

```
php craft church-events-groups/preview/events --days=60
php craft church-events-groups/preview/groups
```

If an event is missing here, the reason is in Planning Center (hidden, pending approval, link-only or canceled), not in Craft.

## Local development

See `dev/README.md`.
