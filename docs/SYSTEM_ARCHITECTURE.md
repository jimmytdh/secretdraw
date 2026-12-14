# System Architecture

## 1. Architecture Style

Use a lightweight, server-rendered PHP application with a simple service layer. SQLite is the single data store. No SPA framework or separate API server is required.

## 2. Main Components

### Presentation Layer

- Admin pages: dashboard, events, participants, assignments, reports.
- Public participant page: token validation, welcome screen, reveal screen, wishlist display.
- Bootstrap 5 responsive layout.

### Application Layer

- `AuthService`: admin login/session checks.
- `EventService`: event creation, status changes, finalization.
- `ParticipantService`: participant CRUD and validation.
- `WishlistService`: save and retrieve wishlist items.
- `TokenService`: generate, hash, validate, and revoke personal tokens.
- `AssignmentService`: generate and validate one-to-one assignments.
- `DrawService`: safely reveal an existing assignment and record `drawn_at`.
- `ReportService`: dashboard counts and CSV exports.

### Data Layer

- SQLite database accessed through PDO.
- Foreign keys enabled on every database connection.
- Prepared statements for all user-supplied values.
- Transactions for assignment generation and draw reveal.

## 3. Request Flow

### Admin request

1. Browser requests an `/admin` page.
2. Authentication middleware checks the PHP session.
3. Page/controller validates the request and CSRF token where applicable.
4. Service performs business logic.
5. PDO reads or writes SQLite.
6. Server returns rendered HTML or a redirect.

### Participant request

1. Participant opens `/draw/{token}`.
2. Server hashes the token and looks up the participant.
3. Server verifies that the event is finalized and open for participant access.
4. If not yet drawn, show the reveal action.
5. On reveal POST, use a transaction to verify state and set `drawn_at`.
6. Fetch only the assigned recipient's codename and wishlist.
7. Render the result.
8. On later visits, show the same saved assignment and wishlist.

## 4. Assignment Generation

Use a secure shuffle or derangement algorithm to generate a complete mapping.

Recommended method for a basic event:

1. Load all participant IDs for the event.
2. Require at least two participants.
3. Shuffle the IDs using a Fisher–Yates shuffle powered by `random_int()`.
4. Pair each participant with the next ID in the shuffled sequence, wrapping the last participant to the first.
5. Validate that no participant is assigned to themselves and that every recipient appears exactly once.
6. Save the mapping in a single database transaction.
7. Mark the event as finalized only after all assignments are saved successfully.

A cyclic mapping from a uniformly shuffled participant order produces a valid no-self-assignment permutation. It does not produce every possible derangement with equal probability, but it is suitable for a typical small event. If mathematically uniform sampling across all derangements is a requirement, implement a dedicated uniform derangement sampler and test it separately.

Never use `ORDER BY RANDOM()` or a click-time random query to assign individual participants.

## 5. Draw Reveal Atomicity

The reveal action must be a POST request protected by a CSRF token.

Within a transaction:

- Re-read the participant and assignment state.
- Verify the event is finalized and open.
- Verify `recipient_id` is present.
- Set `drawn_at` only if it is currently NULL.
- Commit.
- Read the same fixed recipient and their wishlist.

If two requests arrive at nearly the same time, the database update must ensure the timestamp is written at most once. Use a conditional update such as `UPDATE participants SET drawn_at = CURRENT_TIMESTAMP WHERE id = :id AND drawn_at IS NULL`, then inspect the affected row count. Whether the update changed a row or the participant had already drawn, return the same fixed assignment to the authorized token holder.

## 6. Security Boundaries

- Store personal tokens as SHA-256 hashes, never plaintext.
- Use HTTPS for all participant and admin traffic.
- Do not put recipient IDs, codenames, or wishlist values in personal URLs.
- Do not expose all participants or assignments through public endpoints.
- Validate that the recipient belongs to the same event as the giver.
- Protect admin actions with session authentication and CSRF tokens.
- Use `password_hash()` and `password_verify()` for administrator credentials.
- Regenerate the session ID after successful admin login.
- Apply output escaping with `htmlspecialchars()`.
- Keep SQLite and configuration files outside the public web root where possible.
- Restrict database file permissions to the PHP process.
- Rate-limit repeated invalid token requests if the application is exposed publicly.

## 7. Suggested Directory Structure

```text
secret-draw/
├── admin/
│   ├── dashboard.php
│   ├── events/
│   ├── participants/
│   ├── assignments.php
│   └── reports.php
├── public/
│   ├── index.php
│   ├── draw.php
│   └── assets/
├── app/
│   ├── Controllers/
│   ├── Services/
│   ├── Repositories/
│   └── Views/
├── config/
│   ├── app.php
│   └── database.php
├── includes/
│   ├── auth.php
│   ├── csrf.php
│   └── helpers.php
├── storage/
│   └── secret-draw.sqlite
└── README.md
```

Configure the web server document root to point to `public/`. Do not expose `app/`, `config/`, or `storage/`.

## 8. Deployment Notes

- Enable PHP PDO SQLite extension.
- Enable SQLite foreign keys using `PRAGMA foreign_keys = ON` for each connection.
- Ensure the database directory is writable by the PHP process.
- Back up the SQLite database before schema changes and before assignment finalization.
- Use HTTPS and a valid TLS certificate.
- Disable PHP error display in production and log errors privately.
- Set secure, HttpOnly, and SameSite cookie attributes.
