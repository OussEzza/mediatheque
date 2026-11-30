# Médiathèque — Media Library Network (Symfony 7.4 + MySQL 8)

Web application for managing a **two-site media library network** (books, comics, DVDs), built for the **PFE Challenge EMC (Subject 4)**.

**Status:** Levels 1 through 5 implemented and verified.

---

## What Is Implemented

### Level 1 — Domain Model & Back-Office
- **Three-level catalogue:** `Work` -> `Edition` (ISBN-13, publisher, year, language, media type, replacement price) -> `Copy` (barcode, `homeSite`, `currentSite`, status, optimistic lock version).
- **Credits with roles:** `Contribution` links `Edition` and `Contributor` with `role` (`author`, `translator`, `illustrator`, `director`, `actor`) and `position`.
- **Subscriptions & accounts:** `User` (`ROLE_MEMBER`, `ROLE_LIBRARIAN`, `ROLE_ADMIN`), `MembershipPlan` (quotas, loan duration, renewals, daily late fee in cents).
- **Realistic demo fixtures:** 2 sites (Agadir Centre-Ville & Anza), 3 plans, ~232 copies across 61 editions, 64 accounts, open/overdue/past loans, a FIFO reservation queue, fines, a transfer, and lost/damaged examples.
- **EasyAdmin 5 Back-office (`/admin`):** KPI dashboard + CRUD management for catalogue, members, sites, plans, and read-only audit views for circulation records.

### Level 2 — Business Rules, Concurrency & Tests
- **Plan-driven quotas & durations:** loan and reservation limits and due dates computed from `MembershipPlan`.
- **Eligibility guards:** blocks deactivated accounts, expired memberships, and members with unpaid fines (unblocked automatically once fines are paid).
- **Concurrency safety:** transactions + pessimistic write locks (`LockMode::PESSIMISTIC_WRITE`) on `Copy`, backed by database unique constraints (`uniq_loan_active_copy`, `uniq_reservation_active`).
- **FIFO reservation queue:** returns automatically hold copies for the first waiting member (7-day window) or trigger an inter-site `Transfer`; cancellations and expirations (`app:reservations:expire`) promote the next member in queue.
- **Renewals:** refused when a waiting queue exists, when `maxRenewals` is reached, or when overdue.
- **Penalties & incidents:** late returns compute `daysLate * lateFeePerDayCents`; lost copies close the loan and bill replacement price; damaged returns bill damage fines and skip the reservation queue.
- **Librarian Circulation Desk (`/admin/circulation`):** checkout, return (normal or damaged), renewals, lost declarations, fine payments, inter-site transfers, and hold expiration.

### Level 3 — Product & Dashboards
- **Public Catalogue (`/`, `/catalogue`, `/catalogue/{id}`):** search by title, work, ISBN, publisher, or contributor; filters by media type, site, and live availability; pagination and edition detail with other editions of the same work.
- **Member Space (`/account`):** quota summary cards, current loans with self-renewal, active reservations with live queue position and cancellation, fines, and loan history (with strict ownership and CSRF checks).
- **Statistics Dashboard (`/admin/stats`):** overall rotation rate, rotation by media type and by site, monthly loan volume (last 6 months), top 15 most borrowed editions, and documents never borrowed.

### Level 4 — Open Library Integration
- **ISBN Import (`/admin/import-isbn`):** fetches book metadata from Open Library (`/api/books`, single ISBN or batch up to 50) with canonical ISBN-10 -> ISBN-13 normalization and optional copy creation.
- **Local-wins merge:** existing editions never have populated fields overwritten; blank fields are enriched and discrepancies are reported for review.

### Level 5 — Docker Packaging & Documentation
- One-command Docker Compose stack (`PHP 8.3 + Apache`, `MySQL 8.4`), automatic migrations and demo fixtures, and step-by-step [`INSTALL.md`](INSTALL.md).

---

## Automated Tests

**37 PHPUnit tests (156 assertions)** covering domain services, database constraints, EasyAdmin RBAC, CSRF protection, IDOR ownership enforcement, statistics metrics, and mocked Open Library imports.

---

## Quick Start

```bash
cp .env.example .env.local
# Edit .env.local with your own APP_SECRET and MySQL passwords
docker compose --env-file .env.local up -d --build
```

Open **[http://localhost:8080](http://localhost:8080)**. Full setup instructions and demo credentials are in [`INSTALL.md`](INSTALL.md).

---

## Documentation

- [`INSTALL.md`](INSTALL.md) — prerequisites, Docker startup, demo accounts, tests, troubleshooting
- [`docs/MODELE.md`](docs/MODELE.md) — Mermaid ER diagram, design choices, DB & service invariants
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — dated decision log and justified answers to the brief's questions

---

## What Could Be Added Next

- Scheduled cron / Symfony Scheduler to run `app:reservations:expire` automatically every night and email members when a reserved copy becomes `ready`.
- Barcode scanner / printable member card & receipt PDFs.
- Pagination on the statistics never-borrowed table for larger 8,000+ document catalogues.