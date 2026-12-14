# Project Overview

## 1. Project Name

**Secret Draw** (working title)

## 2. Purpose

Secret Draw is a lightweight web application for organizing a remote Manito/Manita or Secret Santa exchange. The administrator manages the event and participants, while each participant receives a private, unique link that allows them to reveal their assigned recipient and view that person's wishlist.

The application is designed for small office, family, or group events where participants may be in different locations.

## 3. Objectives

- Allow an administrator to create and manage one or more events.
- Store each participant's real name, codename, and up to three wishlist items.
- Generate a unique, unguessable personal link for each participant.
- Generate a complete, fair assignment before distributing links.
- Prevent self-assignment and duplicate recipients.
- Allow each participant to reveal their result only once.
- Let a participant revisit their link to view the same result and wishlist.
- Allow the administrator to monitor draw completion and view all assignments.

## 4. User Roles

### Administrator

The administrator can:

- Sign in and sign out.
- Create, edit, open, and close events.
- Add, edit, and remove participants before assignment finalization.
- Enter each participant's real name and codename.
- Enter up to three wishlist items for each participant.
- Generate and copy individual participant links.
- Generate and finalize assignments.
- Monitor who has and has not revealed their result.
- View all assignments and wishlists.
- Export participant and assignment reports to CSV.
- Revoke or regenerate a participant link, subject to safe operational rules.

### Participant

Participants do not need an account or password. They can:

- Open their private personal link.
- See a welcome page showing their own codename.
- Reveal their preassigned recipient.
- See the recipient's codename and up to three wishlist items.
- Reopen the same link to view the same result and wishlist.

Participants cannot:

- View the event's participant directory.
- View another participant's wishlist unless that person is their assigned recipient.
- Change their assignment.
- Draw a second recipient.
- Access administrator pages.

## 5. Main Modules

1. Admin Authentication
2. Dashboard
3. Event Management
4. Participant Management
5. Wishlist Management
6. Personal Link and Token Management
7. Assignment Generation
8. Participant Draw and Reveal
9. Draw Monitoring
10. CSV Export and Audit Logging

## 6. Technology Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.2 or later |
| Database | SQLite 3 |
| Database access | PDO |
| Frontend | HTML5, CSS3, Bootstrap 5 |
| Interactivity | Vanilla JavaScript |
| Authentication | PHP Sessions |
| Randomness | PHP `random_int()` / `random_bytes()` |
| Web server | Apache or Nginx |
| Deployment | HTTPS-enabled PHP hosting |

A framework is not required for the first version. Keep the code modular using small service classes and shared includes.

## 7. High-Level Workflow

1. Administrator creates an event.
2. Administrator adds participants.
3. Administrator enters each participant's real name, codename, and three wishlist items.
4. System generates a unique personal token for each participant.
5. Administrator reviews the participant list and confirms it is complete.
6. System generates all assignments and validates the assignment set.
7. Administrator finalizes the assignments.
8. Administrator distributes each participant's personal link privately.
9. Participant opens their link and clicks the reveal button.
10. System records the reveal timestamp and displays the assigned recipient's codename and wishlist.
11. Administrator monitors completion and can view the full assignment report.

## 8. Key Design Decision: Pre-generated Assignments

Assignments must be generated as a complete set before participants draw. The draw button does not choose a random recipient. It reveals the participant's already-saved assignment.

This guarantees:

- No participant is assigned to themselves.
- Every participant gives to exactly one other participant.
- Every participant receives exactly one Manito/Manita.
- No recipient is assigned to more than one giver.
- The result does not depend on the order in which links are opened.

## 9. Wishlist Behavior

Each participant can have up to three wishlist items. For the initial release, the administrator enters these items during participant setup.

Wishlist visibility:

- Administrator: can view all wishlists.
- Participant before drawing: cannot view any recipient wishlist.
- Participant after drawing: can view only the wishlist belonging to their assigned recipient.
- Participant revisiting their link: can view the same recipient and wishlist again.

The MVP rule (decided) is that every participant must have exactly three non-empty wishlist items before assignments can be finalized.

## 10. MVP Scope

### Included

- One administrator account initially.
- Multiple events.
- Participant CRUD before finalization.
- Three wishlist fields per participant, stored in a separate table.
- Unique personal links.
- Pre-generated one-to-one assignments.
- One-time reveal with repeat viewing of the same result.
- Admin assignment monitoring.
- CSV export.
- Responsive participant interface.

### Not required for MVP

- Participant accounts.
- Email or SMS delivery.
- Public registration.
- Group or department restrictions.
- Multiple wishlist categories.
- Gift purchase integrations.
- Real-time chat or messaging.

## 11. Assumptions

- Each event has at least two participants.
- Every participant in an event participates in the same assignment pool.
- Every participant gives to exactly one other participant.
- The initial version does not support exclusions or couples/household restrictions.
- The administrator is trusted and can view all assignments.
- Personal links are private bearer credentials; anyone possessing a link may access that participant's result.

## 12. Success Criteria

The MVP is successful when an administrator can create an event, enter participants and wishlists, generate a valid assignment set, distribute personal links, and monitor draws—while each participant can reveal only their own fixed assignment and the assigned recipient's wishlist.
