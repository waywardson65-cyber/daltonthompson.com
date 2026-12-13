# daltonthompson.com

Personal website for **Dalton Thompson** — educational games for learning guitar and music theory, plus a blog.

## What's here

- **Home** (`index.html`) — intro and featured content
- **Games** (`games.html`) — educational music/guitar games
- **Fret Quest** (`fret-quest.html`) — learn the notes of the guitar fretboard
- **Chord Crafter** (`chord-crafter.html`) — build, name and hear the first eight open chords
- **Blog** (`blog.html`) — posts (coming soon)
- **About** (`about.html`) — about Dalton
- **Mail** (`mail/`) — Dalton's private, read-only web inbox (PHP + MySQL; see below)

## Structure

```
.
├── index.html
├── games.html
├── blog.html
├── about.html
├── fret-quest.html      # the fretboard game
├── chord-crafter.html   # the chord game
├── CNAME                # custom domain
├── robots.txt           # keeps /mail/ out of search engines
├── assets/
│   └── css/
│       └── style.css
├── mail/                # Dalton's web inbox (PHP)
│   ├── index.php        # login + message list
│   ├── view.php         # read a message (sandboxed)
│   ├── action.php       # archive / delete / restore
│   ├── attachment.php   # serve attachments (logged in only)
│   ├── ingest.php       # receives screened mail from the Mail Guardian agent
│   ├── setup.php        # one-time password setup
│   └── private/         # NOT web-accessible: lib.php, schema.sql, config.php*, storage/*
└── README.md
```

## Local development

The main site is plain static HTML — no build step. (`mail/` needs PHP + MySQL and only works on the host.) Just open `index.html` in a browser, or serve it:

```bash
python3 -m http.server 8000
```

Then visit <http://localhost:8000>.

## Mail (`/mail/`)

Email to dalton@daltonthompson.com is screened by the **Mail Guardian** agent on
Dad's PC (`C:\Scripts\Dalton`). Approved messages are pushed here over HTTPS
(HMAC-signed) and stored in MySQL; the site never connects to the mailbox.

**One-time setup on FatCow**

1. Control panel → MySQL Databases: create a database + user. Note the host name.
2. phpMyAdmin → Import `mail/private/schema.sql`.
3. Fill in the `db_*` values in `mail/private/config.php` (git-ignored; already
   holds the generated `ingest_secret` and `setup_code`), then upload it.
4. Visit `https://daltonthompson.com/mail/setup.php`, enter the setup code and
   choose Dalton's password.
5. Check that `https://daltonthompson.com/mail/private/config.php` returns **403**.
6. On the PC: `python agent.py --test-ingest` → a welcome message appears.

If Cloudflare blocks the agent (`--test-ingest` reports a non-JSON reply), add a
WAF rule that skips bot checks for `/mail/ingest.php`.

To reset the password, delete the `password_hash` row from `mail_settings` and
run `setup.php` again.

**Never commit** `mail/private/config.php`, `storage/` or `sessions/`. This repo is public.

## Custom domain

The site is served at **daltonthompson.com**. The `CNAME` file tells GitHub Pages (or another static host) which domain to use.

---

© 2026 Dalton Thompson
