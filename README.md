# resiTrack

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=111827)
![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript&logoColor=white)
![Tests](https://img.shields.io/badge/tests-783%20passing-22C55E)

**A Web- and Mobile-Based Resident Profiling System for Data-Driven Decision-Making and Equitable Distribution of Social Services Across Barangays.**

*Track today. Brighter tomorrows.*

**Live site:** https://resitrack-cn37.onrender.com

resiTrack is a multi-barangay resident profiling and social services platform for barangay staff, residents, partner agencies, and city administrators. It is a capstone implementation for Cagayan de Oro City that turns the approved research proposal into a working system.

The core design rule is:

> **Role determines what a user can do. `barangay_id` determines where they can do it.**

## Tech Stack

Matches the stack specified in the research paper (Chapter III, §3.5.1):

| Layer | Technology |
| --- | --- |
| Frontend | React 19 + Inertia.js + TypeScript |
| Styling | Tailwind CSS 4 + shadcn/ui, Inter typeface, brand tokens in `resources/css/app.css` |
| Backend | Laravel 13 (PHP 8.4), Eloquent ORM |
| Auth | Laravel Fortify (role-based, 2FA, and passkeys available) |
| Database | SQLite for local dev - portable to PostgreSQL / Supabase for production |

> The paper targets PostgreSQL/Supabase in production. Eloquent migrations are database-agnostic, so development runs on zero-config SQLite and can be pointed at Supabase by changing `.env`.

## Requirements

- PHP 8.4+
- Composer
- Node.js 22+
- npm
- SQLite for local development, or PostgreSQL-compatible configuration for deployment

## Getting Started

```bash
# 1. Install dependencies
composer install
npm install

# 2. Configure the application
copy .env.example .env       # Windows PowerShell
# cp .env.example .env       # macOS/Linux
php artisan key:generate

# 3. Create the database and seed reference data
php artisan migrate --seed

# 4. Run everything (server + Vite + queue + logs)
composer run dev
```

Then open http://localhost:8000.

To run the backend and frontend separately:

```bash
php artisan serve      # http://localhost:8000
npm run dev            # Vite dev server (HMR)
```

For a clean local database, use `php artisan migrate:fresh --seed`. Do not use that command against a shared or production database.

### Sample database

`database/sample/resitrack-sample.sqlite` is a ready-made database with the test accounts below, 55 fake residents, 12 households, and 4 programs, so you can explore the app without seeding. It contains no real people and no login sessions.

```bash
copy database\sample\resitrack-sample.sqlite database\database.sqlite   # Windows PowerShell
# cp database/sample/resitrack-sample.sqlite database/database.sqlite   # macOS/Linux
php artisan migrate       # applies any migrations newer than the snapshot
php artisan psgc:import   # loads the address lists (kept out of the snapshot to keep it small)
```

Never commit `database/database.sqlite` itself: it is your working database and is ignored on purpose. Only the sample snapshot is tracked. If you add a migration or change the seeders, regenerate the snapshot against a scratch file so your own database is untouched:

```powershell
$env:DB_DATABASE = "$PWD\database\sample\resitrack-sample.sqlite"
php artisan migrate:fresh --seed --force
php artisan db:seed --class=SampleResidentSeeder --force
Remove-Item Env:\DB_DATABASE
```

### Demo and load-test data

Realistic data for development, so the landing page, dashboards, map and every list show a full system instead of a handful of rows. The command refuses to run in production.

**Add the load-test data to the database you are running now** (the usual way): it copies your database file to `database/backup-<time>.sqlite` first, only adds rows, leaves everything already there untouched, and refuses to run twice. Stop the app before, start it after.

```powershell
php artisan data:seed loadtest --here                  # about 1,000 residents added, 7 seconds
```

To undo it, stop the app and copy the backup file back over `database/database.sqlite`.

The same data can also be built into its **own** SQLite file (`database/demo.sqlite`, `database/loadtest.sqlite`, both git-ignored) that never touches the working database, the sample snapshot or the live site:

```powershell
php artisan data:seed demo                     # about 30 named people and one story, 3 seconds
php artisan data:seed loadtest                 # about 1,000 residents in database/loadtest.sqlite, 7 seconds
php artisan data:seed loadtest --residents=3000

# Run the app against one of them (PHP's own server keeps the override; `php artisan serve` drops it):
$env:DB_DATABASE = "$PWD\database\demo.sqlite"
php -S 127.0.0.1:8000 "$PWD\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"   # run from the public folder
Remove-Item Env:DB_DATABASE                    # when done
```

Both are reproducible: one fixed random seed, so a rebuild gives the same people and records. Every date is in the past, over the last six months.

**Demo set** (`DemoStorySeeder`): hand-made names, nothing random on screen. Use it for screenshots and the defense demo. Staff and agency passwords are the email; residents use `password`.

| Login | Who | What to show |
| --- | --- | --- |
| `lola.nena@demo.test` | Lola Nena Ramirez, 68, Barangay 22 | Senior and solo parent, approved for the Social Pension, a payout date in 3 days, a Certificate of Indigency ready for pickup, a streetlight report in progress |
| `mang.ernesto@demo.test` | Ernesto Cabahug, 71, Barangay 22 | Qualifies for programs and has applied to none, so *Programs for you* is full |
| `teresita@demo.test`, `jocelyn@demo.test` | A solo parent, a pregnant mother | Pending applications, certificate and report requests for staff to work |
| `rosa@demo.test` | Signed up online, not yet verified | Shows up under Pending Resident Accounts for a BHW |
| `secretary@`, `bhw@`, `bhw2@resitrack.test` | Barangay 22 admin and two health workers | Activity Log with fresh activity, a duplicate pair, the request queues |
| `secretary.b21@`, `bhw.b21@`, `secretary.b23@`, `bhw.b23@`, `secretary.b24@`, `bhw.b24@resitrack.test` | The other three barangays | Barangay separation |
| `agency@`, `peso@`, `cedo@resitrack.test` | DSWD, PESO and CEDO officers | Applications to review, claim schedules, ID checks |
| `superadmin@resitrack.test` | Super admin | City-wide dashboard and map |

It also plants two duplicate cases: the same woman registered twice in Barangay 22, and a resident who moved from Barangay 23 to 22 (a transfer).

**Load-test set** (`LoadTestSeeder`): about 1,000 residents in about 280 households across the four barangays (Barangay 22 the largest), with realistic ages and sectors (the real sector rules classify everyone: about 12% seniors, 3% persons with disability, 5% solo parents, 5% out-of-school youth, some pregnant mothers), real PSGC addresses (region, province, city, barangay, street and zip) and birthplaces, family links (children linked to the mother and father they live with, an elder linked as the parent of the adult they live with) and a household head in about four households in five, with about one child in five and one household in five left for staff to fill in, 26 planted duplicate and transfer alerts in mixed states, about 200 resident logins and 15 waiting for verification, 25 programs (some full, expired or inactive) with about 800 applications and 350 beneficiaries, claim dates, 28 announcements with about 1,700 notifications, 200 certificate requests, 150 reports, household assessments, account deletion, reactivation and password recovery requests, and about 7,500 activity-log entries over the last six months. Every account ends in `@loadtest.test`:

| Login | Who |
| --- | --- |
| `admin.b21@` to `admin.b24@loadtest.test` | Barangay admin of each barangay |
| `bhw1.b22@` to `bhw4.b22@loadtest.test` (and `.b21`, `.b23`, `.b24`) | Four health workers per barangay |
| `agency.dswd.city@`, `agency.peso.city@`, `agency.cedo.city@loadtest.test` | City-wide agency accounts |
| `agency.dswd.b22@`, `agency.dswd.b23@`, `agency.peso.b21@`, `agency.peso.b23@`, `agency.cedo.b22@`, `agency.cedo.b24@loadtest.test` | Agency accounts tied to one barangay |
| `resident1@` to `resident200@loadtest.test` (password `password`) | Residents with a linked record |
| `pending1@` to `pending15@loadtest.test` (password `password`) | Signed up online, not yet verified |
| `superadmin@resitrack.test` | Super admin |

On a laptop every page for every role loaded in under 250 ms with this data, and a barangay admin saw exactly their barangay's numbers. Passwords in these files use a cheap hash (4 rounds) so seeding is fast; never copy the files anywhere real.

**Sample data on the live site (added 2026-10-13, for demos).** The demo story plus about 530 generated residents (`data:seed demo`, then `data:seed loadtest --here --residents=500`) were added to the live Supabase database next to the real accounts, which were left untouched: about 560 residents, 150 households with family links and heads, 254 accounts, 21 programs, 31 announcements (one active emergency, in Barangay 24 only, where no real person is registered) and the request queues and Activity Log history. The existing `@resitrack.test` staff accounts and the four seeded programs were matched to the live ones instead of copied, so those accounts keep their live passwords. Every sample row has an id of 900000 or more, and sample Resident IDs continue each barangay's numbering after the real ones.
- **To remove it all** (before real use): in the Supabase dashboard, open the SQL Editor, paste `database/scripts/remove-live-demo-data.sql` and run it. It removes every sample row and anything made during demos by sample accounts or about sample people, in one all-or-nothing step, and leaves real accounts and records as they were (tested against the live data, then rolled back).
- A full copy of the live data from just before the sample data went in is at `database/supabase-backup-20261013.sqlite` on the machine that added it (git-ignored, because it holds real people's details).
- The sample staff accounts of Barangay 21 to 24 can see the real residents of their barangay too. Clear the sample data, or give those accounts new passwords, before real use.

## Useful Commands

```bash
php artisan test          # Laravel/Pest feature and unit tests
composer test             # config clear + Pint check + PHPStan + tests
composer ci:check         # everything CI runs (ESLint, Prettier, tsc, tests)
npm run types:check       # TypeScript validation
npm run build             # Production frontend build
npm run lint:check        # ESLint validation
php artisan route:list    # Registered routes and middleware
```

## Test Accounts

The seeded staff and agency accounts use their email address as their password. The sample resident account is the exception.

| Role | Email | Password | Scope |
| --- | --- | --- | --- |
| Super Admin | `superadmin@resitrack.test` | Same as email | City-wide, read-only for resident and household records |
| Barangay Admin | `secretary@resitrack.test` | Same as email | Barangay 22 |
| BHW | `bhw@resitrack.test` | Same as email | Barangay 22 field operations |
| Barangay Admin | `secretary.b23@resitrack.test` | Same as email | Barangay 23 |
| BHW | `bhw.b23@resitrack.test` | Same as email | Barangay 23 field operations |
| Partner Agency | `agency@resitrack.test` | Same as email | Assigned agency programs |
| Resident | `resident@resitrack.test` | `password` | A profiled resident in Barangay 22 |

Seeded reference barangays include Barangays 21, 22, 23, and 24. Test data may add resident accounts during profiling tests or local workflows. The database migration `2026_09_20_000001` adds the duplicate-alert escalation columns, so run `php artisan migrate` after pulling.

## What's Implemented

### Foundation
- Full relational database schema from the ERD (`resiTrack-ERD.png`): barangays, zones, households, residents, vulnerability sectors, sector criteria, programs, applications, beneficiaries, duplicate alerts, notifications, audit logs, account requests, offline-sync logs, and more.
- Eloquent models with relationships for every table.
- Role-based access control across the 5 user roles (`role` middleware).

### Module 1 - Resident Profiling & Duplicate Detection (Objective 1)
- **Household registration** (RBI Form A) and **resident registration** (RBI Form B) with point-of-entry data validation (format, range, and cross-field consistency checks).
- **Rule-based compound-vulnerability classification** - a resident may belong to several sectors at once. Senior Citizen and Out-of-School Youth are derived from age/education; PWD, Solo Parent, and Pregnant are certified flags. A tag the rules add is only *eligible* until staff verify it (see *Sector Verification and Sector Lists*). Rules live in the `sector_criteria` table (`App\Services\SectorClassificationService`).
- **Years in the barangay** - staff record the date a resident started living in the barangay (`residents.residency_start_date`), and the whole years since then show on the staff profile, the resident's dashboard and My Profile (`components/residency-years.tsx`).
- **Duplicate & cross-barangay transfer detection** - every new/edited resident is screened across *all* barangays against records with the same PhilSys number, the same birth date, or the same household or address. Each pair gets a match percentage worked out field by field (`App\Services\DuplicateScore`): first name 20 points, last name 20, middle name 10, date of birth 30, sex 5, address or household 15, and 40 for the PhilSys number when both records have one. Same gives full points, close gives half (a name typed a little differently, measured with Jaro-Winkler, or a birth date one part off), different gives none, and a field blank on either record is left out. One shared PhilSys number counts as 100%. A pair is flagged at 70% (possible) and called likely at 80%, and the review page shows the arithmetic. The method is record linkage (Fellegi and Sunter, 1969; Winkler, 1990; Christen, 2012). Matches in another barangay are surfaced as transfers (`App\Services\DuplicateDetectionService`). A review UI lets staff resolve (keep one, deactivate the other) or dismiss false positives, and a BHW can escalate a case they cannot settle to the barangay admin (see *Duplicate Review and Escalation*).
- **Barangay dashboard** - total residents, total households, pending alerts, age distribution, and per-sector counts.

### Module 2 - Partner-Agency Programs (Objective 2)
- **Agencies** (DSWD, PESO, CEDO) publish social service programs, targeting specific vulnerability sectors with slots and dates.
- **Sector-based eligibility matching** (`App\Services\ProgramEligibilityService`) connects a program to the residents who qualify - the bridge from Module 1's classification to service delivery.
- **Barangay targeting** - a program can optionally be restricted to one barangay (`programs.barangay_id`, null = city-wide). resiTrack is one shared system across every barangay that adopts it (not a separate deployment per barangay - that's what makes cross-barangay duplicate/transfer detection possible at all), so without this, a Barangay-22-only relief fund would show as "eligible" to every other barangay's residents too. Agencies pick a target barangay the same way they pick target sectors.
- **Barangay staff** browse programs, see their sector-eligible residents, and endorse them (apply on their behalf, reflecting the low-digital-literacy field context).
- **Residents** browse programs matched to their sectors (and barangay, if targeted), apply, and track application status under *My Applications*. Programs they may qualify for have a highlighted border and a label, and ones they applied to are marked *Applied*.
- **Editing or cancelling an application** - while it is still pending, a resident can add or change a message to the agency (`program_applications.notes`) or cancel it, from My Applications or the program pop-up. Cancelling deletes the application, so they can apply again; the Activity Log keeps the record. Once the agency decides, it is locked. The agency sees the message when it reviews.
- **Application review** - agencies approve (creates a `beneficiary` record and fills a slot) or reject applications, with ownership enforced so an agency only reviews its own programs.

### Module 3 - Reporting & Visualization Dashboard (Objective 3)
- **Printable reports** (`ReportController::print`, `PrintableReportService`, `reports/print`): *Create a report* on the Reports page opens the browser's print window right over the Reports page (the report is drawn in a hidden frame, so nothing navigates); choosing "Save as PDF" there keeps a file. The same report is also reachable as its own page at `/reports/print`. Three kinds: a **barangay summary** (population, sectors, ages, sex, purok, and activity for a chosen period beside the period just before it), a **resident list** (filter by sector, sex, age, purok, registration dates, active or all; with names or counts only) and **program reach** (for each program: who could qualify, who applied, were approved, are active beneficiaries, the share reached and the gap). The page has a header that repeats on every printed page, no browser URL or date header, signature lines ("Prepared by" is whoever prints, "Noted by" is typed once and remembered in that browser) and a confidentiality line when names are listed. Staff report on their own barangay; the super admin on the whole city or one barangay. Every print is recorded in the Activity Log, including whether names were printed. Name lists show only name, sex, age, sector, purok and household, and are capped at 5,000 names. The older PDF and CSV downloads remain as secondary buttons.
- **Reports & Sector Dashboard** for barangay staff - sector summary (5 vulnerability sectors + 4Ps beneficiary households) and a 30-day audit summary (records updated, new registrations, duplicate alerts resolved, program applications).
- **Exports for LGU compliance** - the *Sector Dashboard* report as a printable **PDF** (`barryvdh/laravel-dompdf`, pure-PHP) and a *Resident Population* roster as **CSV** (streamed).
- **Real audit trail** (`App\Services\AuditLogger`) - meaningful mutations across Modules 1 & 2 (resident/household create & update, duplicate resolve/dismiss, program apply/approve/reject) and report generation are recorded in `audit_logs`, which also powers the "previously generated reports" history table.
- All stats are barangay-scoped (super admin sees city-wide), reusing `DashboardStatsService` to avoid duplicating aggregation logic.
- **Staff dashboard** opens with a *Needs attention* strip (pending duplicate alerts and resident accounts to verify for BHWs and barangay admins, plus account deletion and reactivation requests for admins), each linking to its page and scoped to the user's barangay. Below it, an **Age and Sex** population pyramid (male and female per age group, with children, working-age and senior totals) and **Vulnerable Sectors** ranked largest first with their share of residents.
- **Compound vulnerability** is shown on the dashboard, not just computed: how many residents belong to two or more sectors and the most common pairings (`DashboardStatsService::compoundVulnerability`). Sector counts overlap by design, which is why they add up to more than the number of residents.

### Online Registration (RBI Form B)
A resident who signs up online no longer has to visit the Barangay Hall to be profiled.
- **On first log-in** the account opens only `/registration-form` (`EnsureRegistrationComplete`, which runs before the email verification check) until barangay staff approve it.
- **The same form as staff**: the resident's page and *Register resident* are built from one set of sections (`components/resident-fields.tsx`) and one set of rules (`ResidentDetailRules`), so they have the same fields and cannot drift apart. The resident's copy is translated (English, Filipino, Bisaya), shows the log-in email locked, and adds the uploads.
- **Documents**: one valid ID is required, plus proof for each sector claimed (PWD ID or medical certificate, Solo Parent ID, prenatal record). JPG, PNG, WEBP or PDF, up to 5 MB each. They are kept on a private disk and streamed only to the resident who sent them and to the barangay admins and BHWs of that barangay. Every time staff open one it is written to the Activity Log. The super admin sees none.
- **Household**: the resident says it is registered (with the household number, or the head's name), new (purok and number of people), or that they are not sure, and whether they are the head. The number matches the one staff typed or the generated ID such as `HH-000012`, with or without spaces, hyphens or the HH. A new number must be unique in its barangay, but older ones can repeat, so more than one household can match.
- **Family**: the resident types the names of their mother, father and guardian.
- **Records are never searched by the resident.** Anyone can sign up, so the form gives the same answer whether or not a household number exists, and the household and resident searches stay closed to an account that is not approved.
- **Review** (*Pending Resident Accounts*, for barangay admins and BHWs of that barangay): the form, the documents, possible duplicate records, and the households and people its answers point at (`RegistrationMatcher`). A number that matches exactly one household is already selected; anything less certain is left for staff to choose. A warning shows other waiting forms that look like the same household. Staff add the resident to a household, create one, or leave it for later, choose the parents, and tick the sector tags whose proof they checked.
- **Approving** creates the resident record and Resident ID, links and verifies the account, and saves only the household and family staff chose, never what was typed. It runs under a row lock, so two people cannot both approve one form. 4Ps is never taken from a resident, and the relationship to the head is a clue for staff that is not stored on the record. **Sending it back** needs a note; the resident corrects the same form and sends it again. **Not accepting** it (someone else's details, a wrong barangay) also needs a reason: the account keeps it and cannot send again, unless staff open it again or profile them in person.
- **Checks while approving**: a warning when the address is in another barangay; a tick to confirm a different person when a record looks the same; and, for a sector with no document attached, a tick that the proof was seen in person. All three are recorded.
- **How long files are kept**: deleted 30 days after the decision (`registrations:purge-documents`, run daily), or at once when an account deletion request is approved or the record is permanently deleted. Photos are made smaller in the browser before they are sent (`lib/shrink-photo.ts`); PHP's limits are raised in the Dockerfile.
- **Profiling in person** still works for anyone who cannot do it online. The super admin can look at a form but not act on it.
- Tests: `tests/Feature/RegistrationSubmissionTest.php`. **After pulling this change, run `composer install`, `npm install`, `php artisan migrate` and `php artisan psgc:import`.**

### Sector Verification and Sector Lists
- A tag the rules add starts as **eligible** ("Eligible Senior Citizen", drawn with a dashed outline). Once a barangay admin or BHW verifies it, the resident is that sector's **beneficiary** ("Senior Citizen Beneficiary"). `resident_sectors.verified_at` and `verified_by` hold that. This is separate from a *program* beneficiary, who was accepted into an agency's program.
- **Only verified tags count** for programs, announcements, notifications, reports and the ID card. `Resident::sectors()` returns verified tags only; `sectorTags()` returns all of them, for display.
- Tags earned by a staff member's own entry (registering in person, editing a record, adding by hand) are verified by that person. Tags that come from a resident's own edit or online form wait as eligible. The migration marked every tag that already existed as verified.
- **Sector Lists** (`/sector-lists`, `SectorListController`): one list per sector, with *Beneficiaries* and *Awaiting verification* views and a sidebar badge for tags waiting. Staff verify, remove (the tag goes back to eligible), or add a resident by hand: adding to PWD or Solo Parent sets that flag, Pregnant needs the expected month, and Senior Citizen and Out-of-School Youth are refused unless the resident already meets the rule. Each barangay sees only its own lists; the super admin can read every list but change none.
- **Age** (`sectors:refresh-ages`, run daily): someone who outgrows Out-of-School Youth loses the tag, and someone who turns 60 becomes an eligible senior waiting for verification. Programs already approved are kept.
- Tests: `tests/Feature/SectorListTest.php`.

### Community Features
- **Family links** (`FamilyTies`): the resident form's *Family* section records a person's mother, father and guardian, each picked from active residents of the same barangay (type-ahead over `residents/search`). Children, grandchildren, grandparents, siblings and in-laws are worked out from those links, never stored. The household page shows each member's relationship to the household head (Son, Daughter-in-law, Granddaughter, In their care), or how they are linked to another member when there is no head ("Mother of Kristine and Paolo"), and the resident profile has a *Family* card. Saving refuses a man as a mother or a woman as a father, a parent younger than the child, a guardian under 18 or one who is already the mother or father, and anyone from another barangay. Program eligibility does not use the links yet.
- **Household Wellbeing Assessment** - barangay staff record a household's wellbeing tier (Survival / Subsistence / Self-Sufficient) with a dated, append-only history on the household page, complementing resident-level sector classification with a household-level need signal.
- **Announcements** - staff post barangay-wide broadcasts or target one or more vulnerability sectors at once (`announcement_sectors` pivot, same shape as program targeting); residents see a filtered feed (their barangay + broadcasts or any of their own sectors).
  - Each post has a type (`announcements.category`: emergency, program, event, health or general; older posts are general). Residents filter by type and search the title and text. An **emergency** shows in red, stays at the top of the list while it has not expired, appears as a red alert above everything on the resident dashboard, and notifies residents with the `emergency` notification type. Staff should give an emergency an expiry date so it clears once the danger has passed. **After pulling this change, run `php artisan migrate`.**
  - The expiry is a Philippine calendar day: the post stays up until 11:59 PM Manila on that day (stored as the end of that day in UTC), and today is allowed.
  - **Editing** (barangay admins of the post's barangay, and the super admin): title, text, type and expiry can change; who it was sent to cannot (delete and post again if the audience was wrong). Residents see an *Edited* label, the Activity Log records which parts changed, and nobody is notified again unless staff tick *Notify residents again*. A post whose expiry has passed can still be corrected without bringing it back.
  - **End now** on an active emergency clears it at once, from the list and from every resident's dashboard.
  - **Pinning and reading** (`announcement_user`, one row per person and post): a resident can pin a post to the top of their own list, below any active emergency. Unread posts are highlighted and marked *New*, and turn grey once opened or marked as read. Both marks are private to that resident and change nothing for anyone else.
- **First sign-in** (`EnsurePasswordChanged`) - a staff or agency account an admin created, or whose password an admin reset, must choose its own password before any other page opens; the given one stops working.
- **Search** (`App\Support\Search`) - every search box ignores capitals and accents (Munoz finds Muñoz) and reads `%` and `_` as ordinary characters, on SQLite and PostgreSQL.
- **In-app Notifications** (`App\Services\NotificationService`) - notifications use contextual `action_url` destinations, are pressable from the notification page and dashboard feed, mark themselves read on navigation, and support `read_at` timestamps. BHW and admin notifications open the exact registration, profiling form, recovery request, deletion request, or reactivation request.

### Account Deletion and Reactivation
- Residents cannot permanently delete their accounts through the normal interface. They submit an account deletion request with a reason.
- Barangay Admins handle normal deletion and reactivation requests for their assigned barangay. Super Admins have system-wide oversight and escalation authority. BHWs cannot approve or reject these requests.
- Staff close their own account in Settings: it is deactivated, never deleted, and the only active super admin cannot.
- Approved deletion requests deactivate `users.is_active` while preserving the User, Resident, Resident ID, household, profiling, program, notification, and audit history.
- Deactivated residents can request reactivation using their registered email or Resident ID. Duplicate pending requests are prevented. Like Forgot Password, the page gives everyone the same answer, so it never says who has an account.
- Authorized administrators verify identity, add remarks, approve or reject, restore the existing account, and trigger a clickable resident notification. Reactivation never creates a replacement account or Resident ID.

### Partner Agency Management
- Partner Agency organizations use the existing `partner_agencies` table and agency accounts use the existing `partner_agency` role, `users.agency_id`, and `users.barangay_id` relationships.
- Super Admins can create and edit organizations, assign accounts across barangays, and activate/deactivate accounts.
- Barangay Admins can create and manage agency accounts only within their assigned barangay. The barangay assignment is locked server-side and in the form.
- BHWs and residents cannot manage partner agency accounts. Agency program access is limited by agency ownership and assigned barangay where applicable.
- Agency accounts get their own sidebar: **Applications to Review** (one queue across all their programs, filterable by status, with a pending-count badge), **Beneficiaries** (everyone accepted into any of their programs, filterable by program), **Announcements** (broadcasts, read-only) and **Agency Profile** (the agency edits its own contact details; the agency is taken from the signed-in account, never from the URL).
- Approving or rejecting an application checks the reviewer's barangay as well as their agency, so a barangay-scoped agency account cannot review another barangay's applications under the same agency.

### Resident Self-Service Dashboard
Residents get a distinct dashboard from barangay staff - a feed, not the aggregate stats view (`App\Http\Controllers\DashboardController` branches by role; the previous behavior had every role sharing the staff stats page, including a "Pending Duplicate Alerts" card residents couldn't actually open).
- **Order, top to bottom** (`pages/dashboard-resident.tsx`): a red **emergency alert** when an emergency announcement is active for them; a **welcome band** with the Cagayan de Oro photo, a greeting by Manila time and a *Show my ID* button; **Barangay services** cards (Certificates, Report a Concern, My Household, Hotlines, each with a one-line hint); **Coming up for you** when a claim date is near (see Resident Services); **My Applications**, showing the agency, the date applied and the next claim date, approved first, then pending, then not approved; **Programs for you**; then the profile checklist, qualifications and **Latest updates**.
- **Programs for you** (`DashboardController::matchedPrograms`): up to three open programs the resident qualifies for and has not applied to yet, with the agency, slots left (or *No limit*), closing date and target sectors, and a *View and apply* button, plus a link to the rest. It uses the same barangay and sector rule as the Apply button and leaves out programs that are full, closed, expired, or aimed at another barangay.
- **Latest updates**: the three newest of the resident's own notifications (program matches, announcements, application outcomes) as short rows, with a link to all of them.
- **Profile checklist** (`App\Services\ResidentDashboardService`): contact details, work, school, verified at the hall and in a household, each ticked or not, with a drawing of the resident card in the corner and a link to the self-service **My Profile** page. This is mechanical, not cosmetic: those fields feed `SectorClassificationService`, so filling in e.g. employment/education status can change which sectors, and therefore which programs, a resident qualifies for.
- **Sidebar card** (`ResidentDashboardService::sidebarCard`, `components/resident-sidebar-card.tsx`): the resident's next claim or payout date; if there is none, how complete their profile is; otherwise nothing. It hides on short screens so the menu never has to scroll.
- **My Profile** (`App\Http\Controllers\MyProfileController`, route `my-profile`) - residents edit a deliberately small field subset (contact info, address, civil status, occupation, employment/education status, income). Identity fields and certified vulnerability flags (PWD, solo parent, pregnant) stay staff-only, since those require document verification via `ResidentController`. Saving re-runs sector classification.
- **Sectors & why** - `SectorClassificationService::explain()` turns the resident's current `sector_criteria` matches into plain-English reasons (e.g. "Age 73 (must be 60 or older)"), so classification isn't an invisible backend rule.
- **Bottom tab bar on phones and tablets** (`components/resident-tab-bar.tsx`): Dashboard, Programs, Applications, Notifications (with the unread count) and Profile, below 1024px and for residents only; staff keep the sidebar. The highlight slides between tabs. Inertia remounts the layout on each visit here, so the last position is kept in a module variable and the new pill starts there. My ID and My Household count as the Profile tab. It leaves room for the iPhone home bar (`env(safe-area-inset-bottom)`) and resident pages get matching bottom padding (`app-sidebar-layout.tsx`) so the last button on a page is never hidden behind it.

### Resident Services
Things a resident would otherwise walk to the Barangay Hall for. Every resident page is translated (English, Filipino, Bisaya); the staff desks are English. Each staff endpoint is scoped to the user's own barangay, and `tests/Feature/ResidentServicesTest.php` checks that another barangay cannot see or act on them.
- **Program claim tracking**: the agency that owns a program records that a beneficiary actually claimed (from the program page, or with one tap after scanning their ID card). It shows "12 of 40 claimed" for each claim day, lets the agency list who has not come, can be undone if recorded by mistake, notifies the resident, and appears in the Activity Log and the Program Reach report. Only the owning agency records claims.
- **Program size estimate**: while an agency sets a program's sectors and barangay, the form shows "About 181 active residents would qualify (16% of 1,127)" before anything is published.
- **Pregnancy sector that ends by itself**: reporting a pregnancy needs the expected month of delivery, and the Pregnant tag is removed automatically 30 days after that month ends, with no staff step (`PregnancyStatus`, the `sectors:expire-pregnancies` command, and a once-a-day check on the first request of each day for hosts without a scheduler). Staff record it on the resident form; a resident can report or end their own pregnancy on My Profile (marked "reported by the resident"). Only female residents aged 10 to 55, with a month within the next 10 months (or up to a month ago), are accepted.
- **Resident ID format**: `RES0182600045`, shown as `RES 018 26 00045`. `RES`, then the barangay's three-digit code (the last three digits of its PSGC code, so Barangay 22 is `018`), then the two-digit registration year, then a five-digit number that counts the barangay's residents in order and never resets. The shape follows the DOH and NCDA PWD ID (geographic code plus a running number), and it holds nothing personal, unlike the PhilSys number's opposite approach of a random secret. The ID stays with the person when they transfer barangays. It is typed with or without spaces and hyphens, and in any letter case, at login, account recovery and search. A migration converted older `RES-2026-000123` IDs; printed cards from before it carry the old ID and need reprinting.
- **Digital resident ID** (`ResidentIdController`, `/my-id`): a card with the resident's name, Resident ID, barangay, birth date, sex, qualifying sectors and a QR code. It is labelled a resiTrack card, not a government ID. The QR code holds `/verify/{resident id}?s={signature}`, where the signature is an HMAC of the Resident ID keyed on `APP_KEY` (`Resident::idSignature`), so a typed or guessed number does not verify; rotating `APP_KEY` invalidates printed codes. Scanning it needs a staff or partner agency login and shows a short result (genuine and active, genuine but inactive, or not genuine). Staff of the same barangay get a link to the full record; an agency sees which of its own programs the person is a beneficiary of, for checking people in on payout day. Every check is audit-logged. The QR is drawn on the server with `bacon/bacon-qr-code`, already installed for two-factor setup. The page has *Save as picture* (the card is redrawn on a canvas, `lib/id-card-image.ts`, so the download is a clean PNG) and *Print*, which prints only the card.
- **Claim schedules** (`ProgramScheduleController`, table `program_schedules`): the agency that owns a program posts when and where beneficiaries claim (title, date and time, place, what to bring, notes) from the program page. Active beneficiaries with an account are notified at once, and upcoming dates appear on their dashboard (*Coming up for you*, marked Today or Tomorrow) and on the program page. Removing a future date notifies them it was cancelled. Times are the venue's wall-clock time and are sent to the browser without a time zone, so they print exactly as entered. There is no day-before reminder: that needs a scheduled job, and the free Render plan has no cron.
- **Certificate requests** (`DocumentRequestController`, table `document_requests`): residents request a Certificate of Residency, Certificate of Indigency or Barangay Clearance and say what it is for (one open request per type; pending ones can be cancelled). Barangay admins and BHWs work the queue at *Certificate Requests*: mark ready for pickup (the resident is notified), released, or declined with a reason. Each gets a reference like `DOC-2026-000012`. The paper is still printed, signed and handed over at the hall; fees, if any, are paid there.
- **Report a concern** (`ConcernController`, table `concerns`): streetlight, garbage, drainage, road, peace and order, noise, a correction to the resident's own record, or other, with an optional location. At most five a day per resident. Staff answer at *Resident Reports*, setting the status (new, in progress, resolved, closed) and a reply; resolving or closing needs a reply, and every change notifies the resident. My Household's *Request a correction* opens this form with the correction category picked.
- **My Household** (`MyHouseholdController`, `/my-household`): the household number, purok, address, 4Ps status and the active members, with names, ages and sex only. Members' sectors and income stay private.
- **Hotlines** (`HotlineController`, table `hotlines`, open to every role): tap-to-call numbers. Only the national 911 and Philippine Red Cross 143 are built in; each barangay admin adds their barangay's own numbers and the super admin adds city-wide ones. No local numbers are seeded on purpose: a wrong number in an emergency list is worse than none, so enter real ones (and call each one first) before a demo. The page groups them into national, city and barangay sections, and a *Need help now?* panel picks the right numbers from what is on file (with a link to Report a Concern for residents). An entry may list alternates separated by "/", and each gets its own Call button.
- Staff see the new queues in a **Services** sidebar group with badges, and as *Needs attention* tiles on their dashboard. The super admin has no service desk (read-only oversight) and only sees Hotlines.

### Accessibility for Low Digital Literacy, Language, and Seniors
Built after realizing residents who can't use a phone at all already have a safety net (BHWs can register and endorse them without a screen) - these three features are for residents who *can* use a phone but face literacy, language, or vision/motor barriers along the way.
- **Comfortable scale** (`resources/js/hooks/use-comfortable-scale.ts`) - resident sessions get a 110% root font-size bump (`html.comfortable-scale` in `app.css`), automatically, with no toggle needed since the role is already known at render time. Because Tailwind's spacing/sizing scale is rem-based, this proportionally enlarges text, buttons, icons, and tap targets together - the same effect as increasing browser zoom, just scoped to residents. It is removed again when the resident leaves the app shell, so the log-in page after logging out is normal size.
- **English / Filipino / Bisaya language toggle** - a shared header switcher is available to residents, BHWs, barangay admins, super admins, and partner agency users. It translates fixed UI chrome and staff navigation, and persists the preference in the `app_lang` cookie. Program titles, resident names, sector names, and other user-generated content remain unchanged.
- **Read-aloud** (`resources/js/components/read-aloud-button.tsx`) - a "listen" button on feed items, announcements, and program descriptions using the browser's built-in Web Speech API (free, no backend). Solves illiteracy, not just language - translation alone doesn't help someone who can't read at all. Voice quality/availability for Filipino/Cebuano depends on the resident's device; Android phones generally fare better than desktop browsers.

### Staff Account Management
`barangay_admin` and `bhw` previously had *identical* permissions everywhere in the app - same routes, same access - which undercuts the RBAC objective and doesn't match how a real barangay works (a BHW shouldn't be able to create other staff logins, including admin ones). This closes that gap and gives the two roles an actual functional difference.
- **`App\Http\Controllers\StaffController`** (routes under `/staff`, gated to `super_admin,barangay_admin` - explicitly excludes `bhw`) - list, create, and deactivate staff within your own barangay. A `barangay_admin` can only create `bhw` accounts; only `super_admin` can create a peer `barangay_admin`, for any barangay. Self-deactivation is blocked.
- **Deactivation now actually works.** Found while building this: `users.is_active` existed in the schema but nothing ever checked it - a "deactivated" account could still log in. Fixed in two places: `FortifyServiceProvider::authenticateUsing()` rejects login for an inactive account with a clear message, and `App\Http\Middleware\EnsureAccountIsActive` force-logs-out an already-open session the moment the account is deactivated, not just on the next login attempt.
- Also fixed while wiring this up: `is_active` defaults to `true` at the DB level, but that default only applies on INSERT - an in-memory object (like the one Fortify hands straight to `Auth::login()` during self-registration, or what `actingAs()` uses in tests) never saw it, which would have logged out every freshly-registered user immediately. Fixed by setting the default on the `User` model itself (`protected $attributes`), not just the migration - `ResidentFactory` already did this for the same reason; `UserFactory` just hadn't needed to until `is_active` was actually checked anywhere.

### Activity Log
- **`/activity-log`** (`ActivityLogController`, for barangay admins and the super admin): the audit trail as readable sentences ("Maria (BHW) registered resident Juan Dela Cruz"), grouped by day, newest first, in Philippine time. `ActivityLogPresenter` turns each `audit_logs` row into a sentence and a category; an unknown action still shows as a plain fallback, so nothing silently disappears.
- A barangay admin sees everything done by people of their own barangay (staff, agency accounts assigned to it, and residents' self-service actions); the super admin sees every barangay and can narrow to one. Filters: person (or residents as a group), kind of work (residents and households, programs, certificates and reports, accounts, report exports, sign-ins) and dates.
- **Staff at a glance**: each staff member's actions in the last 30 days (sign-ins not counted) and their last sign-in, with a shortcut to their own activity.
- Every entry is written by the server; there is no screen to edit or delete one.
- Actions that were not recorded before and now are: sign-ins (a `Login` listener in `AppServiceProvider`), permanent resident deletion (logged before the row is gone, with the name), deactivating a resident from the record's Delete button, a BHW approving or rejecting a password recovery and setting the new password, programs being published, edited or deleted, and announcements being deleted.

### Duplicate Review and Escalation
- BHWs and barangay admins review duplicate and transfer alerts for their own barangay. Every alert action checks the alert belongs to the acting user's barangay, so an alert from another barangay cannot be resolved by passing its ID.
- **Resolving deactivates a record, so only a barangay admin does it, and only for their own barangay's record.** A match with another barangay is settled by the barangay whose record is the redundant one (a confirmed transfer); either side can *Ask the other barangay*, which notifies the admins of both. Within one barangay, the login and program benefits of the redundant record move to the kept one. A decided alert is final.
- A BHW who cannot settle a case can **escalate** it with an optional note. Every active barangay admin in that barangay is notified, the alert moves to an *Escalated* tab, and from then on only a barangay admin can resolve or dismiss it. Escalation is audit-logged (`duplicate_alerts.escalated_at`, `escalated_by`, `escalation_note`).
- The super admin can view alerts city-wide but cannot act on them.
- Alerts that share a person are grouped ("4 records may be the same person"), and fields that differ between two records (name, birth date, PhilSys number, barangay) are highlighted. Grouping covers the alerts on the current page.

### Super Admin: Read-only Oversight
The super admin represents the city or municipality, so the role is deliberately limited to oversight rather than day-to-day record keeping.
- Residents and households are **read-only** for the super admin (no create, edit, deactivate, wellbeing assessments, or alert actions). Permanent resident deletion remains a super admin action, as before.
- The Residents and Households lists gain a **Barangay filter and column** for the super admin, and the dashboard gains a **By Barangay** summary (active residents, households, pending alerts), plus a city-wide **heatmap** coloring each barangay by resident count or a chosen vulnerability sector. Partner agency accounts see the same city-wide summary and heatmap (their own stat cards stay scoped to their assigned barangay), to help decide where to target future programs.
  - The heatmap's barangay boundary shapes (`public/data/cdo-barangays.geojson`) are from the Philippine Statistics Authority's official PSGC barangay boundary layer, queried via the [GeoRisk Philippines](https://georisk.gov.ph) ArcGIS service and filtered to Cagayan de Oro's 80 barangays. Only barangays that have actually adopted resiTrack are colored by density; the rest render as "not yet using resiTrack."
  - The map sits beside its controls and the barangay table. It uses a muted Esri gray basemap (light and dark, no API key), frames the active barangays with a *Show whole city* toggle, prints each barangay's count on its shape, and colors on a square-root scale so one large barangay does not flatten the rest. Legend bins are rounded and grow with the data. Hovering a table row outlines its shape and the other way round; staff can click a shape to open that barangay's residents.
  - Leaflet is loaded only in the browser (it reads `window` on import), so the dashboard still renders on the server.
- Write routes live in a `role:barangay_admin,bhw` group in `routes/web.php`, registered before the read routes so `residents/create` is not captured by `residents/{resident}`.

### Barangay Staff Conveniences
- **Household filters** for purok, current wellbeing level (including "not yet assessed"), and 4Ps status.
- **List search and filters** on Residents and Households. Search splits what is typed into words and every word must match, so "Corbin Eichmann", "eichmann, corbin" and "corb eich" all work; it covers first, middle and last names, suffix and resident ID (plus PhilSys number and email on Residents, and any member's name, the household number and the address on Households, which then says which member matched). Capital letters never matter, on SQLite or Postgres (`whereLike`, which is `ilike` on Postgres). Residents also filter by purok, sex and age group (0 to 5, 6 to 17, 18 to 59, 60 and up). Filters in use show as removable tags with Clear all, the count reads "Showing 208 of 1,015", and on phones the dropdowns fold behind a Filters button (`components/list-filters.tsx`).
- **Household picker** in the resident form shows household number, family name, and address.
- **Quick resident search** in the top bar for BHWs and admins, which opens the Residents list with the query (name, Resident ID, email, or PhilSys number).
- **Sidebar badges** for pending duplicate alerts, pending resident accounts (BHWs and barangay admins) and sector tags awaiting verification, and a role-aware quick action ("Register resident" for staff, "New program" for agencies). Counts are barangay-scoped and computed lazily in `HandleInertiaRequests`.
- **Cascading address pickers** (Region, Province, City or Municipality, Barangay, then street and zip) for a resident's home address, place of birth and previous address, and for a household's address. The lists come from the PSA's Philippine Standard Geographic Code (PSGC), stored in the `psgc_locations` table (about 43,800 places) and served by `PsgcController`. Picked places are saved as codes next to the readable line, which the server builds itself and checks (a barangay must belong to the chosen city). New records start on the staff member's own barangay.
  - The table is filled by `php artisan psgc:import` from `database/data/psgc.json.gz`. Render runs it on every boot (a no-op once loaded). **After pulling this change, run `php artisan migrate` and `php artisan psgc:import` on your own database.** Migrations deliberately do not load the data, so the test suite stays fast.
  - The lists need only a sign-in, because a new account fills in its form before it is approved. An empty list is not cached, so it appears as soon as the import has run.
  - Zip codes are typed, not looked up: PSGC has no zip data. The file has 17 regions and predates the Negros Island Region (2024).
- **Grouped sidebar** for staff: Records (Residents, Pending Resident Accounts, Households, Sector Lists, Duplicate Alerts, Reports), Outreach (Programs, Announcements, Partner Agencies), Services (Certificate Requests, Resident Reports, Hotlines) and Admin (Staff, Activity Log, account requests).
- **Residents table**: whole rows open the record, and only *Flagged* or *Inactive* is shown (next to the name), since "Active" on every row said nothing. The top-bar search is hidden on this page, which has its own.
- Email is required when a BHW creates a resident portal account.
- BHWs have no access to announcements.

### Public Site
- **Landing page** (`/`) with a hero, live aggregate numbers for Barangay 22 (`App\Http\Controllers\LandingController`, totals only, cached for five minutes, never any resident data), a *For partner agencies* section (before and after, how an agency uses it, why the data can be trusted), a resident *How it works* guide, and a shared footer.
- **Privacy Notice** (`/privacy`), **Terms of Use** (`/terms`), and **FAQ** (`/faq`). The Privacy Notice and Terms are drafts and carry a visible banner: they should be reviewed by the barangay and its data protection officer before public use.
- The footer intentionally uses no government seals or "Republic of the Philippines" wording, because resiTrack is a capstone system and not an official government site.
- Screenshots on the landing page live in `public/images/landing/` and use seeded sample data only. Retake them if the dashboards change.
- **Intro splash** (`components/intro-splash.tsx`): on the first visit of a tab session the wordmark fills in left to right, the logo glides into the header, and the hero heading blurs in word by word. Scrolling is locked until it finishes, and the stats count-up and scroll reveals wait for it (`lib/intro.ts`). Add `?intro=1` to replay it. Whether it plays is decided by a small script in `app.blade.php` before first paint; it is skipped for reduced motion.

### Usability Questionnaire (SUS)

- `/sus` is the System Usability Scale questionnaire people answer right after a demo, on their own phone or on a shared one. It needs no account, is not linked from anywhere and is kept out of search engines: open the address, or show the QR code on the results page.
- Consent (18 or older), a short profile, what the person tried (only their own group's list), the ten standard statements, and an optional name, email and comment. Answers are not linked to an account; nothing about the device or connection is stored.
- The super admin sees **SUS Results** (`/sus-results`): the overall score with its grade, the mean, standard deviation, lowest and highest for everyone and for each kind of user, the mean answer per statement, every answer, a CSV download, and a delete button for test answers or removal requests. Exports and deletions are in the Activity Log.
- The notice names who runs the study and whom to ask about privacy (`config/sus.php`; `SUS_RESEARCHERS` and `SUS_CONTACT_EMAIL` replace them). Set `SUS_OPEN=false` once the study has its answers.
- The score is always worked out by the server (`SusResponse::computedScore`): odd statements count answer minus 1, even ones 5 minus answer, the sum times 2.5. Grades are from [Sauro (2018)](https://measuringu.com/interpret-sus-score/). Never reword or reorder the statements. Statement 8 says "awkward" where the original says "cumbersome", the published wording for people who are not native English speakers (Finstad, 2006; Bangor, Kortum and Miller, 2008).
- Under each statement and each point of the scale is a Bisaya guide line (`SusResponse::STATEMENTS_CEB` and `SCALE_CEB`), so every respondent hears the same translation. The English stays the official wording; the Bisaya is a draft for the research group to check.
- Only people who used resiTrack themselves are scored. An answer from someone who chose "I only watched the demo" is kept, marked "Not counted" in the list and the CSV, and shown in a row of its own under the groups.
- A double tap saves one answer (`answer_key`), a hidden field catches scripts, and one connection may send 30 answers a minute and 400 a day, so a full hall can answer at once.
- Tests: `tests/Feature/SusQuestionnaireTest.php`.

### Help and Getting Started
- **Getting started checklist** on the dashboard for staff and partner agencies (`App\Services\OnboardingService`, `components/getting-started.tsx`). Each role gets its own first steps (a BHW: register a household, register a resident, place a resident in a household, verify a self-registered resident; an admin, the super admin and agencies get theirs). Steps tick themselves off from real data, scoped to the user's barangay or agency. The card can be hidden (`users.onboarding_dismissed_at`, so it stays hidden on every device) and brought back from Help. Residents do not get it: their dashboard already walks them through verification and profile completion.
- **Help page** (`/help`, a *Help* link at the bottom of every sidebar): task-by-task guides for the signed-in role, with links straight to the right page, plus a *Good to know* list. The resident version is translated (English, Filipino, Bisaya); staff guides are English, like the rest of the staff screens. Both point to the public FAQ.

### Search and Link Previews
- Every page carries a description, and public pages (landing, programs, FAQ, privacy, terms) have their own title and description; pages behind a login are marked `noindex`. Sharing a link on Messenger or Facebook shows a branded preview card (`public/images/og-image.png`, 1200 by 630).
- These tags are in `resources/views/app.blade.php`, not in React, because production does not server-render pages and link crawlers only see the Blade template.
- `/robots.txt` and `/sitemap.xml` are generated (`SeoController`) so their URLs follow `APP_URL`.

### Error Pages
- One branded screen (`components/error-screen.tsx`, page `pages/error.tsx`) for 401, 403, 404, 429 (too many requests: "You are going a little fast"), 500 and 503, and a **No internet connection** screen (`components/network-guard.tsx`) that covers the app while the browser is offline and goes away by itself when the connection returns. Each has a big code, a plain message, two buttons, a flat illustration (`components/error-art.tsx`, drawn in the brand colors) and a help box. The offline screen stores nothing: resiTrack does not work offline.
- `bootstrap/app.php` renders them for every visit. In debug mode 500 and 503 keep Laravel's detailed developer page; 401, 403 and 404 look the same everywhere. A 403 also shows the reason we gave ("This resident belongs to another barangay."); a 404 never shows Laravel's own message, which can name internal models. JSON requests stay JSON.
- Because an Inertia request now gets this page back instead of raw HTML, a forbidden click no longer opens the plain grey error box over the app.
- To use finished artwork instead of the drawn illustrations, point a kind at an `<img>` in `components/error-screen.tsx`.

### Sign In and Sign Up
- Centered card with a Log in / Sign up switch (the highlight slides between the two), field icons, and Terms and Privacy links. The two columns have fixed proportions and every page reserves the scrollbar's width, so the divider does not jump when switching to the taller sign-up form.
- The sign-up page shows a **live password checklist** built from the server's own password rules (`Password::defaults()`), so it always matches what the server enforces: 8 characters locally, and 12 with mixed case and a number in production (no symbol needed), and never one found in a known data leak.
- Sign-up tells residents to send their registration form and a photo of their valid ID, or visit the Barangay Hall.
- **Limits**: five tries a minute, and thirty an hour per account from everywhere. A browser the account has signed in from keeps its own allowance (`App\Support\KnownDevice`), so a stranger cannot lock the owner out of it.

### Design System and Responsive Behavior
- Brand tokens (navy, blue, cyan, green), status colors (success, warning, info), and Inter live in `resources/css/app.css`. **Light is the default theme**; dark mode is a switch in the account menu (click your name at the bottom of the sidebar), which stays open so you see the change (browsers that had the old "system" default are reset to light once). Restrained gradients are defined as utilities (`bg-sidebar-gradient`, `bg-brand-gradient`, `bg-page-gradient`, `bg-footer-gradient`).
- Data tables (`components/ui/table.tsx`) have faint alternating row stripes; the hovered row goes a solid muted tone so it still stands out on striped rows.
- Below **1024px** the sidebar becomes a slide-out drawer that closes after each link and never remembers a collapsed state. Residents also get the bottom tab bar there. On larger screens the collapsed or expanded choice persists across pages through the `sidebar_state` cookie.
- The breadcrumb shows only the current page name on phones. The landing header collapses to a menu button below 768px.
- Server-rendered pages avoid hydration mismatches by never reading `window`, the clock, or media queries during render; browser-only values use `useSyncExternalStore` with a server snapshot. Dates (`hooks/use-relative-date.ts`) print in one fixed form (English, UTC) on the server and during hydration, then switch to the viewer's language, time zone and relative wording, because the server cannot know any of those and Bisaya month names differ between Node and the browser.

### Multi-Barangay Access Control
- `super_admin` users can view system-wide data across all barangays. For residents and households the access is read-only.
- `barangay_admin` and `bhw` users are scoped server-side to their assigned `barangay_id` for normal resident, household, staff, request, and agency-account operations.
- Partner agency accounts are scoped by both `agency_id` and `barangay_id` where the program is barangay-targeted.
- Duplicate and transfer detection intentionally remains system-wide so potential cross-barangay matches are not missed.
- Frontend filtering is not the security boundary; controllers, request validation, role middleware, and authorization checks enforce access.
- The resident form stays inside the staff member's barangay: the household must belong to the resident's barangay, family links are looked up only there (so an error message can never describe another barangay's resident), and saving another barangay's resident is refused before validation runs (`StoreResidentRequest`, `tests/Feature/ResidentIsolationTest.php`).

### Protection Against Spam and Abuse
A resident account or a visitor should not be able to flood staff queues, notification bells or the Activity Log, even with a script. Every action they can submit has its own named limit in `AppServiceProvider::configureRateLimiting`, counted per account (per IP address for visitors) in the cache, which is the database in production:

| Action | Limit |
| --- | --- |
| Report a concern | 3 a minute, 10 a day (plus the existing 5 in any 24 hours) |
| Request a certificate | 5 a minute, 10 a day |
| Cancel a certificate request | 10 a minute, 20 a day |
| Apply to a program | 10 a minute, 30 a day |
| Send the online registration form | 6 a minute, 15 a day (failed tries count) |
| Save My Profile or account details | 10 a minute, 30 an hour |
| Change the household head | 6 an hour, 12 a day, shared by the whole household |
| Ask to delete the account | 5 an hour |
| Mark notifications read | 60 a minute |
| SUS questionnaire answers (no account, per connection) | 30 a minute and 400 a day |
| Hide or show the getting-started card | 20 a minute |
| Change password, or confirm it before a security setting | 6 a minute |
| Look up a deactivated account (visitors) | 10 a minute |
| Anything else a resident submits (`resident-writes`) | 30 a minute, 300 a day |

- Each limit has its own counter, so one action never uses up another's allowance, and limits count attempts rather than saved rows, so making and cancelling a request in a loop is capped too.
- Over the limit, a form shows a friendly message as a toast and keeps what was typed; JSON callers get a 429 with the same message; a plain page visit gets the branded 429 page. Staff are never slowed by the resident limits (endorsing residents for a program included), and opening pages is never limited.
- Saves that change nothing write nothing: My Profile skips the sector re-check and the Activity Log entry, and choosing the current household head again is a no-op.
- Sign-up, Forgot Password and the reactivation request keep their own limit of 5 an hour per IP (`GuestFormThrottle`), and log-in locks for a minute after 5 wrong tries from one address, or after 30 in an hour from anywhere. The lock follows the account, so typing a Resident ID with extra spaces, hyphens or dots does not bring fresh tries (`FortifyServiceProvider`).
- The account reactivation lookup shows a visitor only initials, a masked email and the barangay, never the full name or email.
- Google sign-in takeover: if an unverified account was registered with someone's email and a password, the real owner signing in with Google takes it over: the old password, other sessions, two-factor and passkeys stop working, and the Google link moves to the owner. An email Google has not confirmed is refused.
- Free text has a maximum length everywhere a resident can type, and React escapes it on every staff screen.
- Tests: `tests/Feature/AbuseProtectionTest.php`. When you add a route a resident or visitor can submit, give it a named limit too.

## Testing

```bash
php artisan test
```

Feature tests cover role access control, automatic sector classification, compound-vulnerability detection, in-barangay duplicate flagging, cross-barangay transfer detection, duplicate escalation, super admin read-only access, resident dashboards, self-service edits, account deletion, account reactivation, barangay isolation, Partner Agency management, program targeting, the public landing page (aggregate totals only), the Needs attention counts and dashboard charts, address picking (codes stored, readable line built server-side, mismatched places rejected), agency applications and beneficiaries, and authorization boundaries, plus the spam limits (`AbuseProtectionTest`), cross-barangay checks on the resident form (`ResidentIsolationTest`), Philippine-time dates (`ManilaDatesTest`), announcement types, editing and emergencies, list search and filters, family links and the resident sidebar card, the resident portal features (`ResidentPortalFeaturesTest`), sector verification and lists (`SectorListTest`), online registration with its documents, household and family matching (`RegistrationSubmissionTest`), and every fix from the December 2026 QA audit (`Audit*FixesTest`).

PHP needs `mbstring`. If the whole suite stops with a memory error, run it with more: `php -d memory_limit=2G vendor/bin/pest`. Tests that open a page need a frontend build (`npm run build`) or a running Vite server.

## Known Issues

- `phpstan-baseline.neon` records 38 type errors in older code, so `composer types:check` fails only on new ones. Remove entries as they are fixed; do not add any.
- Household numbers given before December 2026 can repeat within a barangay. New ones cannot.
- Migration `2026_12_01_000001` adds unique rules (one beneficiary row per person and program, one login per record, one claim a day) and `2026_12_01_000003` the rule that a login's resident record exists. Where existing data breaks a rule it is skipped and logged: `php artisan data:check-unique` lists the rows, and `--apply` adds the rule once they are fixed. On SQLite the second one rebuilds `users` and refuses to run inside a transaction (that would delete what points at a user).
- The script policy only reports for now (`CSP_SCRIPTS=report`): scripts that would be blocked are logged as "A script was outside the content policy". Once Render's log has none for a week or so, set `CSP_SCRIPTS=enforce`. Any new inline `<script>` needs `nonce="{{ Vite::cspNonce() }}"`.
- The container runs `php artisan serve` as root with four workers (`PHP_CLI_SERVER_WORKERS=4` in the Dockerfile, which needs `--no-reload`), so four requests are answered at the same time. Fine for a demo; move to nginx or FrankenPHP before real use.
- The sign-in and sign-up copy is English only, so the language switcher is not shown on those pages yet.
- The Privacy Notice and Terms of Use are drafts awaiting review.
- Claim schedules notify beneficiaries when a date is posted or cancelled, but there is no reminder the day before: that needs a scheduled job, and Render's free plan has no cron.
- The Hotlines page only has the national 911 and Red Cross 143 until each barangay admin enters their local numbers (none are seeded on purpose).
- Activity Log entries from before 2026-09-25 have no sign-ins, and some older entries have no name (for example "Registered resident"), because the code at the time did not record them.

## Deployment

The database is already hosted on Supabase (Postgres). The app itself deploys separately,
as a Docker container, to [Render](https://render.com)'s free tier, in the Singapore
region (same region as the Supabase project, to keep the app-to-database hop fast).

One-time setup:

1. On Render, choose **New > Blueprint**, point it at this repo. It reads `render.yaml`
   and creates the web service automatically.
2. In the service's Environment tab, fill in the variables marked `sync: false` in
   `render.yaml`: `APP_KEY` (`php artisan key:generate --show` run locally), the Supabase `DB_HOST`/
   `DB_USERNAME`/`DB_PASSWORD` (same values as `.env.supabase` locally), the Google OAuth
   credentials (see "Google Sign-In" below). No mail credentials are needed: resiTrack
   sends no email (see "Accounts without email" below).
3. Residents upload their IDs and certificates with the online registration form. Render's
   disk is wiped on every deploy, so those go to Supabase Storage: in the Supabase dashboard,
   create a **private** bucket named `resident-documents` (Storage > New bucket, leave "Public"
   off), then under Storage > S3 Connection create an access key. Put the endpoint shown there
   in `SUPABASE_S3_ENDPOINT` and the key pair in `SUPABASE_S3_KEY` / `SUPABASE_S3_SECRET`.
   The app streams each file only to the resident who sent it and to their barangay's staff;
   nothing in the bucket is ever linked publicly. Check that `DOCUMENTS_DISK` is `supabase`:
   otherwise files go to the container's own disk and are lost on the next restart.
4. Row level security is turned on by the migrations, so there is nothing to do by hand: one
   migration locks every table that existed when it ran, and each later migration that makes a
   table locks its own (`RowLevelSecurityTest` fails if one forgets). Laravel connects as the
   database owner, so it needs no policies. Advisors > Security in Supabase should list no
   table that is missing it.
5. Render deploys a commit only after its GitHub checks pass (`autoDeployTrigger` in
   `render.yaml`). A service made by hand instead of from the Blueprint has the same setting
   under Settings > Build & Deploy > Auto-Deploy.
6. Only Render's own proxies are trusted for the visitor's IP address (`TrustedProxies`).
   On another host, set `TRUSTED_PROXIES`; never to `*`, which lets visitors choose their IP.
7. Redeploy once those are saved (Render doesn't restart automatically after an env var
   change made outside the initial blueprint run).

Every deploy (`git push` to the connected branch) rebuilds the Docker image, runs
`php artisan migrate --force` and `php artisan psgc:import --if-empty` on boot (the import only does work the first time, and a failure there does not stop the site from starting), then serves the app. On the free plan the
container spins down after ~15 minutes idle and takes 30-60 seconds to wake on the next
request, open the URL once before a demo rather than relying on the first click being
instant.

Supabase's free tier behaves differently: a project with no activity for 7 days is
**paused**, and does not wake on the next request. It has to be restored from the
Supabase dashboard. If the site has gone unused for a while, check the project before a
defense or demo.

Keep `APP_KEY` fixed once the site is live. Besides sessions, it signs the QR code on every resident's digital ID card (`Resident::idSignature`), so changing it makes every existing card fail verification until residents reopen *My ID*.

### When the live address changes

The live site is `https://resitrack-cn37.onrender.com`. The code follows the address Render assigns
(`App\Support\SiteUrl`, `RENDER_EXTERNAL_URL`) and notifications save paths, not full links. A new
address still needs:

1. The new `/auth/google/callback` address in the Google Cloud Console (see "Google Sign-In" below).
2. `APP_URL` in Render and in `render.yaml`, and the addresses in this file.
3. The same `APP_KEY` as before, and the same `DOCUMENTS_DISK` and `SUPABASE_S3_*` values.
4. Residents reopening *My ID* and saving it again: a QR code already printed opens the old address.
5. Anyone with a passkey adding it again (a passkey belongs to one address).

### Accounts without email

resiTrack sends no email at all, and `MAIL_MAILER` stays `log`. Render's free plan blocks
outbound SMTP (ports 25, 465 and 587, since September 2025), the project has no domain of
its own for a transactional email provider, and every other notice in the app is an
in-app notification (the bell) anyway. The two things email usually does are covered
without it:

- **Verifying a new account.** Only a resident who signed up with an email and password
  needs verifying (`User::hasVerifiedEmail`). They verify by signing in
  to the Google account of the *same* address ("Verify with Google"); a Google account
  with another address verifies nothing. A resident with no such Google account is
  verified by barangay staff ("Verify account" on the pending account page or on the
  resident's profile), after checking who they are. Approving their online registration
  form, or profiling them in person, verifies the account too. Until then a new account
  opens only its registration form, verified or not. Accounts created with "Continue with Google" are verified
  from the start.
- **A forgotten password.** "Forgot password" offers "Continue with Google", which signs
  the resident straight in when the Google address matches their account (and verifies
  it). Without one, they request help: a BHW is notified, approves the request at the
  Barangay Hall, and the resident sets a new password there (Account Recovery).

`User::sendEmailVerificationNotification()` is deliberately a no-op, so neither Laravel's
`Registered` listener nor Fortify's resend route can try to send a link. Before that, the
send timed out on Render and bounced a finished registration back to the sign-up form.

### Google Sign-In

The OAuth client itself has to be created in the Google Cloud Console, no domain needed
(Render's `https://resitrack-cn37.onrender.com` is a valid redirect URI):

1. In the [Google Cloud Console](https://console.cloud.google.com), create a project
   (any name, e.g. "resiTrack"), then **Google Auth Platform > Branding/Audience**: user
   type External, fill in the app name and a support email. The default scopes
   (`email`, `profile`, `openid`) are enough; nothing else needs adding.
2. It starts in **Testing** status, where only the emails added under "Test users" on
   the Audience page can sign in, fine for development but not for a defense or public
   demo. **Publish App** (Audience page) lifts that limit for anyone with a Google
   account. Since resiTrack only ever requests those three non-sensitive scopes, Google
   does not require a manual verification review to publish, and visitors do not see
   an "unverified app" warning; that only applies to apps requesting sensitive/restricted
   scopes (Gmail, Drive, etc.), which this app never does.
3. **APIs & Services > Credentials > Create Credentials > OAuth client ID**,
   application type **Web application**. Add both
   `http://localhost:8000/auth/google/callback` (local) and
   `https://resitrack-cn37.onrender.com/auth/google/callback` (production) under Authorized
   redirect URIs, on the same client.
4. Copy the Client ID and Client Secret. Locally, put them in `.env` as
   `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET`. In Render, set the same two, then redeploy.

The same `/auth/google/callback` also serves "Verify with Google" for a signed-in account,
so no second redirect URI is needed.

## Roadmap

- **Partner agency onboarding:** confirm with city hall or the barangay chairman who may add partner agencies, then decide on a request flow.
- **Resident username login** for residents without an email, with staff-assisted recovery.
- **BHW offline sync.** In progress: a PWA-based offline draft queue for the resident/household intake forms (see the implementation plan), not the full local-database mirror the capstone paper's System Architecture describes.
- Email notices (optional): once the project has its own domain and a host that allows outbound mail, a transactional email provider could send copies of in-app notices. Nothing depends on it today.
- Native-speaker review of Filipino and Bisaya translations, and translated sign-in and sign-up pages.
- A logo variant for dark backgrounds, and vector (SVG) artwork.
