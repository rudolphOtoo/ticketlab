# Conscience OS Session State Anchor
# Session Save: Live domain, dev→main merge, production deploy, guard parked

> **Saved At**: 2026-12-10  
> **Active Branch**: `dev` (`e8f1157`, equal to `origin/dev`)  
> **Main**: `d7aa0f8` (PR #33 squash; equal to `origin/main`)  
> **Database Engine**: Neon PostgreSQL (live)  
> **Installed Frameworks**: Laravel 13, Livewire v4, PHP 8.3+  
> **Live Production**: `https://cpc.ghamsu.org` (HTTP 200 on `/`, `/login`, `/up`)  
> **APP_URL**: `https://cpc.ghamsu.org` in Vercel Production and in local `.env.production`  
> **Deployed Build**: `ticketlab-2xa2huyit-jackysmith040s-projects.vercel.app`, aliased to `cpc.ghamsu.org`  
> **SMS sender / email sender**: unchanged (`SMS_*`, `ARKESEL_SENDER_ID`, `MAIL_FROM_*` untouched)

---

## What changed this session

1. **App URL fixed.** The email links pointed at the old Vercel URL because `APP_URL` was still
   `https://ticketlab-phi.vercel.app`. Vercel Production now holds `https://cpc.ghamsu.org`, and
   the local `.env.production` matches. The deployed page loads its assets from
   `https://cpc.ghamsu.org/build/assets/…`, so the value is active. Preview keeps its own URL.
2. **Merge.** PR #33 merged `dev` into `main` (squash, `d7aa0f8`). `dev` and `main` hold the same
   code: the event reset cast fix, the Reset history link, and the safe reset/checkout messages.
3. **Production deploy.** Deployed `main` from a clean worktree (not the working tree), so only
   committed code shipped. Alias `cpc.ghamsu.org` points at the new build.
4. **Cleanup.** Deleted the merged branches `feat/event-reset-link` and
   `fix/error-handling-and-reset-cast`, on GitHub and locally.
5. **Parked work.** The rolled-back central error guard is committed on the local branch
   `feat/error-shield` (`e719be6`). It is **not merged and not pushed**, so it is not in `dev`,
   `main` or production. Delete or review that branch later.

## Still open

- Rotate the Neon DB password and `SCHEDULER_TOKEN` (see `KANBAN.md` follow-ups).
- Verify the Brevo sender domain; run `media:convert-legacy-cloudinary --execute`.
- Untracked files stay untracked: `docs/backlog.md`, `docs/discount-offers.md`,
  `plan/EVENT_RESET_AND_WHATSAPP_SPEC.md`, and the five PNG screenshots in the repo root.
