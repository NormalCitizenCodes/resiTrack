# Change Record

## 2026-11-30: Online registration, sector verification, and resident portal features

Work from 2026-11-13 to 2026-11-30. Residents register online instead of at the Barangay Hall, sector tags are verified before they count, and the resident portal gains five features.

**After pulling, run `composer install`, `npm install`, `php artisan migrate` and `php artisan psgc:import`.** Render needs a private Supabase Storage bucket and its keys (see the README, "Deployment").

### Online registration (RBI Form B)
- A new account opens only the registration form until barangay staff approve it. The resident fills in their record and uploads a valid ID, plus proof for each sector they claim.
- The barangay secretary and BHWs review the form and documents, then approve it (which creates the resident record and Resident ID and verifies the account) or send it back with a note. Profiling in person still works.
- The resident and staff forms are now built from the same sections and the same rules, with the same fields, order and progress bar. The resident's copy and the address lists are in English, Filipino and Bisaya.
- Household: registered (with its number, or the head's name), new, or not sure. Family: the names of the mother, father and guardian. The resident never searches records and is never told whether a number exists.
- The review page suggests the matching households and people of that barangay, warns about possible duplicate records and other waiting forms from the same household, and saves only what staff choose.
- Documents are private: only the resident and their barangay's staff can open them, every staff view is logged, and the super admin sees none. Production keeps them in Supabase Storage (`league/flysystem-aws-s3-v3`).
- The form can be sent 6 times a minute and 15 times a day.

### Sector verification
- A tag starts as eligible ("Eligible Senior Citizen") and becomes a beneficiary tag ("Senior Citizen Beneficiary") once the secretary or a BHW verifies it. Only verified tags count for programs, announcements, notifications, reports and the ID card. Tags that already existed were marked verified.
- New Sector Lists page: one list per sector, with verify, remove and add by hand.
- The barangay secretary now has the Pending Resident Accounts link, badge, dashboard item and notifications, which only BHWs had.

### Resident portal
- Total years lived in the barangay, on the dashboard, My Profile and the staff profile.
- Programs the resident may qualify for are highlighted, and ones they applied to are marked.
- A pending application can be edited (a message to the agency) or cancelled.
- Announcements can be pinned to the top of a resident's own list. Unread ones are highlighted and turn grey once read.

### Fixes
- The address lists were closed to new accounts, so the registration form showed no regions and could not be sent.
- An empty address list was cached by the browser for a day.
- Saving the registration form again uploaded the same files twice.
- Long city and region names were cut off in the address lists.
- The registration form counted failed tries toward 3 a minute, so correcting a few mistakes locked people out. It is now 6.

### Database
- `residents.residency_start_date`, `program_applications.notes`, `resident_sectors.verified_at` and `verified_by`.
- New tables: `announcement_user`, `registration_submissions`, `registration_documents`.
- The sample database was regenerated.

### Tests
- New: `ResidentPortalFeaturesTest`, `SectorListTest`, `RegistrationSubmissionTest`. 503 tests pass.

## 2026-10-13 (later): Sample data on the live site

- The live database now holds the demo story plus about 530 generated residents next to the real accounts, for demos. Every sample row has an id of 900000 or more; `database/scripts/remove-live-demo-data.sql` removes all of it in one step from the Supabase SQL Editor. See the README, "Sample data on the live site".
- The load-test generator (`LoadTestSeeder`) now records family links (children to the parents they live with, an elder as the parent of the adult they live with) and a household head in most households, leaving about one child and one household in five for staff, so the Family filter, "Children not linked yet", "No leader yet" and the household relationships all have something to show.

## 2026-10-13: Resident portal redesign, emergency announcements, family links, spam protection

Everything since the not-an-official-government-site disclaimer: a redesigned resident portal, typed and editable announcements with emergency alerts, family links between residents, list search and filters, protection against residents or guests flooding the system, and the fixes found by a full review before deploying.

### Protection against spam and abuse
- Every action a resident or a visitor can submit now has its own limit (`AppServiceProvider::configureRateLimiting`), counted per account (per IP address for visitors):

  | Action | Limit |
  | --- | --- |
  | Report a concern | 3 a minute, 10 a day (and still at most 5 in any 24 hours) |
  | Request a certificate | 5 a minute, 10 a day |
  | Cancel a certificate request | 10 a minute, 20 a day |
  | Apply to a program | 10 a minute, 30 a day |
  | Save My Profile or account details | 10 a minute, 30 an hour |
  | Change the household head | 6 an hour, 12 a day, shared by the whole household |
  | Ask to delete the account | 5 an hour |
  | Mark notifications read | 60 a minute |
  | Change password, or confirm it before a security setting | 6 a minute |
  | Look up a deactivated account (visitors) | 10 a minute |
  | Anything else a resident submits | 30 a minute, 300 a day |

- Each limit has its own counter. Before, every unnamed limit shared one counter per user, so changing the household head a few times could block a password change.
- The limits count attempts, not saved rows, so requesting and cancelling a certificate over and over is capped too.
- Going over shows a friendly message ("You are going a little fast. Please wait a minute, then try again.") and the form keeps what the person typed. A plain page visit that goes over gets a branded "too many requests" page (429).
- Staff are never slowed by the resident limits (a health worker endorsing many residents for a program included), and opening pages is never limited.
- Log-in: the 5-tries-a-minute lock now follows the account, not the exact text typed. Before, typing a Resident ID with extra hyphens or dots gave fresh tries every time. An account also locks after 30 wrong tries in an hour from anywhere.
- Saving My Profile with nothing changed no longer re-checks sectors or writes an Activity Log entry, and an entry lists only the fields that changed. Choosing the person who is already the household head writes nothing.
- The account reactivation page no longer shows a visitor the full name and email of a deactivated account: it shows initials, a masked email (`j***@gmail.com`) and the barangay.
- Google sign-in: if someone had registered a resident's email with their own password, the real owner signing in with Google now takes the account over and the old password, sessions, two-factor and passkeys stop working. The account's Google link also moves to the real owner, so a registrant who linked their own Google account first is locked out too. An email Google has not confirmed is refused.
- The resident form can no longer reach another barangay: the household must be in the resident's barangay, family-link checks only look at the staff member's barangay (their error messages could reveal another barangay's resident's sex, age or name), and saving another barangay's resident is refused before validation. The household page only lists members of its own barangay, and only they can be its head.
- Announcement search is cut to 100 characters.

### Announcements
- Each post has a type: emergency, program, event, health or general (`announcements.category`). Residents filter by type and search the title and text.
- An emergency shows in red, stays at the top of the list while it is active, appears as a red alert above everything on the resident dashboard, and notifies with the `emergency` type.
- Staff can edit a post's title, text, type and expiry. Residents see an *Edited* label, the Activity Log records what changed, and nobody is notified again unless staff tick *Notify residents again*. Who it was sent to cannot be changed.
- *End now* clears an active emergency at once.
- The expiry date is a Philippine calendar day and the post stays up until the end of that day. Before, a date was saved as 8 AM Manila, so choosing today hid the post at once. Expired or ended posts can be edited without bringing them back.

### Resident portal
- Dashboard order: an emergency alert when there is one, a welcome band with the Cagayan de Oro photo and a greeting by Manila time, service cards with a one-line hint each, *Coming up for you*, *My Applications* (agency, date applied, next claim date; approved first), *Programs for you*, a profile checklist with the resident card drawing, and *Latest updates* (the three newest).
- The sidebar card shows the next claim or payout date, else how complete the profile is, else nothing.
- The program pop-up has readable dates, a help note under *Not approved*, translated eligibility and slot words, and no more *Open full page*. Programs with no slot limit say *No limit* and can be applied to (the Apply button used to be greyed out).
- My ID: a two-column page with *Save as picture* and *Print* (prints only the card).
- Hotlines: grouped sections with icons, a *Need help now?* panel built from the numbers on file, a link to Report a Concern, and one Call button per number when an entry lists alternates ("0917 123 4567 / 088 857 1234" used to dial one merged number).
- Certificates and Report a Concern titles match Hotlines; the concern form says "Choose a topic".

### Staff screens
- Residents and Households lists: search by words in any order and any letter case, on SQLite and Postgres; household search also matches any member's name. Residents filter by purok, sex and age group. Filters show as removable tags with *Clear all* and "Showing 208 of 1,015". *Clear all* no longer brings old filters back a moment later.
- Family links: mother, father and guardian on the resident form; relationships to the household head on the household page; a Family filter on the Residents list.
- "Household leader" is called the **household head** on screen, in reports and in all three languages.
- Slow dashboards and the Reports page draw first and fill in with loading skeletons.
- The *Add an existing resident* dialog loads its list every time it opens (it used to say nobody was available). The resident and household pickers ignore Enter while a search is still loading, so a scanner can no longer pick someone from the previous list. Zip code and street errors now show on the address fields. *Add member* fills in the barangay address.
- A Resident List report with only an oldest age prints (it used to fail after 30 seconds).
- The Households list no longer makes the whole page scroll sideways on a laptop screen; a wide table scrolls inside its own box.
- Editing a household head's birth date no longer removes and re-adds them as head, which left two false Activity Log entries.

### Dates in Philippine time
- These now use the Manila day instead of the UTC day, which was a day early before 8 AM: My Applications dates, the ID card's *Since* date, the resident page's history and profiled date, report history dates, and the sidebar and dashboard's next claim date.
- Claim days: cancelling one that already happened earlier today no longer tells beneficiaries it was cancelled, and a claim day cannot be posted on yesterday's date before 8 AM.

### Landing page
- The partner agency section has step icons, two numbered panels and fresh screenshots from the sample data. The resident *How it works* steps, *What resiTrack does* and *Why you can rely on the data* each have a drawing or a small preview.

### Smaller fixes
- "Claimed on Invalid Date" in a resident's program pop-up.
- Notification labels missing in Filipino and Bisaya, and a raw `notifications.type.password_recovery` label for staff.
- Keyboard users can use *Mark read* and *Read aloud* on a notification without being taken to its link.
- Seeded names with dashes ("Level 1: Survival", "AICS: Assistance to ...") are renamed by a migration, which only touches rows still holding the seeded text.
- Code formatting brought in line with Prettier and Pint.

### Tests
- New: `AbuseProtectionTest`, `ResidentIsolationTest`, `ManilaDatesTest`, `AnnouncementTypesTest`, `ListSearchTest`, `ResidentSidebarCardTest`, `FamilyLinksTest`. 433 tests pass.

### Operational notes
- Four new migrations (family links, the dash rename, announcement type and *edited* time). Render runs them on deploy; locally run `php artisan migrate`.
- Posts saved before this change with an expiry date still end at 8 AM Manila on that day.

## 2026-09-21: Role boundaries, duplicate escalation, brand system, public site

Applies the September walkthrough notes, tightens the super admin role, adds a duplicate escalation step, and rebuilds the visual layer around the resiTrack brand.

### Role boundaries and permissions
- The super admin is read-only for residents and households. Write routes are grouped under `role:barangay_admin,bhw`. Deactivating or restoring a resident is now barangay admin only. Permanent deletion stays a super admin action.
- BHWs lose all announcement access (sidebar item, list, create, delete).
- Duplicate alert actions now verify the acting user's barangay. Previously any staff member could resolve or dismiss another barangay's alert by ID.
- A household created by a super admin was silently filed under the first barangay in the database. Super admin creation is now blocked.

### Duplicate escalation
- New columns on `duplicate_alerts`: `escalated_at`, `escalated_by`, `escalation_note` (migration `2026_09_20_000001`).
- A BHW can escalate a pending alert with a note. Barangay admins in that barangay are notified. Once escalated, only a barangay admin can resolve or dismiss it. An Escalated tab lists them.

### Notes from the walkthrough
- Removed the emoji and sparkle icon from the resident dashboard; status is carried by color.
- Account reactivation request page no longer shows the sidebar.
- Household picker shows household number, family name, and address.
- Email is required when a BHW creates a resident portal account.
- Households list gains purok, wellbeing level, and 4Ps filters and a wellbeing column.
- Dashboard stat cards only link for roles that can open the target page.

### Super admin oversight
- Barangay filter and column on the Residents and Households lists, and a By Barangay summary on the dashboard.

### Staff conveniences
- Quick resident search in the top bar, sidebar badges (pending alerts, pending resident accounts), and a role-aware quick action.

### Brand and design system
- Light-first palette, Inter, status color tokens, and restrained navy gradients, all in `resources/css/app.css`. Light is now the default theme, with a one-time reset of browsers that had the old automatic "system" value.
- Real logo replaces the placeholder badge everywhere, with regenerated favicon and touch icons. The wordmark is standardized to `resiTrack`.
- Floating navy sidebar with a pill light and dark toggle, badges, and a quick action. The toggle animates in step with the sidebar.
- Resident dashboard rebuilt with a welcome band, quick links, and a two-column layout.

### Responsive behavior
- Below 1024px the sidebar is a drawer that closes after each link and does not remember state. On larger screens the collapsed or expanded state persists across pages via the `sidebar_state` cookie, which is now the source of truth over the per-request prop.
- Fixed overflow on the landing header, duplicate alert tabs and buttons, top bar, pagination, and notification titles. Phones show only the current page name in the breadcrumb.

### Public site
- New landing page with a hero, live aggregate numbers, a partner agency section, a resident guide, and a footer, served by `LandingController`.
- New Privacy Notice, Terms of Use, and FAQ pages (drafts for review).
- The landing header collapses to a menu drawer on phones.
- Redesigned sign-in and sign-up pages with a Log in / Sign up switch and a live password checklist built from the server's password rules.

### Bug fixes found along the way
- Logged-out visitors opening `/programs` saw a blank page (a missing language provider in the guest layout). Present since the first commit.
- React hydration mismatches on pages with read-aloud buttons (the button checked browser speech support during render). Fixed with `useSyncExternalStore`.
- All em dashes removed from copy, comments, and documentation.

### Tests
- New tests for super admin read-only access, per-barangay dashboard summary, duplicate escalation, alert barangay isolation, household filters, sidebar badge scoping, sidebar cookie state, the public landing page (totals only, no names), and the three legal pages. 130 tests pass.

### Sample database
- `database/sample/resitrack-sample.sqlite` is now tracked: a clean snapshot built from the seeders (6 test accounts, 54 fake residents, 12 households, 4 programs), with no real people, sessions or tokens. `database/database.sqlite` stays untracked and ignored. See the README for how to use and regenerate it.
- An earlier upload had force-added `database/database.sqlite` to `main`. It was removed from tracking: it was local state on an out-of-date schema.

### Operational notes
- Run `php artisan migrate` for the escalation columns.
- Restart `npm run dev` after pulling, since the font configuration in `vite.config.ts` changed.
- If Vite serves an empty module after a file is rewritten while the dev server runs, touch the file or restart Vite.

## Feature Branch

`feature/resident-registration-bhw-flow`

## Overview

This branch updates the resident account lifecycle so online registration creates a usable resident account immediately while keeping the account unlinked from the official resident registry until a BHW verifies the person in person and completes the official profile.

The branch also contains the supporting resident-profiling, account-recovery, notification, interface, seed-data, and test changes present in the working tree at the time of branching.

## Resident Registration and Verification

- Added barangay selection to resident self-registration.
- Validated that the selected barangay exists before creating the account.
- Created a `REG-XXXXXX` registration identifier for staff-side lookup while keeping it out of the resident's primary workflow.
- Kept new resident accounts linked to no official resident record by leaving `users.resident_id` null.
- Preserved immediate authentication after successful registration.
- Added a registration queue for BHWs that lists resident accounts with no linked resident record.
- Scoped the BHW queue to the BHW's barangay; super administrators can view registrations city-wide.
- Added the BHW verification action that:
  - checks the account is a resident account;
  - checks it is still unlinked;
  - verifies barangay access;
  - creates the initial official resident record from the account name and email;
  - links `users.resident_id` to the new resident record;
  - records an audit entry; and
  - redirects staff to complete the official profile.
- Updated the resident dashboard and email-verification screen to display:
  - the account is not yet linked to a resident record;
  - instructions to visit the Barangay Hall and approach a BHW; and
  - `Status: Pending Profiling`.
- Removed resident-facing instructions to present a registration ID as the main workflow.

## BHW Notifications

- Added automatic in-app notifications when a resident account is created.
- Notifications are sent to every BHW assigned to the selected barangay and are not sent to BHWs from other barangays.
- Notifications use the `system` type and remain independent of an official resident record because the account is initially unlinked.
- Updated notification wording to identify a newly created resident account and request in-person verification before official profiling.
- Added periodic unread-count polling to the notification bell so staff already using the application can see new alerts without navigating away or manually refreshing.
- Kept notification list, read, and mark-all-read behavior scoped to the authenticated user.

## Resident Profiling and Records

- Expanded resident creation and editing support for the profiling workflow.
- Added public identifiers for resident and household records.
- Added resident profile fields and validation needed by the updated forms.
- Updated resident and household controllers/models to use the new identifiers and profiling data.
- Preserved sector classification and resident-profile completeness behavior.
- Added and updated resident-facing resident list and detail views.
- Kept staff access and barangay scoping rules in place.

## Account Recovery

- Added a BHW-assisted account recovery request workflow.
- Added recovery request persistence, status handling, approval, rejection, and password update endpoints.
- Added BHW recovery screens and generated frontend route/action bindings.
- Added notifications to the relevant BHWs when a recovery request is submitted.
- Added migrations for the recovery request table and optional user email support where required by the workflow.

## Authentication and Authorization

- Updated Fortify registration to use the barangay-aware resident account creation action.
- Updated authentication lookup to support email, registration ID, and official resident ID where applicable.
- Preserved active-account checks so deactivated users cannot authenticate.
- Updated authentication screens and tests for the new account and recovery behavior.
- Kept resident, BHW, barangay administrator, partner agency, and super administrator role boundaries enforced through routes and controllers.

## Notifications and Shared Application Data

- Shared the authenticated user's unread notification count through Inertia middleware.
- Kept notification records associated with the receiving user and optional official resident record.
- Added notification navigation through the application header and sidebar layout.
- Updated notification-related types and UI behavior.

## Frontend and UX

- Updated registration, login, email verification, password recovery, resident dashboard, resident list/detail, and program screens.
- Added or refined translations used by authentication, navigation, notifications, and resident-facing pages.
- Updated shared authentication layouts, application header/sidebar, breadcrumbs, logo, and notification controls.
- Added responsive and visual styling adjustments in the application stylesheet.
- Updated TypeScript declarations and domain types for the expanded data model.
- Added account recovery and online resident registration navigation for the appropriate staff roles.

## Database and Seed Data

- Added a password recovery request table.
- Added public IDs for residents and households.
- Made user email optional where required by the account workflow.
- Added registration IDs to users.
- Updated seeders for the revised user and resident account model.
- Removed obsolete seed behavior that conflicted with the current account setup.

## Tests Added or Updated

- Registration tests now verify:
  - successful account creation;
  - immediate authentication;
  - a generated registration ID;
  - no automatic official resident record;
  - a null `resident_id`; and
  - notification delivery only to BHWs in the selected barangay.
- Resident dashboard tests cover linked and unlinked resident accounts.
- Resident profiling tests cover BHW verification, official record creation, account linking, profile completion, access control, sector classification, duplicate detection, and resident status behavior.
- Authentication tests cover the updated login and active-account behavior.
- Password reset and account-recovery tests cover the revised recovery workflow.
- Program module tests cover the related resident/account integration changes.

## Validation Performed

- TypeScript compilation with `npm run types:check`.
- Targeted Laravel tests for registration, resident dashboard, and profiling.
- Targeted registration regression test after the notification update.
- Prettier checks for changed frontend files.
- ESLint check for the changed notification bell component.
- Editor diagnostics for the changed PHP and TypeScript files.

## Operational Notes

Run migrations before using the new recovery, public-ID, and registration-ID fields:

```text
php artisan migrate
```

Install frontend dependencies and build the application as usual:

```text
npm install
npm run build
```

BHWs must have the `bhw` role and the correct `barangay_id` for new resident-account notifications to be delivered to their in-app notification feed.
