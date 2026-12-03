<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Concern;
use App\Models\DocumentRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns raw audit_logs rows into sentences a barangay admin can read
 * ("Registered resident Juan Dela Cruz"), and groups them into the categories
 * the Activity Log filters by. Staff-facing, so English.
 *
 * Unknown (action, table) pairs still show, as a humanized fallback, so a
 * new AuditLogger call never silently disappears from the log.
 */
class ActivityLogPresenter
{
    public const CATEGORIES = [
        'records' => 'Residents and households',
        'programs' => 'Programs and announcements',
        'services' => 'Certificates, reports and ID checks',
        'accounts' => 'Accounts and staff',
        'reports' => 'Report exports',
        'signins' => 'Sign-ins',
    ];

    private const RECORD_TABLES = ['residents', 'households', 'household_wellbeing_assessments', 'duplicate_alerts', 'resident_sectors'];

    private const PROGRAM_TABLES = ['programs', 'program_applications', 'program_schedules', 'program_claims', 'beneficiaries', 'announcements'];

    private const SERVICE_TABLES = ['document_requests', 'concerns', 'hotlines'];

    private const ACCOUNT_TABLES = ['users', 'account_deletion_requests', 'account_reactivation_requests', 'password_recovery_requests', 'partner_agencies', 'registration_submissions', 'registration_documents'];

    /**
     * Book-keeping rows that always come paired with a clearer one (the
     * "reviewed" row beside "approved"/"rejected", the barangay assignment
     * beside the account creation). Hidden so each action reads once.
     */
    public const HIDDEN_ACTIONS = ['deletion_request_reviewed', 'partner_agency_barangay_assigned'];

    /**
     * @param  Builder<AuditLog>  $query
     */
    public static function whereCategory(Builder $query, string $category): void
    {
        match ($category) {
            'signins' => $query->where('action', 'login'),
            'reports' => $query->where('action', 'generated_report'),
            'records' => $query->whereIn('table_affected', self::RECORD_TABLES)->where('action', '!=', 'verify_id'),
            'programs' => $query->whereIn('table_affected', self::PROGRAM_TABLES),
            'services' => $query->where(fn ($q) => $q->whereIn('table_affected', self::SERVICE_TABLES)->orWhere('action', 'verify_id')),
            'accounts' => $query->whereIn('table_affected', self::ACCOUNT_TABLES)->where('action', '!=', 'login'),
            default => null,
        };
    }

