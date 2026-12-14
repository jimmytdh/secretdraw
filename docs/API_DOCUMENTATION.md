# API and Route Documentation

The first version can use ordinary PHP page routes and POST handlers rather than a separate REST API. Keep handlers under the application layer and return JSON only where useful for asynchronous frontend actions.

## 1. Route Summary

| Method | Route | Access | Purpose |
|---|---|---|---|
| GET | `/admin/login` | Public | Show admin login |
| POST | `/admin/login` | Public | Authenticate admin |
| POST | `/admin/logout` | Admin | End admin session |
| GET | `/admin/dashboard` | Admin | Dashboard |
| GET/POST | `/admin/events` | Admin | List/create events |
| GET/POST | `/admin/events/{id}/edit` | Admin | Edit draft event |
| GET | `/admin/events/{id}/participants` | Admin | List participants |
| POST | `/admin/events/{id}/participants` | Admin | Add participant and wishlist |
| POST | `/admin/participants/{id}/update` | Admin | Update draft participant |
| POST | `/admin/participants/{id}/delete` | Admin | Delete draft participant |
| POST | `/admin/events/{id}/generate-assignments` | Admin | Generate and finalize assignments |
| POST | `/admin/participants/{id}/regenerate-token` | Admin | Replace token, invalidate old link, show new link once |
| POST | `/admin/events/{id}/open` | Admin | Open event for reveals |
| POST | `/admin/events/{id}/close` | Admin | Close event |
| GET | `/admin/events/{id}/assignments` | Admin | View full assignment report |
| GET | `/admin/events/{id}/export.csv` | Admin | Export report |
| GET | `/draw/{token}` | Token holder | Show personal draw page |
| POST | `/draw/{token}/reveal` | Token holder | Record reveal and show saved result |

All state-changing routes must use POST, validate authorization, and validate CSRF tokens where a session-based form is used. For participant links, use a short-lived session or a per-form CSRF nonce as appropriate; do not treat the secret URL itself as protection against cross-site request forgery.

## 2. Admin: Create Event

**POST** `/admin/events`

Example form fields:

```text
event_name
description
csrf_token
```

Validation:

- `event_name` is required.
- `description` is optional.
- New event status is `draft`.

Success: redirect to the event details or participant management page.

## 3. Admin: Add Participant

**POST** `/admin/events/{id}/participants`

Example fields:

```text
real_name
codename
wishlist[1]
wishlist[2]
wishlist[3]
csrf_token
```

Validation:

- Event exists and is in draft status.
- Real name and codename are non-empty.
- Wishlist items follow the configured policy.
- Each wishlist item is trimmed and length-limited.
- Generate a unique token using `random_bytes(32)`.
- Store only the SHA-256 token hash.

The raw token is used to construct the participant link and should be shown to the administrator only when generated. If it is not stored in recoverable form, a lost link requires token regeneration.

## 4. Admin: Generate Assignments

**POST** `/admin/events/{id}/generate-assignments`

Preconditions:

- Admin is authenticated.
- Event is in draft status.
- Event has at least two participants.
- Every participant has exactly three non-empty wishlist items.
- No participant is missing a valid token.

Processing:

1. Begin transaction.
2. Load participant IDs for the event.
3. Generate a valid one-to-one no-self-assignment mapping.
4. Validate the entire mapping.
5. Save each `recipient_id`.
6. Set event status to `finalized` and set `finalized_at`.
7. Commit transaction.

On any error, roll back the entire transaction.

This endpoint must not be callable again after finalization.

## 4a. Admin: Regenerate Token

**POST** `/admin/participants/{id}/regenerate-token`

Preconditions: admin authenticated, CSRF valid, event is `draft`, `finalized` or `open`.

Processing: generate a new token with `random_bytes(32)`, overwrite `token_hash` (the old link stops working immediately), write an `audit_log` entry, and show the new link once. Assignment and `drawn_at` are unchanged.

## 5. Admin: Open Event

**POST** `/admin/events/{id}/open`

Preconditions:

- Admin is authenticated.
- Event is `finalized`.
- Every participant has a recipient.
- Assignment integrity checks pass.

Effect: set status to `open`.

## 6. Participant: View Draw Page

**GET** `/draw/{token}`

Processing:

1. Validate token format.
2. Compute `hash('sha256', $token)`.
3. Find participant by `token_hash`.
4. Confirm the event is open, or the event is closed and the participant has already drawn (they may always re-view their saved result). A participant who has not drawn on a closed event sees only the closed message.
5. If not drawn, display the participant's codename and reveal action.
6. If already drawn, display the same recipient codename and recipient wishlist.

Do not include recipient details or wishlist data in the initial page source when the participant has not yet drawn.

## 7. Participant: Reveal Assignment

**POST** `/draw/{token}/reveal`

Request:

```text
csrf_token
```

Processing:

1. Validate token and reveal request.
2. Start transaction.
3. Reload participant and event state.
4. Confirm event is open.
5. Confirm the participant has a saved recipient.
6. Execute a conditional update:

```sql
UPDATE participants
SET drawn_at = CURRENT_TIMESTAMP
WHERE id = :participant_id
  AND drawn_at IS NULL;
```

7. Commit transaction.
8. Retrieve the same preassigned recipient and that recipient's wishlist.
9. Render the result.

If `drawn_at` was already set, do not create or change any assignment. Return the same saved result.

## 8. Public Response Shape

If using JSON for the reveal action, return only the authorized participant's result:

```json
{
  "success": true,
  "drawn": true,
  "recipient": {
    "codename": "Panda"
  },
  "wishlist": [
    {
      "item_number": 1,
      "item_name": "Tumbler"
    },
    {
      "item_number": 2,
      "item_name": "Wireless Earbuds"
    },
    {
      "item_number": 3,
      "item_name": "Coffee Gift Set"
    }
  ]
}
```

Never return the recipient's real name, participant ID, token, or the full assignment list to a participant.

## 9. Error Handling

| Situation | Expected behavior |
|---|---|
| Invalid token | Show generic invalid-link page |
| Event still draft/finalized | Show draw-not-open message |
| Event closed and not drawn | Show event-closed message |
| Participant already drawn | Show same saved result |
| Missing assignment | Log integrity error; do not reveal |
| Invalid CSRF token | Reject request |
| Too many invalid tokens or logins from one IP | Record in `rate_limits`; after 10 failures in 15 minutes return a generic 429 page |
| Database failure | Roll back and show a generic error |
| Participant not found | Show generic invalid-link page |

Avoid revealing whether a guessed token is close to a valid token. Keep public error messages generic.
