# Church Events & Groups Sync for Craft CMS

Works with Planning Center. Pulls events from Planning Center Calendar and groups from Planning Center Groups into Craft entries, so church staff stop copying events by hand.

Church Events & Groups Sync is built by UpSkillPros and isn't affiliated with or endorsed by Planning Center.

## Requirements

- Craft CMS 5.3 or later
- PHP 8.2 or later
- A Planning Center account with Calendar and/or Groups. The free plans work.
- A Craft admin account, and a Planning Center login that can see your church's Calendar and Groups

## Setup

1. Go to **Utilities → Church Events & Groups Sync** and press **Connect Planning Center**. You need to be a Craft admin.
2. Check that the page that opens names your website, then sign in to Planning Center and approve access to Calendar and Groups. Use a Planning Center login that can see your church's Calendar and Groups.
3. You'll land back on the utility page showing **[CONNECTED]** and your church's name.

4. Make sure your Craft site's time zone (Settings → General) matches your church's. Event times are shown in that time zone.
5. Go to **Utilities → Church Events & Groups Sync**, press **Create sections and fields**, then **Sync now**. Setup changes project config, so commit those files and deploy them like any other schema change.

There's nothing to copy into `.env` and nothing goes into project config. The connection is saved in your database, encrypted with your site's security key, so each environment (local, staging, production) connects on its own. Planning Center access lasts as long as the site keeps syncing. If nothing syncs for 90 days, press **Connect Planning Center** again.

## Try it with sample data first

Turn on **Use sample data** in **Settings → Plugins → Church Events & Groups Sync**, then run setup and **Sync now**. You'll get a fictional church's events and groups, so you can style the pages before connecting Planning Center. Sample entries are kept apart from real ones: when you turn sample data off and sync with Planning Center, the sample entries are switched off and your real events take over.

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

## Settings

**Settings → Plugins → Church Events & Groups Sync**

| Setting | What it does |
|---|---|
| Days ahead | How many days of upcoming events to sync, from 7 to 730. Default 180. |
| Layout template | Your site's layout, for example `_layout`. It needs a `{% block content %}`. Leave blank for a simple built-in layout. |
| Events page path | Where the events list lives. Default `events`. Leave blank to turn the page off. |
| Groups page path | Where the groups list lives. Default `groups`. Leave blank to turn the page off. |
| Use sample data | Sync a fictional church instead of Planning Center. |

## Fields

Setup creates an **Events** section (`pcoEvents`) and a **Groups** section (`pcoGroups`). Every field handle starts with `pco` so it won't clash with yours. Each event date is its own entry, so a weekly event shows up once per week.

**Events:** `pcoStartDate`, `pcoEndDate`, `pcoAllDay`, `pcoFeatured`, `pcoLocation`, `pcoSummary`, `pcoDescription`, `pcoRecurrence`, `pcoImageUrl`, `pcoChurchCenterUrl`, `pcoRegistrationUrl`

**Groups:** `pcoGroupType`, `pcoSchedule`, `pcoDescription`, `pcoImageUrl`, `pcoContactEmail`, `pcoIsOnline`, `pcoOnlineUrl`, `pcoChurchCenterUrl`, `pcoMemberCount`

`pcoDescription` holds HTML from Planning Center. Always output it with Craft's `|purify` filter, as the built-in templates do: `{{ entry.pcoDescription|purify }}`.

You can rename the sections or move fields around in the layout. Don't change field handles or delete fields, because the sync writes to them by handle.

## Troubleshooting

**"This site isn’t connected to Planning Center yet."** Go to **Utilities → Church Events & Groups Sync** and press **Connect Planning Center**. Each environment connects separately, so a new staging or production site needs its own connection.

**"The Planning Center connection has expired or was removed in Planning Center"** or **"Planning Center no longer accepts this site's connection."** Someone removed the app's access in Planning Center, or the site went 90 days without syncing. Press **Connect Planning Center** again. Your entries stay as they are.

**"The saved Planning Center connection can't be read on this server."** The site's security key (`CRAFT_SECURITY_KEY`) changed, or the database was copied from another environment. Press **Connect Planning Center** again.

**An event or group is missing.** Run the preview commands above. If it isn't listed there, check its settings in Planning Center against "What counts as public." If it's listed but not in Craft, run a sync and look at **Recent syncs** for errors.

**An event shows the wrong time.** Set your Craft site's time zone in **Settings → General** to your church's.

**The events page shows a different page.** Your site already has something at that address, and your page wins. Change **Events page path** in the settings.

**Sync now does nothing.** It runs in Craft's queue. If your site's queue doesn't run automatically, ask your host to set it up, or run `php craft church-events-groups/sync` from the command line.

## Support

Email support@upskillpros.com, or open an issue at https://github.com/SGRJon/craft-church-events-groups/issues. Include your Craft version and anything shown under **Recent syncs**. Never send your Planning Center login or anything from your `.env` file.

## Local development

See `dev/README.md`.
