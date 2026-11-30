# Decision log

Dated journal of decisions and assumptions. Answers to the subject's "Questions to settle" are marked **Q**.

## 2026-11-30: project set-up

- **Subject chosen: 4, media libraries.** The rules (quotas, queue, renewals, penalties) are expressive but algorithmically simple, so tests are easy to write and the schedule is realistic for a two-day challenge. The external API (Open Library) needs no key.
- **Stack:** Symfony 7.4, PHP 8.3, MySQL 8.4, Doctrine ORM and migrations, Twig, EasyAdmin for the back-office.
- **Git workflow:** `main` holds stable releases only (merged from `develop` at the end of each level). `develop` is the integration branch. One short-lived branch per topic (`feat/*`, `docs/*`, `chore/*`, `test/*`). Merges use `--no-ff`; no squash, no rebase, no force-push, so the history stays intact.
- **Docker from day 1:** the challenge requires a one-command install, so everything runs in containers. `vendor/` and `var/` live in named volumes, because the Windows bind mount is far too slow for Composer and the cache.
- **Secrets:** only `.env.example` (placeholders) is committed. Real values live in `.env.local`, which is git-ignored and passed to Docker Compose with `--env-file`.
- **Money:** integer cents everywhere (no floats).
- **Time zone:** PHP runs in `Africa/Casablanca`.

## 2026-11-30: answers to the subject's questions

**Q1. Are two editions of the same novel the same work?**
Yes. A `Work` is the intellectual work; an `Edition` is a published version (publisher, ISBN, year, language). Copies belong to an edition. Reservations are made per edition, because a member usually wants a given book or language; the work link lets the catalogue group editions. A translation in another language is a new edition of the same work.

**Q2. Can a member reserve a document available only on the other site?**
Yes. The member picks a pick-up site. If a copy is on a shelf at the other site, a `Transfer` is created and the copy travels there (status `in_transit`, then `on_hold` on arrival). A reservation is only useful when no copy is available at the pick-up site; if one is available there, the member simply borrows it.

**Q3. How long is a returned, reserved document held?**
7 days at the pick-up site, counted from the moment it becomes ready. After that the reservation expires, and the copy goes to the next person in the queue, or back to the shelf if the queue is empty. The duration is a constant in one place and can later move to configuration.

**Q4. How are multiple authors, translators and illustrators represented?**
With `Contribution` (edition, contributor, role, position). The role belongs to the link, so one person can be author of one book and illustrator of another. `position` fixes the display order. Contributions are attached to the edition, not the work, because translators and illustrators are edition-specific and Open Library returns credits per edition.

**Q5. What if Open Library returns incomplete or different data?**
The local catalogue always wins. The import never overwrites a field a librarian already filled in. It only fills empty fields. Differences are listed in the import report so a librarian can review them. If an ISBN is not found or the service is down, the librarian is told and can create the edition manually. Imports are idempotent (same ISBN, same edition).

## 2026-11-30: additional assumptions

- **Late fee** = whole days late x the plan's daily fee. The fee is stored as a snapshot on the `Fine` when the loan is closed.
- **Lost copy:** status `lost`, the open loan is closed, and a fine equal to the edition's replacement price is created.
- **Damaged copy:** status `damaged`, and a fine with an amount entered by the librarian.
- **Renewal:** refused when anyone is waiting for the edition, when the plan's renewal limit is reached, or when the loan is overdue.
- **A member with unpaid fines, an expired membership or a deactivated account cannot borrow.**
- **Account model:** one `User` table for members and staff (see MODELE.md).
- **Desk-only registration (no public `/register`):** in a physical municipal media library, accounts require ID verification, assignment of a library card number (`ADH…`), and selection of a subscription plan (`Découverte`, `Standard`, `Premium`). Staff open and manage member accounts in the back-office (`/admin/user`) so anonymous visitors cannot self-assign borrowing quotas.

## 2026-11-30: Level 2 circulation rules refined

- **Renewal base date:** renewing a loan adds the plan's `loanDays` onto the current `dueAt` (not from today's date), so renewing early does not penalise the member.
- **Damaged return vs waiting queue:** a copy returned damaged is set to `damaged` and **not** allocated to the waiting reservation queue; the queue waits for the next intact copy or a librarian's manual repair/replacement.
- **Inter-site returns:** a copy returned at the other site stays `available` at `current_site` (unless a waiting reservation pulls it immediately via a `Transfer`); `home_site` preserves ownership for reporting and rebalancing.
- **Concurrency:** `LoanService::borrow`, `returnCopy`, `declareLost`, `ReservationService::reserve`, `cancel`, `expireOverdueHolds`, and `TransferService::create`, `receive` all wrap state transitions inside Doctrine transactions with `LockMode::PESSIMISTIC_WRITE` on the `Copy`, backed by MySQL unique indexes (`uniq_loan_active_copy`, `uniq_reservation_active`).
- **Expiring holds:** `php bin/console app:reservations:expire` (and the button on `/admin/circulation`) expires holds past 7 days and immediately reassigns the copy to the next member in queue.

## 2026-11-30: Level 4 Open Library ISBN import

- **Canonical ISBN-13 normalization:** inputs are stripped of spaces/hyphens, validated with ISBN-10/ISBN-13 checksums, and ISBN-10 values are converted to canonical `978…` ISBN-13 before querying and persisting. This prevents duplicates when the same book is entered once as ISBN-10 and once as ISBN-13.
- **Batching and resilience:** Open Library `/api/books` is called in chunks of 20 bibkeys (`timeout: 10s`, explicit `User-Agent`). HTTP or transport failures produce per-item `error` rows in the import report without crashing the page or partial-writing.
- **Local-wins merge (Q5):** existing editions keep every non-empty local field (`title`, `publisher`, `publicationYear`, `coverUrl`, contributors). Only blank fields are enriched, and conflicting remote values are listed in the import report for librarian review.

## 2026-11-30: Level 5 Docker packaging and clean-slate verification

- **Apache `FallbackResource /index.php`:** configured in `docker/apache-symfony.conf` so Symfony routes (`/catalogue`, `/login`, `/admin`, `/account`) resolve cleanly without `.htaccess` or `AllowOverride All`, while static assets (`/css/*`, `/bundles/*`) continue to be served directly.
- **Isolated test database:** `docker/mysql-init/01-test-database.sql` provisions `mediatheque_test` on fresh container initialization with grants scoped strictly to that database.
- **Clean-slate verification:** validated via `docker compose --env-file .env.local down -v && docker compose --env-file .env.local up -d --build` (automatic Composer install, DB wait, migrations, and deterministic fixtures), confirming HTTP 200 on `/`, `/catalogue`, `/login`, and `/css/app.css`.


