# Secret Draw — Project Documentation

A lightweight, private Manito/Manita (Secret Santa) assignment web application built with PHP and SQLite.

## Documentation

1. [Project Overview](PROJECT_OVERVIEW.md)
2. [System Architecture](SYSTEM_ARCHITECTURE.md)
3. [Database Schema](DATABASE_SCHEMA.md)
4. [Development Phases](DEVELOPMENT_PHASES.md)
5. [Business Rules](BUSINESS_RULES.md)
6. [API Documentation](API_DOCUMENTATION.md)
7. [Deployment](DEPLOYMENT.md)

## Core concept

An administrator creates an event, adds participants, records each participant's real name, codename, and up to three wishlist items, then generates a unique personal link for each participant. Assignments are generated and finalized before links are distributed. Each participant can reveal their assigned recipient once; later visits show the same result and that recipient's wishlist.

## Suggested stack

- PHP 8.2+
- SQLite 3 with PDO
- Bootstrap 5
- Vanilla JavaScript
- Apache or Nginx
- PHP sessions for admin authentication

## Important implementation note

Generate the complete assignment mapping before participants draw. A participant's click only reveals their already-generated assignment; it must never trigger a new random selection.
