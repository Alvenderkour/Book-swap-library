# 📚 Book Swap Library

A platform for exchanging books with other readers. Built with **PHP 8.1+, MySQL/MariaDB, Tailwind CSS (CDN) and vanilla JavaScript** — no frameworks, no build step.

## Features
- **Accounts** — register, log in, log out (bcrypt passwords, CSRF protection, session hardening)
- **List owned books** — add, edit, hide/relist, delete; genre, condition, description, cover URL with live preview
- **Browse & search** — keyword search (title, author, description) with live debounced search, genre/condition filters, sorting, pagination, "hide my books"
- **Send swap request** — pick one of your available books to offer, plus an optional message
- **Owner accepts or declines** — accept takes both books off the market and auto-declines competing requests; decline with an optional reason
- **Status tracking** — Incoming / Sent tabs, status filter, visual tracker (Requested → Accepted → Completed), pending badge in the nav
- **Completing a swap** transfers ownership of both books; either side can also call off an accepted swap (books are relisted)

## Request lifecycle
```
pending ──accept──▶ accepted ──mark completed──▶ completed (books change owners)
   │                    └──call off──▶ cancelled (books relisted)
   ├──decline──▶ declined
   └──cancel (requester)──▶ cancelled
```

## Setup
1. Import the database (creates `book_swap` with demo data):
   ```bash
   mysql -u root -p < schema.sql
   ```
2. Set your DB credentials in `config.php` (or via env vars `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
3. Run it:
   ```bash
   php -S localhost:8000
   ```
   …or drop the folder into XAMPP/WAMP/Laragon's `htdocs` / `www`.
4. Open http://localhost:8000 and log in with a demo account — password `password123`:
   `ayesha@example.com`, `bilal@example.com`, `sara@example.com`

## Files
```
config.php              DB settings + session start
schema.sql              Tables, indexes, demo data
index.php               Browse & search
book.php                Book details + send swap request (modal)
my-books.php            Add / edit / hide / delete your books
requests.php            Incoming & sent requests, accept/decline/cancel/complete
register.php login.php logout.php
includes/functions.php  DB, auth, CSRF, flash, view helpers
includes/header.php footer.php
assets/app.js           Live search, modals, confirms, counters, cover preview
```

## Notes
- All SQL uses PDO prepared statements; all output is escaped.
- Accept/complete run inside transactions with row locks, so two owners can't double-swap the same book.
- Tailwind is loaded from the Play CDN for simplicity. For production, compile Tailwind with its CLI instead.
