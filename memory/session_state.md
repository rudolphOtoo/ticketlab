# Conscience OS Session State Anchor
# Session Save: PR #46 merge redeploy, maintenance mode, themed maintenance page

> **Saved At**: 2026-12-31
> **Active Branch**: `main` (`b35468f`, equal to `origin/main`)
> **Database Engine**: Neon PostgreSQL (production)
> **Live Production**: `https://cpc.ghamsu.org` (HTTP 200)
> **Deployed Build**: `ticketlab-itbn3sw1h-jackysmith040s-projects.vercel.app`, aliased to `cpc.ghamsu.org`
> **Task state**: Clean work tree. Maintenance mode is ON (Neon compute allowance exhausted; resets 2027-01-01 00:00 UTC).

---

## What changed this session

1. **Redeployed after PR #46 merge.** `dev` was one commit behind `main` (`Merge dev into main for PR #46 deploy`). Checked out `main`, ran `vercel deploy --prod`. New deployment live, `/up` 200. Two new migrations shipped in the merge need running against Neon: `2026_12_20_100000_add_sms_templates_to_events_table`, `2026_12_20_110000_add_pay_later_enabled_to_events_and_organizations`.
2. **Enabled maintenance mode.** Neon compute allowance used (100 CU-hrs). Committed `storage/framework/down` and `storage/framework/maintenance.php` (forced, tracked despite gitignore) to trigger Laravel maintenance mode on Vercel via the early-exit stub in `public/index.php`. First version used a prerendered template with localhost URLs and stale asset hashes -> ugly page and localhost links. Fixed.
3. **Fixed themed maintenance page.** Replaced the prerendered-template approach with a redirect: `public/index.php` now redirects to `/maintenance` when `storage/framework/down` exists (except `/up` and `/maintenance`). Added `/maintenance` route in `routes/maintenance.php` rendering `errors.503` with 503 status, no session/DB. Removed `@auth` DB dependency from `errors/layout.blade.php` (static Sign In link). Added `PreventRequestsDuringMaintenance::except(['/maintenance'])` in `bootstrap/app.php`. CSS and JS now load from the production build; all links point to `https://cpc.ghamsu.org`. Verified in browser: themed page, 200 assets, production links, `/up` 200.
4. **Reverted buildCommand** to original (no artisan step during build, since `php` is not on the build PATH and asset hashes are resolved at runtime via `/maintenance`).

## How to turn maintenance off (after Neon resets)

```bash
php artisan up
vercel deploy --prod
```

`php artisan up` deletes `storage/framework/down` and `storage/framework/maintenance.php`; the redirect stops and the site serves normally.

## Still open

- Run the two new migrations against Neon (commands provided earlier).
- Rotate Neon DB password / SCHEDULER_TOKEN (older follow-up).
- Review or delete kept unmerged local feature branches.