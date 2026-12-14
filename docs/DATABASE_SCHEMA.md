# Database Schema

## 1. Overview

The initial schema uses six tables:

- `admin_users`: administrator credentials.
- `events`: event details and lifecycle state.
- `participants`: participant identity, personal token hash, assignment, and reveal timestamp.
- `wishlists`: up to three wishlist items per participant.
- `audit_log`: record of important admin actions.
- `rate_limits`: failed-attempt counters for invalid tokens and admin logins.

The assignment is stored as `participants.recipient_id`, which references another participant in the same event.

## 2. Entity Relationship Diagram

```mermaid
erDiagram
    ADMIN_USERS {
        INTEGER id PK
        TEXT username UK
        TEXT password_hash
        DATETIME created_at
    }

    EVENTS {
        INTEGER id PK
        TEXT event_name
        TEXT description
        TEXT status
        DATETIME finalized_at
        DATETIME created_at
        DATETIME updated_at
    }

    PARTICIPANTS {
        INTEGER id PK
        INTEGER event_id FK
        TEXT real_name
        TEXT codename
        TEXT token_hash UK
        INTEGER recipient_id FK
        DATETIME drawn_at
        DATETIME created_at
    }

    WISHLISTS {
        INTEGER id PK
        INTEGER participant_id FK
        INTEGER item_number
        TEXT item_name
        DATETIME created_at
    }

    EVENTS ||--o{ PARTICIPANTS : contains
    PARTICIPANTS ||--o{ WISHLISTS : has
    PARTICIPANTS ||--o| PARTICIPANTS : assigned_to
```

## 3. SQLite Schema

```sql
PRAGMA foreign_keys = ON;

CREATE TABLE admin_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_name TEXT NOT NULL,
    description TEXT,
    status TEXT NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'finalized', 'open', 'closed')),
    finalized_at DATETIME,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE participants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id INTEGER NOT NULL,
    real_name TEXT NOT NULL,
    codename TEXT NOT NULL,
    token_hash TEXT UNIQUE,
    recipient_id INTEGER,
    drawn_at DATETIME,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (event_id)
        REFERENCES events(id) ON DELETE CASCADE,

    FOREIGN KEY (recipient_id)
        REFERENCES participants(id) ON DELETE RESTRICT,

    UNIQUE (event_id, recipient_id),

    CHECK (recipient_id IS NULL OR recipient_id <> id)
);

CREATE TABLE wishlists (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    participant_id INTEGER NOT NULL,
    item_number INTEGER NOT NULL
        CHECK (item_number BETWEEN 1 AND 3),
    item_name TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (participant_id)
        REFERENCES participants(id) ON DELETE CASCADE,

    UNIQUE (participant_id, item_number)
);

CREATE INDEX idx_participants_event
    ON participants(event_id);

CREATE INDEX idx_participants_token
    ON participants(token_hash);

CREATE INDEX idx_participants_recipient
    ON participants(recipient_id);

CREATE INDEX idx_wishlists_participant
    ON wishlists(participant_id);

CREATE TABLE audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_id INTEGER,
    event_id INTEGER,
    participant_id INTEGER,
    action TEXT NOT NULL,
    detail TEXT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    -- No foreign keys on purpose: log rows must survive deletion of events/participants.
);

CREATE INDEX idx_audit_event
    ON audit_log(event_id, created_at);

-- scope: 'admin_login' or 'draw_token'. ip_hash = sha256(client IP + app secret), never the raw IP.
CREATE TABLE rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    scope TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_rate_limits_lookup
    ON rate_limits(scope, ip_hash, attempted_at);
```

## 4. Important Schema Notes

### Event status

- `draft`: participants and wishlists can be managed; assignments are not finalized.
- `finalized`: assignments have been generated and locked; links may be prepared for distribution.
- `open`: participants may reveal their assignments.
- `closed`: participant reveal access is disabled.

Only allow the transition from `draft` to `finalized` after validating the complete participant list and assignment mapping. Opening an event changes `finalized` to `open`.

### Participant assignment

- `recipient_id` is NULL before assignments are generated.
- Once finalized, it references the assigned participant.
- The recipient must belong to the same event.
- The `UNIQUE (event_id, recipient_id)` constraint prevents duplicate recipients within an event.
- The self-assignment CHECK prevents a participant from being assigned to themselves.

SQLite cannot enforce the same-event recipient rule with this simple foreign key alone. Validate it in the assignment service, and consider a trigger if database-level enforcement is desired.

### Wishlist limit

The `item_number` CHECK and unique constraint ensure that each participant can have at most one item in positions 1, 2, and 3. The application enforces the decided policy: exactly three non-empty items per participant before finalization.

### Token storage

Generate a token using:

```php
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);
```

Store only `$tokenHash`. Show `$token` to the administrator once when the link is generated. It cannot be reconstructed later; to replace a lost link, regenerate the token, which overwrites `token_hash` and invalidates the old link.

## 5. Useful Queries

### Participant list with draw status

```sql
SELECT
    p.id,
    p.real_name,
    p.codename,
    p.drawn_at,
    CASE
        WHEN p.drawn_at IS NULL THEN 'Pending'
        ELSE 'Drawn'
    END AS draw_status
FROM participants p
WHERE p.event_id = :event_id
ORDER BY p.real_name;
```

### Admin assignment report

```sql
SELECT
    giver.real_name AS giver_real_name,
    giver.codename AS giver_codename,
    recipient.real_name AS recipient_real_name,
    recipient.codename AS recipient_codename,
    giver.drawn_at
FROM participants giver
JOIN participants recipient
    ON recipient.id = giver.recipient_id
WHERE giver.event_id = :event_id
  AND recipient.event_id = giver.event_id
ORDER BY giver.real_name;
```

### Retrieve the assigned recipient's wishlist

```sql
SELECT
    recipient.codename,
    w.item_number,
    w.item_name
FROM participants giver
JOIN participants recipient
    ON recipient.id = giver.recipient_id
LEFT JOIN wishlists w
    ON w.participant_id = recipient.id
WHERE giver.id = :participant_id
ORDER BY w.item_number;
```

Only run the public equivalent after validating the personal token and confirming the participant has drawn or is being served their saved result.

## 6. Assignment Integrity Checks

Before finalization, verify:

- Participant count is at least two.
- Every participant has exactly one recipient.
- No participant is assigned to themselves.
- Every recipient belongs to the same event.
- Every participant appears exactly once as a recipient.
- No duplicate recipient exists.
- Every required wishlist is complete.
- All personal tokens are unique.

Run these checks inside the finalization workflow before changing the event status.
