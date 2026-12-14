# Development Phases

Build Secret Draw incrementally. Each phase should be tested before moving to the next.

## Phase 1 — Project Foundation

### Tasks

- [x] Create the PHP project structure.
- [x] Configure PHP PDO SQLite.
- [x] Create the SQLite database.
- [x] Enable foreign keys on every database connection.
- [x] Create the initial schema.
- [x] Add reusable layout files and helper functions.
- [x] Configure application settings and error logging.

### Deliverables

- [x] Application loads successfully.
- [x] Database connection works.
- [x] Tables and indexes are created.
- [x] Errors are logged without exposing sensitive details in production.

### Acceptance checks

- [x] Application can insert and retrieve a test event.
- [x] SQLite foreign keys are enabled.
- [x] Database file is not publicly accessible.

## Phase 2 — Admin Authentication

### Tasks

- [x] Create initial administrator account securely.
- [x] Implement login and logout.
- [x] Use `password_hash()` and `password_verify()`.
- [x] Regenerate session ID after login.
- [x] Protect admin pages.
- [x] Add CSRF token generation and validation.
- [x] Configure secure session cookie attributes.

### Deliverables

- [x] Secure admin login and protected admin area.

### Acceptance checks

- [x] Unauthenticated users cannot access admin pages.
- [x] Invalid passwords are rejected.
- [x] Logout destroys the session.
- [x] CSRF-protected actions reject missing or invalid tokens.

## Phase 3 — Event and Participant Management

### Tasks

- [x] Create, view, edit, and close events.
- [x] Add participants to an event.
- [x] Capture real name and codename.
- [x] Add up to three wishlist items.
- [x] Validate duplicate or missing participant data.
- [x] Generate each participant's random token.
- [x] Store token hashes, not plaintext tokens.
- [x] Provide a copy-link action for the administrator.
- [x] Allow participant edits and deletion only while the event is a draft.

### Deliverables

- [x] Complete event and participant administration.

### Acceptance checks

- [x] Participant belongs to the correct event.
- [x] Wishlist positions are unique and limited to 1–3.
- [x] Token values are unguessable and unique.
- [x] Draft participants can be edited.
- [x] Finalized event participants cannot be modified through normal admin forms.

## Phase 4 — Assignment Engine

### Tasks

- [x] Validate minimum participant count.
- [x] Validate required wishlist completion.
- [x] Implement secure shuffle and assignment mapping.
- [x] Prevent self-assignment.
- [x] Prevent duplicate recipients.
- [x] Confirm every participant is assigned exactly once.
- [x] Save all assignments in a single database transaction.
- [x] Mark event as finalized only after successful validation and persistence.
- [x] Prevent normal regeneration after finalization.

### Deliverables

- [x] Reliable one-to-one assignment engine.

### Acceptance checks

- [x] Test events with 2, 3, 4, 5, and larger participant counts.
- [x] No self-assignment occurs.
- [x] Every participant gives to one recipient.
- [x] Every participant receives one giver.
- [x] A failed generation leaves no partial assignments.
- [x] Repeated requests cannot overwrite finalized assignments.

## Phase 5 — Participant Draw and Wishlist Reveal

### Tasks

- [x] Build `/draw/{token}` participant route.
- [x] Validate token by hashing it and looking up the hash.
- [x] Display the participant's own codename.
- [x] Display a reveal button when the event is open and participant has not drawn.
- [x] Process reveal using POST and CSRF protection.
- [x] Set `drawn_at` atomically.
- [x] Show the assigned recipient's codename.
- [x] Show only that recipient's wishlist.
- [x] On later visits, show the same saved result.
- [x] Add invalid, closed-event, and unavailable-link screens.
- [x] Rate-limit invalid token attempts using `rate_limits`; closed events still show saved results to participants who already drew.

### Deliverables

- [x] Mobile-friendly personal draw experience.

### Acceptance checks

- [x] Invalid tokens are rejected.
- [x] A participant cannot reveal before the event is open.
- [x] The first reveal records a timestamp.
- [x] Repeated requests show the same recipient.
- [x] Concurrent requests cannot create a second assignment.
- [x] Public pages never expose other participants' details or wishlists.

## Phase 6 — Admin Monitoring and Reports

### Tasks

- [x] Dashboard totals: participants, drawn, pending.
- [x] Participant search and status filters.
- [x] Assignment table showing giver and recipient.
- [x] Wishlist viewing in admin.
- [x] CSV export for participant list and assignments.
- [x] Link status and token regeneration controls.
- [x] Audit log (`audit_log` table) for important administrative actions, including token regeneration.
- [x] Rate-limit failed admin logins (also built in Phase 2 alongside login).

### Deliverables

- [x] Complete event monitoring and reporting.

### Acceptance checks

- [x] Dashboard counts match database records.
- [x] Assignment report includes every participant once.
- [x] CSV output is correctly escaped.
- [x] Admin-only information is not available publicly.

## Phase 7 — Testing and Deployment

### Tasks

- [x] Test normal and edge-case workflows.
- [x] Test simultaneous reveal requests.
- [x] Test invalid and revoked tokens.
- [x] Test event state transitions.
- [x] Test backup and restore.
- [ ] Configure production HTTPS.
- [ ] Restrict storage and database access.
- [x] Disable public error display.
- [x] Configure logging and database backups.

### Deliverables

- [ ] Production-ready Secret Draw MVP.

### Acceptance checks

- [x] All business rules pass.
- [ ] No database or configuration files are web-accessible.
- [ ] HTTPS is enforced.
- [x] Backup can be restored successfully.

## Suggested Build Order

- [ ] 1. Database and configuration.
- [ ] 2. Admin authentication.
- [ ] 3. Event CRUD.
- [ ] 4. Participant CRUD and wishlist form.
- [ ] 5. Token generation and link copying.
- [ ] 6. Assignment generation and finalization.
- [ ] 7. Participant reveal page.
- [ ] 8. Wishlist reveal.
- [ ] 9. Admin dashboard and reports.
- [ ] 10. Security testing and deployment.
