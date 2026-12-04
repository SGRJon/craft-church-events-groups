# Planning Center Sync for Craft CMS

Pulls events from Planning Center Calendar and groups from Planning Center Groups into Craft entries, so church staff stop copying events by hand.

> Status: in development. Settings screen only so far. Sync, templates and full docs are coming.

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

## Local development

See `dev/README.md`.
