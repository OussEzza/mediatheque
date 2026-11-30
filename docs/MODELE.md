# Data model

Subject 4: network of two media libraries (about 8,000 documents, 1,500 members in the brief; the demo data is smaller).

## Diagram

```mermaid
erDiagram
    SITE ||--o{ COPY : "owns (home_site)"
    SITE |o--o{ COPY : "is at (current_site)"
    SITE ||--o{ LOAN : "loan_site"
    SITE ||--o{ RESERVATION : "pickup_site"
    SITE ||--o{ TRANSFER : "from / to"
    WORK ||--|{ EDITION : "has"
    EDITION ||--|{ COPY : "has"
    EDITION ||--o{ CONTRIBUTION : "credits"
    CONTRIBUTOR ||--o{ CONTRIBUTION : "has role"
    MEMBERSHIP_PLAN ||--o{ USER : "subscribed by"
    USER ||--o{ LOAN : "borrows"
    COPY ||--o{ LOAN : "is lent in"
    USER ||--o{ RESERVATION : "queues"
    EDITION ||--o{ RESERVATION : "is reserved"
    COPY |o--o{ RESERVATION : "held copy"
    USER ||--o{ FINE : "owes"
    LOAN |o--o{ FINE : "causes"
    COPY ||--o{ TRANSFER : "moves"
    RESERVATION |o--o{ TRANSFER : "triggers"

    SITE { int id PK  string code UK  string name  string address }
    WORK { int id PK  string title  text description }
    EDITION { int id PK  int work_id FK  string isbn UK  string publisher  smallint publication_year  string language  string media_type  int replacement_price_cents }
    CONTRIBUTION { int id PK  int edition_id FK  int contributor_id FK  string role  smallint position }
    CONTRIBUTOR { int id PK  string name }
    COPY { int id PK  int edition_id FK  int home_site_id FK  int current_site_id FK  string barcode UK  string status  int version }
    MEMBERSHIP_PLAN { int id PK  string name UK  smallint max_loans  smallint loan_days  smallint max_renewals  smallint max_reservations  int late_fee_per_day_cents }
    USER { int id PK  string email UK  json roles  string password  string card_number UK  int plan_id FK  date membership_expires_at  bool active }
    LOAN { int id PK  int copy_id FK  int member_id FK  datetime loaned_at  datetime due_at  datetime returned_at  smallint renewal_count  int active_copy_id UK }
    RESERVATION { int id PK  int edition_id FK  int member_id FK  int pickup_site_id FK  string status  datetime created_at  int held_copy_id FK  datetime hold_expires_at  int active_edition_id }
    FINE { int id PK  int member_id FK  int loan_id FK  string reason  int amount_cents  datetime paid_at }
    TRANSFER { int id PK  int copy_id FK  int from_site_id FK  int to_site_id FK  string status }
```

## Main design choices

| Choice | Why |
|---|---|
| **Work → Edition → Copy** (three levels) | A work (a novel) can have several editions (publisher, ISBN, language). A copy is the physical item with a unique barcode. The catalogue reflects how libraries really work. |
| **Contribution** (edition, contributor, role, position) | Multiple authors, translators, illustrators, directors. The role is part of the link, not of the person (someone can be author on one book and illustrator on another). |
| **`User` = account for members and staff** | One table and one login. Roles (`ROLE_MEMBER`, `ROLE_LIBRARIAN`, `ROLE_ADMIN`) are a JSON list. Members have a plan and a card number, staff do not. |
| **Plan = rules as data** | Loan quota, loan duration, renewals, reservation quota and late fee all come from `membership_plan`. Changing a plan needs no code change. |
| **Money in integer cents** | No floating-point rounding errors. Fines store a snapshot amount: changing a plan later does not rewrite history. |
| **`copy.home_site` and `copy.current_site`** | A copy belongs to one site but can be at the other one (after a return or a transfer) or nowhere (on loan, in transit). |
| **`copy.version` (optimistic lock)** | Two librarians cannot both update the same copy concurrently without one of them being rejected. |
| **Derived unique keys on loan and reservation** | MySQL has no partial unique index. `loan.active_copy_id` is the copy id while the loan is open and NULL once returned; its UNIQUE index makes a double open loan impossible at the database level. `reservation.active_edition_id` plus `member_id` does the same for duplicate active reservations. |
| **Foreign keys use `RESTRICT`** | History (loans, fines) can never be orphaned by deleting a referenced row. |
| **Indexes** | On search and join paths: titles, `(edition_id, status)` for availability, `(member_id, returned_at)` for member screens, `due_at` for overdue lists, reservation queue order. |

## Business rules and where they are enforced

| Rule | Database | Application |
|---|---|---|
| One open loan per copy | UNIQUE `active_copy_id` | Loan service checks copy status inside a transaction with a pessimistic lock |
| One active reservation per member and edition | UNIQUE `(active_edition_id, member_id)` | Reservation service |
| Unique barcode, ISBN, email, card number | UNIQUE indexes | Validator `UniqueEntity` |
| Quotas, durations, renewals | Plan data | Services |
| Queue order (first come, first served) | Index on `(edition_id, status, created_at)` | Reservation service orders by `created_at, id` |