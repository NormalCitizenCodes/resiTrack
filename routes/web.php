<?php

use App\Http\Controllers\AccountDeletionRequestController;
use App\Http\Controllers\AccountReactivationRequestController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\BarangayController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\ConcernController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentRequestController;
use App\Http\Controllers\DuplicateAlertController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HotlineController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\HouseholdMemberController;
use App\Http\Controllers\HouseholdWellbeingAssessmentController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MyHouseholdController;
use App\Http\Controllers\MyProfileController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PartnerAgencyController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\ProgramApplicationController;
use App\Http\Controllers\ProgramClaimController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\ProgramScheduleController;
use App\Http\Controllers\PsgcController;
use App\Http\Controllers\RegistrationSubmissionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResidentAccountVerificationController;
use App\Http\Controllers\ResidentController;
use App\Http\Controllers\ResidentIdController;
use App\Http\Controllers\ResidentRegistrationController;
use App\Http\Controllers\SectorListController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Settings\ChoosePasswordController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SusController;
use App\Http\Controllers\SusResultsController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');
Route::inertia('privacy', 'legal/privacy')->name('privacy');
Route::inertia('terms', 'legal/terms')->name('terms');
Route::inertia('faq', 'legal/faq')->name('faq');

// The usability questionnaire people answer after a demo (the results are super admin only, below).
Route::get('sus', [SusController::class, 'show'])->name('sus.show');
Route::post('sus', [SusController::class, 'store'])->middleware('throttle:sus')->name('sus.store');
Route::get('sus/thanks', [SusController::class, 'thanks'])->name('sus.thanks');

Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

Route::post('forgot-password', [PasswordRecoveryController::class, 'store'])
    ->middleware('guest')
    ->name('password.email');

// Throttled so a guest cannot step through Resident IDs looking for deactivated accounts.
Route::get('account-reactivation/request', [AccountReactivationRequestController::class, 'create'])->middleware('throttle:account-reactivation')->name('account-reactivation.create');
Route::post('account-reactivation/request', [AccountReactivationRequestController::class, 'store'])->middleware('throttle:account-reactivation')->name('account-reactivation.store');

// The one redirect URI registered with Google, so it serves both a guest signing in
// and a signed-in account verifying itself (GoogleAuthController::callback).
Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::get('auth/google/verify', [GoogleAuthController::class, 'verify'])->middleware('auth')->name('auth.google.verify');

Route::middleware('guest')->group(function () {
    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('register/google/complete', [GoogleAuthController::class, 'create'])->name('register.google-complete');
    Route::post('register/google/complete', [GoogleAuthController::class, 'complete'])->name('register.google-complete.store');
});

// resident-writes caps how much a resident can submit across every page; the named limits on
// single routes below (AppServiceProvider::configureRateLimiting) are tighter.
// A self-registered resident sends their RBI form here before they can use anything else
// (EnsureRegistrationComplete); no `verified`, since approving the form verifies the account.
Route::middleware(['auth', 'throttle:resident-writes'])->group(function () {
    Route::get('registration-form', [RegistrationSubmissionController::class, 'show'])->name('registration-form.show');
    Route::post('registration-form', [RegistrationSubmissionController::class, 'store'])
        ->middleware('throttle:registration-form')
        ->name('registration-form.store');
    Route::get('registration-documents/{document}', [RegistrationSubmissionController::class, 'document'])->name('registration-documents.show');

    // Address lists for the cascading pickers (region > province > city > barangay). Public
    // reference data, and the registration form needs them before the account is approved.
    Route::get('psgc/regions', [PsgcController::class, 'regions'])->name('psgc.regions');
    Route::get('psgc/{code}/children', [PsgcController::class, 'children'])->name('psgc.children');

    // In-app notifications, personal to whoever is signed in. Open to an account still waiting for
    // approval too: that is where it hears that its form was sent back.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->middleware('throttle:notifications')->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware('throttle:notifications')->name('notifications.read-all');

    // The first sign-in of an account whose password an admin chose (EnsurePasswordChanged).
    Route::get('choose-password', [ChoosePasswordController::class, 'edit'])->name('password.choose');
    Route::post('choose-password', [ChoosePasswordController::class, 'update'])->middleware('throttle:password-change')->name('password.choose.store');
});