    /**
     * @return array{summary: string, subject: string|null, note: string|null, link: string|null}
     */
    public function describe(AuditLog $log): array
    {
        $new = $this->decode($log->new_value);
        $old = $this->decode($log->old_value);
        $value = fn (string $key): ?string => isset($new[$key]) && is_scalar($new[$key]) ? (string) $new[$key]
            : (isset($old[$key]) && is_scalar($old[$key]) ? (string) $old[$key] : null);

        $id = $log->record_id;
        $selfService = ($new['source'] ?? null) === 'self_service';
        $documentLabel = DocumentRequest::TYPE_LABELS[$value('type') ?? ''] ?? 'certificate';
        $concernLabel = Concern::CATEGORY_LABELS[$value('category') ?? ''] ?? null;

        [$summary, $subject, $note, $link] = match ($log->action.'|'.$log->table_affected) {
            'login|users' => ['Signed in', null, null, null],

            'create|residents' => ['Registered resident', $value('name'), null, $id ? "/residents/{$id}" : null],
            'update|residents' => ($new['source'] ?? null) === 'system'
                ? ($value('sector')
                    ? [$value('sector_change') === 'removed' ? 'Sector ended with age' : 'Became eligible with age', $value('name'), $value('sector'), $id ? "/residents/{$id}" : null]
                    : ['Pregnancy ended automatically', $value('name'), 'The expected month passed.', $id ? "/residents/{$id}" : null])
                : ($selfService
                    ? ['Updated their own profile', null, $value('pregnancy') ? 'Pregnancy '.$value('pregnancy') : null, null]
                    : ['Updated resident', $value('name'), null, $id ? "/residents/{$id}" : null]),
            'deactivate|residents' => ['Deactivated resident', $value('name'), null, $id ? "/residents/{$id}" : null],
            'activate|residents' => ['Reactivated resident', $value('name'), null, $id ? "/residents/{$id}" : null],
            'force_delete|residents' => ['Permanently deleted resident', trim(($value('name') ?? '').' '.($value('resident_id') ? '('.$value('resident_id').')' : '')), null, null],
            'verify_id|residents' => [
                $value('result') === 'valid' ? 'Scanned a genuine ID card' : 'Scanned an ID card that did not verify',
                $value('resident_id'),
                null,
                $value('result') === 'valid' && $id ? "/residents/{$id}" : null,
            ],

            'create|program_claims' => ['Recorded a program claim', trim(($value('name') ?? '').($value('program') ? ', '.$value('program') : '')), null, $value('program_id') ? '/programs/'.$value('program_id') : null],
            'delete|program_claims' => ['Removed a program claim', trim(($value('name') ?? '').($value('program') ? ', '.$value('program') : '')), null, $value('program_id') ? '/programs/'.$value('program_id') : null],
            'update|households' => ['Updated household', $value('household_number'), $value('changed'), $id ? "/households/{$id}" : null],
            'create|households' => ['Registered household', $value('household_number'), null, $id ? "/households/{$id}" : null],
            'verify|resident_sectors' => ['Verified a beneficiary', $value('name'), $value('sector') ? $value('sector').' Beneficiary' : null, $id ? "/residents/{$id}" : null],
            'add|resident_sectors' => ['Added a resident to a beneficiary list', $value('name'), $value('sector') ? $value('sector').' Beneficiary' : null, $id ? "/residents/{$id}" : null],
            'unverify|resident_sectors' => ['Removed a resident from a beneficiary list', $value('name'), trim(($value('sector') ?? '').($value('reason') ? ': '.$value('reason') : '')) ?: null, $id ? "/residents/{$id}" : null],
            'create|household_wellbeing_assessments' => ['Recorded a wellbeing assessment', null, null, $value('household_id') ? '/households/'.$value('household_id') : null],

            'resolve|duplicate_alerts' => ['Resolved a duplicate alert', $value('name'), $value('name') ? 'Deactivated as a duplicate' : null, '/duplicate-alerts'],
            'dismiss|duplicate_alerts' => ['Marked a duplicate alert as not a duplicate', null, null, '/duplicate-alerts'],
            'escalate|duplicate_alerts' => ['Escalated a duplicate alert to the admin', null, $value('note'), '/duplicate-alerts'],

            'create|programs' => ['Published program', $value('title'), null, $id ? "/programs/{$id}" : null],
            'update|programs' => ['Edited program', $value('title'), null, $id ? "/programs/{$id}" : null],
            'archive|programs' => ['Closed program, kept for its beneficiaries', $value('title'), null, $id ? "/programs/{$id}" : null],
            'remove|beneficiaries' => ['Removed a beneficiary', trim(($value('name') ?? '').($value('program') ? ', '.$value('program') : '')), $value('reason'), $value('program_id') ? '/programs/'.$value('program_id') : null],
            'delete|programs' => ['Deleted program', $value('title'), null, null],
            'apply|program_applications' => $log->user?->role === 'resident'
                ? ['Applied to', $value('program'), null, null]
                : ['Endorsed '.($value('resident') ?? 'a resident').' for', $value('program'), null, null],
            'approve|program_applications' => ['Approved an application for', $value('program'), null, null],
            'reject|program_applications' => [$value('program') ? 'Rejected an application for' : 'Rejected a program application', $value('program'), null, null],
            'update|program_applications' => ['Edited their application to', $value('program'), null, null],
            'cancel|program_applications' => ['Cancelled their application to', $value('program'), null, null],
            'create|program_schedules' => ['Posted a claim date for', $value('program'), null, null],
            'delete|program_schedules' => ['Cancelled a claim date for', $value('program'), null, null],
            'create|announcements' => ['Posted announcement', $value('title'), null, '/announcements'],
            'update|announcements' => ['Edited announcement', $value('title'), $value('changed'), '/announcements'],
            'end|announcements' => ['Ended the emergency', $value('title'), null, '/announcements'],
            'delete|announcements' => ['Deleted announcement', $value('title'), null, null],

            'create|document_requests' => ['Requested a '.$documentLabel, $value('reference_no'), null, null],
            'delete|document_requests' => ['Cancelled certificate request', $value('reference_no'), null, null],
            'update|document_requests' => [$this->documentStep($value('status')), $value('reference_no'), null, null],
            'create|concerns' => ['Reported a concern'.($concernLabel ? " ({$concernLabel})" : ''), $value('reference_no'), null, null],
            'update|concerns' => ['Set a resident concern to '.str_replace('_', ' ', $value('status') ?? 'updated'), $value('reference_no'), $value('response'), null],
            'create|hotlines' => ['Added hotline', trim(($value('name') ?? '').' '.($value('number') ?? '')), null, '/hotlines'],
            'delete|hotlines' => ['Removed hotline', trim(($value('name') ?? '').' '.($value('number') ?? '')), null, '/hotlines'],

            'create|barangays' => ['Added barangay', $value('name'), null, '/barangays'],

            'create|users' => ['Created a staff account for', trim(($value('name') ?? '').' '.($value('role') ? '('.str_replace('_', ' ', $value('role')).')' : '')), null, null],
            'deactivate|users' => ['Deactivated the staff account of', $value('name'), null, null],
            'reactivate|users' => ['Reactivated the staff account of', $value('name'), null, null],
            'account_deactivated|users' => ['Deactivated a resident\'s login account', null, null, null],
            'account_reactivated|users' => ['Reactivated a resident\'s login account', null, null, null],
            'move_account|users' => ['Moved a login to the kept record of', $value('name'), null, $value('resident_id') ? '/residents/'.$value('resident_id') : null],
            'self_deactivate|users' => ['Deactivated their own staff account', null, null, null],
            'choose_password|users' => ['Chose their own password', null, null, null],
            'password_reset|users' => ['Set a new password for', $value('name'), null, null],
            'submit|registration_submissions' => [$value('resubmitted') ? 'Sent their corrected registration form' : 'Sent their registration form', null, null, null],
            'approve|registration_submissions' => ['Approved the online registration of', $value('name'), trim(($value('verified_sectors') ? 'Verified: '.$value('verified_sectors').'. ' : '').($value('seen_in_person') ? 'Proof seen in person: '.$value('seen_in_person').'. ' : '').($value('duplicate_note') ?? '')) ?: null, $value('resident_id') ? '/residents/'.$value('resident_id') : null],
            'return|registration_submissions' => ['Sent a registration form back for changes', $value('name'), $value('note'), null],
            'reject|registration_submissions' => ['Did not accept the online registration of', $value('name'), $value('note'), null],
            'purge|registration_documents' => ['Deleted uploaded registration files of', $value('name'), $value('why'), null],
            'view|registration_documents' => ['Opened a registration document of', $value('name'), $value('type'), null],
            'verify_email|users' => [
                'Verified the account of',
                $value('name'),
                $value('via') === 'google' ? 'Confirmed by signing in with Google' : 'Confirmed by barangay staff',
                null,
            ],
            'approve|password_recovery_requests' => ['Approved a password recovery request from', $value('name'), null, null],
            'reject|password_recovery_requests' => ['Rejected a password recovery request from', $value('name'), null, null],
            'deletion_requested|account_deletion_requests' => ['Asked for their account to be deleted', null, $value('reason'), null],
            'deletion_request_approved|account_deletion_requests' => ['Approved an account deletion request', null, null, null],
            'deletion_request_rejected|account_deletion_requests' => ['Rejected an account deletion request', null, null, null],
            'account_reactivation_requested|account_reactivation_requests' => ['Asked for their account to be reactivated', null, $value('reason'), null],
            'account_reactivation_approved|account_reactivation_requests' => ['Approved an account reactivation request', null, null, null],
            'account_reactivation_rejected|account_reactivation_requests' => ['Rejected an account reactivation request', null, null, null],
            'partner_agency_created|partner_agencies' => ['Added partner agency', $value('agency_name'), null, null],
            'partner_agency_updated|partner_agencies' => ['Updated partner agency', $value('agency_name'), null, null],
            'partner_agency_profile_updated|partner_agencies' => ['Updated their agency profile', null, null, null],
            'partner_agency_account_created|users' => ['Created a partner agency account', null, null, null],
            'partner_agency_account_updated|users' => ['Updated a partner agency account', null, null, null],
            'partner_agency_account_activated|users' => ['Activated a partner agency account', null, null, null],
            'partner_agency_account_deactivated|users' => ['Deactivated a partner agency account', null, null, null],

            'generated_report|sus_responses' => ['Exported the SUS answers', '(CSV)', null, '/sus-results'],
            'delete|sus_responses' => ['Deleted SUS answer', $value('number') ? '#'.$value('number') : null, null, '/sus-results'],
            'generated_report|sector_dashboard' => ['Exported the sector report', '('.strtoupper($value('format') ?? 'pdf').')', null, '/reports'],
            'generated_report|barangay_summary' => ['Printed the barangay summary report', $value('period'), null, '/reports'],
            'generated_report|resident_list' => ['Printed a resident list', $value('names') ? '(with names)' : '(counts only)', null, '/reports'],
            'generated_report|household_leaders' => ['Printed the household heads list', $value('period'), null, '/reports'],
            'generated_report|program_reach' => ['Printed the program reach report', $value('period'), null, '/reports'],
            'generated_report|resident_population' => ['Exported the resident list', '('.strtoupper($value('format') ?? 'csv').')', null, '/reports'],

            default => [ucfirst(str_replace('_', ' ', $log->action)).' '.str_replace('_', ' ', (string) $log->table_affected), null, null, null],
        };

        return [
            'summary' => $summary,
            'subject' => $subject === '' ? null : $subject,
            'note' => $note,
            'link' => $link,
        ];
    }

    public static function categoryOf(AuditLog $log): string
    {
        return match (true) {
            $log->action === 'login' => 'signins',
            $log->action === 'generated_report' => 'reports',
            $log->action === 'verify_id', in_array($log->table_affected, self::SERVICE_TABLES, true) => 'services',
            in_array($log->table_affected, self::RECORD_TABLES, true) => 'records',
            in_array($log->table_affected, self::PROGRAM_TABLES, true) => 'programs',
            default => 'accounts',
        };
    }

    private function documentStep(?string $status): string
    {
        return match ($status) {
            DocumentRequest::STATUS_READY => 'Marked ready for pickup: certificate request',
            DocumentRequest::STATUS_RELEASED => 'Released certificate request',
            DocumentRequest::STATUS_REJECTED => 'Declined certificate request',
            DocumentRequest::STATUS_UNCLAIMED => 'Closed as not claimed: certificate request',
            default => 'Updated certificate request',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(?string $json): array
    {
        $decoded = $json ? json_decode($json, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
