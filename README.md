# Senior Care & Neighborly Assistance Network (SC-NAN)

## Project Overview & System Purpose
SC-NAN is a senior-friendly web application that connects **Seniors** and approved **Pals** to deliver requested services (errands, meal help, transportation, technology help, etc.).

The system includes:
1. A **service request workflow** (visit lifecycle).
2. **Verified Pal** onboarding using KYC + background checks.
3. A **SilverPoints ledger** (transaction history) driven by task complexity and senior subscription tier.
4. Safety features such as **Panic Button escalation** and **Welfare Check** triggers.
5. An accessibility-focused UI (large text + high contrast) suitable for senior users.

## User Roles
1. **Primary Senior**
   - Can create service requests.
   - Can trigger the Panic Button for a visit.
2. **Family Proxy**
   - Can create service requests on behalf of a senior.
   - Can trigger the Panic Button for a visit.
3. **Verified Pal**
   - Verified via:
     - `users.kyc_status = verified`
     - Latest `background_checks.status = passed`
   - Can accept visits, start them (move to `live`), and complete them.

> Note: Authentication/session login is not implemented in this scaffold. Role checks for JSON/automation can be added later.

## Architecture (MVC + Pure PHP OOP)
This project follows an MVC-style structure with:
- `public/index.php` as the front controller + route switch.
- `controllers/*` for request handling.
- `models/*` for domain logic (personas, visit state machine, SilverPoints engine, CRUD data access).
- `views/*` for PHP templates.

No heavy frameworks are used (no Laravel/Symfony).

## Directory Structure
- `models/`
- `views/`
- `controllers/`
- `config/`
- `public/`
- `assets/`

## Setup Instructions

### 1. Create the database
1. Start MySQL.
2. Import `database.sql` (or `config/schema.sql`, both are kept in sync).

The schema creates tables including:
- `users`
- `background_checks`
- `services`
- `skill_badges`
- `user_skill_badges`
- `visits`
- `silver_points_ledger`
- `escrow_holds`

### 2. Configure database connection
Edit the following or set environment variables:
- `config/config.php`

Supported environment variables:
- `DB_HOST` (default `127.0.0.1`)
- `DB_PORT` (default `3306`)
- `DB_NAME` (default `senior_care_system`)
- `DB_USER` (default `root`)
- `DB_PASS` (default empty)
- `BASE_URL` (default auto-detected)

### 3. Run on XAMPP
1. Copy/move this project folder into XAMPP `htdocs` as `senior_care_system/`.
2. Start Apache + MySQL.
3. Open:
   - `http://localhost/senior_care_system/`

## CRUD Coverage (Course Requirement)
This scaffold provides working CRUD endpoints + views for:
- `users`
- `visits` (including lifecycle transitions: requested → accepted → live → completed)
- `services`
- `skill_badges` (+ assignment to users)
- `background_checks`
- `silver_points_ledger` (manual CRUD for course/testing; engine writes ledger entries during lifecycle transitions)
- `escrow_holds` (manual CRUD for course/testing; escrow is also managed automatically)

## Future Work
Next steps typically include:
- adding session-based authentication (Senior/Proxy/Pal login)
- tightening safety escalation workflows (panic -> pending/escalated/resolved)
- automated tests for transitions and ledger correctness

