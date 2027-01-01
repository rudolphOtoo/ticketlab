# Conscience OS Session State Anchor
# Session Save: maintenance off, PR #47 donations deployed, dev/main level

> **Saved At**: 2027-01-01
> **Active Branch**: `dev` (`d48720f`, equal to `origin/dev`, `main`, `origin/main`)
> **Database Engine**: Neon PostgreSQL (production)
> **Live Production**: `https://cpc.ghamsu.org` (HTTP 200)
> **Deployed Build**: `ticketlab-g6l8nvx1d-jackysmith040s-projects.vercel.app`, aliased to `cpc.ghamsu.org`
> **Task state**: Clean work tree. Maintenance mode is OFF. All migrations ran.

---

## What changed this session

1. **Maintenance mode turned off.** After the Neon reset (2027-01-01 00:00 UTC), ran `php artisan up` (removed `storage/framework/down` and `storage/framework/maintenance.php`), committed `ff54658`, pushed `main`, redeployed. Live `/` 200, `/up` 200, `/login` 200, `/events` 200.
2. **Verified Neon URL matches Vercel.** `.env.production` `DATABASE_URL` equals the user-provided URL (`ep-still-brook-bjaco464-pooler...eu-west-2`, db `neondb`). `DATABASE_URL_UNPOOLED` is the direct host. Vercel production vars are Secret, cannot be read, but live site works against that DB. `NEON_ENDPOINT_ID` in `.env.production` is still the `[SENSITIVE]` placeholder; clear it for local prod commands.
3. **Merged `origin/dev` into `main` and deployed.** `origin/dev` was 4 ahead: PR #47 (event donations), Composer/npm security bumps, 2 migrations (`2026_12_31_100000_add_event_donations_configuration`, `2026_12_31_100001_create_donations_table`). Ran both on production Neon (DONE). Merge `d48720f`, pushed `main`, deployed `ticketlab-g6l8nvx1d`. Live checks 200.
4. **Synced `dev` back to `main`.** Fast-forwarded `dev` to `d48720f` and pushed `origin/dev`. `dev`, `main`, and both remotes are all at `d48720f`.

## How to turn maintenance on/off

- On: commit `storage/framework/down` (force-add; gitignored) or run `php artisan down`. `public/index.php` redirects all routes except `/up` and `/maintenance` to the themed `/maintenance` route.
- Off: `php artisan up`, commit the removal, deploy `main` with `vercel deploy --prod --yes`.
- Tailwind/Vite assets are resolved at runtime by the `/maintenance` route, so hashes stay current.

## Still open

- Rotate Neon DB password (it was shared in chat) and `SCHEDULER_TOKEN`.
- Review or delete kept unmerged local feature branches.
- Stash `stash@{0}: On dev: wip session_state` still exists.