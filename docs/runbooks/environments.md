# Environments: which `.env` to use

Two files, both gitignored. Never swap, copy or merge them.

| File | Used when | Database | Media |
|---|---|---|---|
| `.env` | the user says **local** (default) | local Postgres `ticketlab` on `127.0.0.1:5432` | `MEDIA_DISK=public` |
| `.env.production` | the user says **deploy** / prod checks | sealed in Vercel (Neon) | `MEDIA_DISK=cloudinary` |

Rules:

1. Local commands (`artisan`, `composer`, Pest, seeders) use `.env`. Nothing else is loaded.
2. `.env.production` mirrors production. Its `DATABASE_URL` is the real Neon branch, so any
   command run with it touches **production**: never `migrate:fresh`, never `db:seed`. The
   local `ticketlab` database is unreachable from this file (the `DB_*` fallbacks point at
   `sealed.invalid`), so it cannot wipe local data.
3. Production runs on Vercel. `vercel env pull` writes `[SENSITIVE]` placeholders for vars
   marked *Sensitive*; never paste a placeholder into a config file.
4. Migrations against production run in the deploy pipeline, not from this machine.
5. `SCHEDULER_TOKEN` must stay identical to the live value, or the existing cron job
   (`/api/run-scheduler?token=...`) starts returning 401.
