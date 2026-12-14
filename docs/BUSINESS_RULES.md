# Business Rules

This document defines the rules that the application must enforce.

## 1. Event Rules

1. An event must have a name.
2. An event starts in `draft` status.
3. Participants and wishlists can be edited only while the event is in draft.
4. An event requires at least two participants before assignment generation.
5. Assignments must be generated and validated before the event can be finalized.
6. Once finalized, assignments and participant membership are locked.
7. An event must be opened before participants can reveal their results.
8. A closed event does not accept new reveal actions.
9. Reopening a closed event is not supported in the MVP. Closing is final for reveals; assignments are never changed.

## 2. Participant Rules

1. Every participant belongs to exactly one event.
2. Every participant must have a real name.
3. Every participant must have a codename.
4. Every participant receives one unique personal link.
5. Personal links must use cryptographically secure random tokens.
6. The database stores only the SHA-256 token hash.
7. A participant cannot access another participant's personal record using their own token.
8. A participant cannot change their assignment.

## 3. Wishlist Rules

1. Each participant can have up to three wishlist items.
2. Each item has a position from 1 to 3.
3. A participant cannot have two entries in the same position.
4. Wishlist items must not be blank.
5. MVP policy (decided): every participant must have exactly three non-empty wishlist items before finalization. Finalization is blocked otherwise.
6. Only the administrator can manage wishlists.
7. A participant can see only the wishlist of their assigned recipient, and only after the reveal is available.
8. Wishlist data must not be embedded in public participant listings or exposed before authorization.

## 4. Assignment Rules

1. Every participant must be assigned exactly one recipient.
2. A participant cannot be assigned to themselves.
3. A participant cannot be assigned to more than one giver.
4. Every participant must appear exactly once as a recipient.
5. Giver and recipient must belong to the same event.
6. The complete assignment set must be generated before links are distributed.
7. Assignments must be saved in one database transaction.
8. Assignment generation must not happen when a participant clicks the reveal button.
9. Finalized assignments cannot be regenerated through normal application workflows.
10. Administrative correction, if ever required, must be an explicit exceptional process, audited, and completed before any participant has revealed a result.

## 5. Draw and Reveal Rules

1. Only a valid personal token can access a participant draw page.
2. The event must be open before reveal.
3. The participant can trigger the reveal action only once.
4. The reveal action records `drawn_at` only if it is NULL.
5. The result is the pre-generated recipient, not a new random selection.
6. Subsequent visits show the same recipient and wishlist.
7. Repeated or concurrent requests must not change the assignment.
8. The public interface displays the recipient's codename, not their real name.
9. The participant's own real name and other participants' details are not disclosed.
10. After an event is closed, a participant who already revealed can still reopen their link and see the same saved result. A participant who had not revealed sees only the event-closed message and no recipient data.

## 6. Administrator Rules

1. Admin pages require authentication.
2. Passwords must be stored using a secure password hash.
3. State-changing admin actions require CSRF protection.
4. Admin can view all participants, wishlists, assignments, and draw timestamps.
5. Participant changes after finalization must be blocked.
6. Token regeneration must invalidate the old token immediately by overwriting `token_hash`. It is allowed while the event is `draft`, `finalized` or `open`, and the new link is shown to the admin only once. A participant's `drawn_at` and assignment are unaffected. This is also the recovery path for a lost link.
7. Important actions are recorded in the `audit_log` table: login success/failure, event create/edit/finalize/open/close, participant add/update/delete, token regeneration and CSV export. Never log raw tokens.

## 7. Privacy and Security Rules

1. Use HTTPS.
2. Use prepared SQL statements.
3. Escape output before rendering HTML.
4. Keep SQLite outside the public web root.
5. Do not expose personal tokens in logs.
6. Do not expose recipient or wishlist data in HTML before reveal.
7. Rate-limit invalid token attempts and failed admin logins per client IP using the `rate_limits` table: after 10 failures in 15 minutes, return a generic HTTP 429 page until the window expires.
8. Do not rely on hiding buttons as the only authorization control; enforce every rule server-side.
