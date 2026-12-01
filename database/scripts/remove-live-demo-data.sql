-- Removes the sample (demo) data that was added to the live database on 2026-10-13, and
-- everything made during demos that only makes sense with it. Real accounts, barangays and
-- records stay. Every sample row was given an id of 900000 or more, which is how it is found.
--
-- How to run: Supabase dashboard, SQL Editor, paste this whole file, Run. It is all or nothing:
-- if any line fails, nothing is removed.

begin;

-- Made during demos by sample accounts, or about sample people.
delete from announcements where posted_by >= 900000;
delete from program_schedules where created_by >= 900000;
delete from programs where posted_by >= 900000;
delete from hotlines where created_by >= 900000;
delete from audit_logs where user_id >= 900000 or record_id >= 900000;
delete from app_notifications where user_id >= 900000 or resident_id >= 900000 or related_user_id >= 900000;

-- The sample rows themselves. Rows that point at them are removed or cleared by the database.
delete from password_recovery_requests where id >= 900000;
delete from account_reactivation_requests where id >= 900000;
delete from account_deletion_requests where id >= 900000;
delete from household_wellbeing_assessments where id >= 900000;
delete from duplicate_alerts where id >= 900000;
delete from concerns where id >= 900000;
delete from document_requests where id >= 900000;
delete from audit_logs where id >= 900000;
delete from app_notifications where id >= 900000;
delete from announcement_sectors where id >= 900000;
delete from announcements where id >= 900000;
delete from program_claims where id >= 900000;
delete from program_schedules where id >= 900000;
delete from beneficiaries where id >= 900000;
delete from program_applications where id >= 900000;
delete from program_sectors where id >= 900000;
delete from programs where id >= 900000;
delete from resident_sectors where id >= 900000;
delete from residents where id >= 900000;
delete from households where id >= 900000;
delete from users where id >= 900000;
delete from barangay_zones where id >= 900000;

-- Signed-in sessions of removed accounts, and the landing page's cached totals.
delete from sessions where user_id >= 900000;
delete from cache where key like '%landing%';

commit;