// Posted by browsers, with no session or form token (see CspReportController).
Route::post('csp-report', CspReportController::class)->withoutMiddleware('web')->middleware('throttle:csp-reports')->name('csp-report');

Route::middleware(['auth', 'registration.complete', 'verified', 'throttle:resident-writes'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('help', [HelpController::class, 'index'])->name('help');
    Route::post('onboarding/dismiss', [HelpController::class, 'dismissOnboarding'])->middleware('throttle:onboarding')->name('onboarding.dismiss');
    Route::post('onboarding/restore', [HelpController::class, 'restoreOnboarding'])->middleware('throttle:onboarding')->name('onboarding.restore');

    // Writing resident/household records is barangay-level work; the super admin
    // has read-only, city-wide oversight. Registered before the read routes so
    // 'residents/create' is not captured by 'residents/{resident}'.
    Route::middleware('role:barangay_admin,bhw')->group(function () {
        Route::get('residents/search', [ResidentController::class, 'search'])->name('residents.search');
        Route::resource('residents', ResidentController::class)->except(['index', 'show']);
        Route::post('residents/{resident}/toggle', [ResidentController::class, 'toggleActive'])->name('residents.toggle');
        Route::post('resident-accounts/{account}/verify-email', [ResidentAccountVerificationController::class, 'store'])->name('resident-accounts.verify-email');
        Route::post('resident-registrations/{registration}/approve', [ResidentRegistrationController::class, 'approve'])->name('resident-registrations.approve');
        Route::post('resident-registrations/{registration}/return', [ResidentRegistrationController::class, 'returnForChanges'])->name('resident-registrations.return');
        Route::post('resident-registrations/{registration}/reject', [ResidentRegistrationController::class, 'reject'])->name('resident-registrations.reject');
        Route::post('sector-lists/{code}/residents', [SectorListController::class, 'store'])->name('sector-lists.store');
        Route::post('sector-lists/{code}/residents/{resident}/verify', [SectorListController::class, 'verify'])->name('sector-lists.verify');
        Route::post('sector-lists/{code}/residents/{resident}/unverify', [SectorListController::class, 'unverify'])->name('sector-lists.unverify');
        Route::post('duplicate-alerts/{alert}/resolve', [DuplicateAlertController::class, 'resolve'])->name('duplicate-alerts.resolve');
        Route::post('duplicate-alerts/{alert}/dismiss', [DuplicateAlertController::class, 'dismiss'])->name('duplicate-alerts.dismiss');
        Route::post('duplicate-alerts/{alert}/escalate', [DuplicateAlertController::class, 'escalate'])->name('duplicate-alerts.escalate');
        Route::get('households/search', [HouseholdController::class, 'search'])->name('households.search');
        Route::resource('households', HouseholdController::class)->only(['create', 'store', 'edit', 'update']);
        Route::put('households/{household}/leader', [HouseholdController::class, 'setLeader'])->name('households.leader.update');
        Route::get('households/{household}/member-search', [HouseholdMemberController::class, 'search'])->name('households.members.search');
        Route::post('households/{household}/members', [HouseholdMemberController::class, 'store'])->name('households.members.store');
        Route::delete('households/{household}/members/{resident}', [HouseholdMemberController::class, 'destroy'])->name('households.members.destroy');
        Route::post('households/{household}/wellbeing-assessments', [HouseholdWellbeingAssessmentController::class, 'store'])
            ->name('households.wellbeing-assessments.store');
    });

    // Barangay resident-profiling module (barangay staff + super admin).
    Route::middleware('role:super_admin,barangay_admin,bhw')->group(function () {
        Route::resource('residents', ResidentController::class)->only(['index', 'show']);
        Route::get('sector-lists/{code?}', [SectorListController::class, 'index'])->name('sector-lists.index');
        Route::get('resident-registrations', [ResidentRegistrationController::class, 'index'])->name('resident-registrations.index');
        Route::get('resident-registrations/{registration}', [ResidentRegistrationController::class, 'show'])->name('resident-registrations.show');
        Route::delete('residents/{resident}/permanent', [ResidentController::class, 'forceDestroy'])->middleware('role:super_admin')->name('residents.force-destroy');
        Route::resource('households', HouseholdController::class)->only(['index', 'show']);

        Route::get('duplicate-alerts', [DuplicateAlertController::class, 'index'])->name('duplicate-alerts.index');

        // Reporting & visualization module (Objective 3).
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/print', [ReportController::class, 'print'])->name('reports.print');
        Route::get('reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
        Route::get('reports/export/csv', [ReportController::class, 'exportCsv'])->name('reports.export.csv');
    });

    // Which barangays resiTrack is deployed to - a city-wide decision, so super admin only.
    Route::middleware('role:super_admin')->group(function () {
        Route::get('barangays', [BarangayController::class, 'index'])->name('barangays.index');
        Route::post('barangays', [BarangayController::class, 'store'])->name('barangays.store');

        Route::get('sus-results', [SusResultsController::class, 'index'])->name('sus-results.index');
        Route::get('sus-results/export', [SusResultsController::class, 'export'])->name('sus-results.export');
        Route::delete('sus-results/{response}', [SusResultsController::class, 'destroy'])->name('sus-results.destroy');
    });

    // Staff account management - admin-only (excludes bhw). The one route
    // group where barangay_admin and bhw actually differ.
    Route::middleware('role:super_admin,barangay_admin')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::post('staff/{staff}/toggle', [StaffController::class, 'toggleActive'])->name('staff.toggle');
        Route::post('staff/{staff}/reset-password', [StaffController::class, 'resetPassword'])->name('staff.reset-password');
        Route::get('partner-agencies', [PartnerAgencyController::class, 'index'])->name('partner-agencies.index');
        Route::post('partner-agencies', [PartnerAgencyController::class, 'storeAgency'])->middleware('role:super_admin')->name('partner-agencies.store');
        Route::put('partner-agencies/{agency}', [PartnerAgencyController::class, 'updateAgency'])->middleware('role:super_admin')->name('partner-agencies.update');
        Route::post('partner-agency-accounts', [PartnerAgencyController::class, 'storeAccount'])->name('partner-agency-accounts.store');
        Route::put('partner-agency-accounts/{account}', [PartnerAgencyController::class, 'updateAccount'])->name('partner-agency-accounts.update');
        Route::post('partner-agency-accounts/{account}/toggle', [PartnerAgencyController::class, 'toggleAccount'])->name('partner-agency-accounts.toggle');
    });

    Route::middleware('role:bhw,barangay_admin,super_admin')->group(function () {
        Route::get('account-recovery', [PasswordRecoveryController::class, 'index'])->name('account-recovery.index');
        Route::post('account-recovery/{recoveryRequest}/approve', [PasswordRecoveryController::class, 'approve'])->name('account-recovery.approve');
        Route::post('account-recovery/{recoveryRequest}/reject', [PasswordRecoveryController::class, 'reject'])->name('account-recovery.reject');
        Route::post('account-recovery/{recoveryRequest}/password', [PasswordRecoveryController::class, 'updatePassword'])->name('account-recovery.password.update');
    });

    // Partner-agency programs module.
    // Program management (create/edit/delete) is restricted to agencies; browsing
    // and application review routes apply their own finer-grained checks.
    Route::get('my-applications', [ProgramApplicationController::class, 'mine'])->name('applications.mine');

    // A resident changes or withdraws their own pending application.
    Route::middleware('role:resident')->group(function () {
        Route::patch('my-applications/{application}', [ProgramApplicationController::class, 'updateMine'])->name('applications.update-mine');
        Route::delete('my-applications/{application}', [ProgramApplicationController::class, 'cancel'])->name('applications.cancel');
    });

    Route::middleware('role:partner_agency,super_admin')->group(function () {
        Route::get('programs/create', [ProgramController::class, 'create'])->name('programs.create');
        Route::get('programs/eligibility-preview', [ProgramController::class, 'eligibilityPreview'])->name('programs.eligibility-preview');
        Route::post('programs', [ProgramController::class, 'store'])->name('programs.store');
        Route::get('programs/{program}/edit', [ProgramController::class, 'edit'])->name('programs.edit');
        Route::put('programs/{program}', [ProgramController::class, 'update'])->name('programs.update');
        Route::delete('programs/{program}', [ProgramController::class, 'destroy'])->name('programs.destroy');
        Route::get('applications/review', [ProgramApplicationController::class, 'review'])->name('applications.review');
        Route::patch('applications/{application}', [ProgramApplicationController::class, 'update'])->name('applications.update');
        Route::get('beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
        Route::delete('programs/{program}/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'destroy'])->name('beneficiaries.destroy');
    });

    // An agency's own org profile - self-service editing of its own contact
    // details, distinct from partner-agencies.update which is super-admin-only
    // management of any agency (see PartnerAgencyController::ownAgency()).
    Route::middleware('role:partner_agency')->group(function () {
        Route::get('agency-profile', [PartnerAgencyController::class, 'showProfile'])->name('agency-profile.show');
        Route::put('agency-profile', [PartnerAgencyController::class, 'updateProfile'])->name('agency-profile.update');

        // Recording that beneficiaries actually claimed what a program gives (the agency's own counter).
        Route::post('programs/{program}/claims', [ProgramClaimController::class, 'store'])->name('program-claims.store');
        Route::delete('programs/{program}/claims/{claim}', [ProgramClaimController::class, 'destroy'])->name('program-claims.destroy');
    });

    // A resident for themselves, or barangay staff endorsing a resident of their own barangay.
    Route::post('programs/{program}/apply', [ProgramApplicationController::class, 'store'])->middleware(['role:resident,barangay_admin,bhw', 'throttle:program-apply'])->name('programs.apply');

    // Announcements - BHWs have no access; posting/deleting restricted to admins.
    Route::get('announcements', [AnnouncementController::class, 'index'])
        ->middleware('role:super_admin,barangay_admin,partner_agency,resident')
        ->name('announcements.index');

    // A resident's own read and pinned marks - they only change that person's list.
    Route::middleware('role:resident')->group(function () {
        Route::post('announcements/{announcement}/read', [AnnouncementController::class, 'markRead'])->name('announcements.read');
        Route::post('announcements/{announcement}/pin', [AnnouncementController::class, 'togglePin'])->name('announcements.pin');
    });

    Route::middleware('role:super_admin,barangay_admin')->group(function () {
        Route::get('announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('announcements/{announcement}/end', [AnnouncementController::class, 'end'])->name('announcements.end');
        Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });

    Route::middleware('role:resident')->group(function () {
        Route::get('settings/account', [AccountDeletionRequestController::class, 'create'])->name('account-deletion.create');
        Route::post('settings/account/deletion-request', [AccountDeletionRequestController::class, 'store'])->middleware('throttle:account-requests')->name('account-deletion.store');

        // Resident services: digital ID, household, certificates, reports.
        Route::get('my-id', [ResidentIdController::class, 'show'])->name('resident-id.show');
        Route::get('my-household', [MyHouseholdController::class, 'show'])->name('my-household.show');
        Route::put('my-household/leader', [MyHouseholdController::class, 'setLeader'])->middleware('throttle:household-leader')->name('my-household.leader');
        Route::get('documents', [DocumentRequestController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentRequestController::class, 'store'])->middleware('throttle:documents')->name('documents.store');
        Route::delete('documents/{documentRequest}', [DocumentRequestController::class, 'cancel'])->middleware('throttle:documents-cancel')->name('documents.cancel');
        Route::get('concerns', [ConcernController::class, 'index'])->name('concerns.index');
        Route::post('concerns', [ConcernController::class, 'store'])->middleware('throttle:concerns')->name('concerns.store');
    });

    // Barangay-level service desks: certificates and residents' reports.
    Route::middleware('role:barangay_admin,bhw')->group(function () {
        Route::get('document-requests', [DocumentRequestController::class, 'manage'])->name('document-requests.index');
        Route::patch('document-requests/{documentRequest}', [DocumentRequestController::class, 'update'])->name('document-requests.update');
        Route::get('resident-concerns', [ConcernController::class, 'manage'])->name('resident-concerns.index');
        Route::patch('resident-concerns/{concern}', [ConcernController::class, 'update'])->name('resident-concerns.update');
    });

    // Opened by scanning a resident's ID card QR code.
    Route::get('verify/{residentId}', [ResidentIdController::class, 'verify'])
        ->middleware('role:super_admin,barangay_admin,bhw,partner_agency')
        ->name('resident-id.verify');

    // Payout and service-day schedules; owner checks are in the controller.
    Route::middleware('role:partner_agency,super_admin')->group(function () {
        Route::post('programs/{program}/schedules', [ProgramScheduleController::class, 'store'])->name('program-schedules.store');
        Route::delete('program-schedules/{schedule}', [ProgramScheduleController::class, 'destroy'])->name('program-schedules.destroy');
    });

    // Who did what: the audit trail, scoped to the admin's barangay (city-wide for the super admin).
    Route::get('activity-log', [ActivityLogController::class, 'index'])
        ->middleware('role:super_admin,barangay_admin')
        ->name('activity-log.index');

    // Everyone signed in can read the hotlines; admins maintain their own list.
    Route::get('hotlines', [HotlineController::class, 'index'])->name('hotlines.index');
    Route::middleware('role:super_admin,barangay_admin')->group(function () {
        Route::post('hotlines', [HotlineController::class, 'store'])->name('hotlines.store');
        Route::delete('hotlines/{hotline}', [HotlineController::class, 'destroy'])->name('hotlines.destroy');
    });

    Route::middleware('role:super_admin,barangay_admin')->group(function () {
        Route::get('account-deletion-requests', [AccountDeletionRequestController::class, 'index'])->name('account-deletion-requests.index');
        Route::post('account-deletion-requests/{deletionRequest}/approve', [AccountDeletionRequestController::class, 'approve'])->name('account-deletion-requests.approve');
        Route::post('account-deletion-requests/{deletionRequest}/reject', [AccountDeletionRequestController::class, 'reject'])->name('account-deletion-requests.reject');
        Route::get('account-reactivation-requests', [AccountReactivationRequestController::class, 'index'])->name('account-reactivation-requests.index');
        Route::post('account-reactivation-requests/{reactivationRequest}/approve', [AccountReactivationRequestController::class, 'approve'])->name('account-reactivation-requests.approve');
        Route::post('account-reactivation-requests/{reactivationRequest}/reject', [AccountReactivationRequestController::class, 'reject'])->name('account-reactivation-requests.reject');
    });

    // Self-service profile editing - personal to whichever resident record the
    // acting user is linked to (not role-gated; scoped inside the controller).
    Route::get('my-profile', [MyProfileController::class, 'edit'])->name('my-profile.edit');
    Route::put('my-profile', [MyProfileController::class, 'update'])->middleware('throttle:profile-edits')->name('my-profile.update');
});

Route::get('programs', [ProgramController::class, 'index'])->name('programs.index');
Route::get('programs/{program}', [ProgramController::class, 'show'])->name('programs.show');

require __DIR__.'/settings.php';
