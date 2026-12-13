# Project Status — Dalton's Website

> Last updated: 2026-10-22 · Keep this file current as the project moves.

## What this is

Personal website for **Dalton Thompson**, hosted at **daltonthompson.com**.
Focus: educational games for learning guitar and music theory, plus a blog.

## Key facts

| Item | Value |
|------|-------|
| Domain | `daltonthompson.com` |
| GitHub repo | `waywardson65-cyber/daltonthompson.com` (public) |
| Default branch | `main` |
| Games | **Fret Quest** (`fret-quest.html`) — fretboard notes · **Chord Crafter** (`chord-crafter.html`) — open chords + major/minor ear training |
| Game files | Self-contained HTML, no build step; both games save progress to the browser's `localStorage` |

## Hosting

| Item | Value |
|------|-------|
| Provider | **FatCow** (shared Linux host, Debian) |
| Origin IP | `65.254.248.180` |
| CDN | **Cloudflare** in front of the domain (DNS resolves to Cloudflare) |
| Deploy method | **SFTP** → origin IP `65.254.248.180` port **2222** |
| SFTP user | `hragent` (password supplied by Barry at deploy time) |
| Web root (SFTP view) | `/` — the account is **chrooted** to the daltonthompson.com web root |
| Server doc-root path | `/home/users/web/b2682/moo.barrythompson` (internal; not visible over SFTP) |
| PHP / MySQL / Perl | 8.4.7 / 5.7 / 5.8.8 — PHP + MySQL used by `mail/` only; rest of the site is static |

### Deploy gotchas (IMPORTANT)

1. Connect to the **origin IP** `65.254.248.180`, *not* `ftp.daltonthompson.com` —
   that hostname is Cloudflare-proxied and silently drops SFTP.
2. The host only offers **`ssh-rsa` (SHA-1) host keys** → use `paramiko<4`
   (paramiko 5.x removed `ssh-rsa` support entirely and cannot connect).
3. The SFTP account is **chrooted**, so the web root is `/`, not the `/home/users/...` path.
4. `.htaccess` sets `DirectoryIndex index.html`; the old `home.html` is now a redirect to `index.html`.
5. The web root also holds **other projects** (a `vault` app, zenphoto photo albums,
   webalizer `stats/`, a WordPress DB dump) — **back up and never delete them**.

## Done ✅

- [x] Created the GitHub repo (public)
- [x] Scaffolded the site: `index.html`, `games.html`, `blog.html`, `about.html` + `assets/css/style.css`
- [x] Copied Fret Quest into the repo and linked it
- [x] Deployed to `daltonthompson.com` via SFTP — **verified live** (origin + Cloudflare)
- [x] Backed up the existing web root (742 files) before touching anything

## Mail inbox (`/mail/`) 📬

Added a private, read-only web inbox for Dalton, fed by the Mail Guardian agent
(`C:\Scripts\Dalton`) — see README "Mail". Status: **built, not yet deployed.**

- [ ] Create MySQL DB in FatCow panel, import `mail/private/schema.sql`
- [ ] Fill `db_*` in `mail/private/config.php` (git-ignored) and upload it
- [ ] Upload `mail/`, `robots.txt` and the 4 pages with the new "Mail" nav link
- [ ] Run `mail/setup.php`; confirm `mail/private/config.php` → 403
- [ ] `python agent.py --test-ingest` from the PC

Deploy rule: upload only `mail/` and changed files. Never delete anything else in
the web root, and never upload over `mail/private/storage/` or `sessions/`.

## Pending ⏳

- [ ] Fill in Dalton's real bio on `about.html` (marked with a `TODO`)
- [ ] Add first blog post
- [x] Chord Crafter (chords game) built and linked from `games.html` — **not yet deployed**
- [x] Fixed Fret Quest progress saving (it used an API that only exists in Claude artifacts, so it never saved on the live site) — **not yet deployed**
- [ ] Build more games (scales, rhythm, theory)

## How to redeploy

Deploy/backup script: `/tmp/deploy_dalton.py` (requires `paramiko<4`; holds the SFTP password, chmod 600).
Re-run `python3 /tmp/deploy_dalton.py deploy` after updating files in the repo checkout at `/tmp/daltonthompson.com`.
Pre-deploy backup: `/tmp/dalton_backup_1792634476/`.

## How to pick this back up

Point Hermes (or anyone) at this file / repo — everything needed to continue is
here and in the commit history.
