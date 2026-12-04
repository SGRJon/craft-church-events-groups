# Local test site

A throwaway Craft 5 site in Docker, with this plugin linked in live from the repo
root. Nothing in this folder ships to the Plugin Store.

- Start: `docker compose up -d` (from this `dev` folder)
- Open: http://localhost:8088/admin
- Stop: `docker compose down` (add `-v` to wipe the database too)
- Admin login: see `dev/.env` (gitignored, local only)
- Sign in without a password: `docker compose exec web php /app/craft users/impersonate admin`

`site/` and `.env` are gitignored. If PHP seems to ignore a code change,
`docker compose restart web` clears its cache.
