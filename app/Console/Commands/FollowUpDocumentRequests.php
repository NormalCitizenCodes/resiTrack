<?php

namespace App\Console\Commands;

use App\Models\DocumentRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Certificate requests nobody acted on. Each notice goes out once:
 * - still being prepared after FOLLOW_UP_DAYS: the resident is told it is taking long;
 * - ready but not picked up after FOLLOW_UP_DAYS: the resident is reminded;
 * - ready but not picked up after UNCLAIMED_AFTER_DAYS: closed as not claimed, so the resident
 *   can ask again and staff know the paper can be filed away.
 * Staff get one note per barangay listing what just became overdue, so they can call the resident.
 * Requests marked skip_follow_up (those already open when this was added) are left alone.
 */
class FollowUpDocumentRequests extends Command
{
    protected $signature = 'documents:follow-up';

    protected $description = 'Remind residents and staff about certificate requests nobody acted on, and close unclaimed ones';

    /** @var array<int, array{delayed: int, waiting: int, closed: int}> per barangay */
    private array $forStaff = [];

    public function handle(): int
    {
        // The same command object can run twice in one process (tests, Artisan::call), so start clean.
        $this->forStaff = [];

        $closed = $this->closeUnclaimed();
        $waiting = $this->remindPickup();
        $delayed = $this->noticeDelays();
        $this->tellStaff();

        $this->components->info("Certificate follow-up: {$delayed} delayed, {$waiting} pickup reminder(s), {$closed} closed as not claimed.");

        return self::SUCCESS;
    }

    private function closeUnclaimed(): int
    {
        $count = 0;

        DocumentRequest::query()
            ->where('skip_follow_up', false)
            ->where('status', DocumentRequest::STATUS_READY)
            ->where('ready_at', '<=', now()->subDays(DocumentRequest::UNCLAIMED_AFTER_DAYS))
            ->eachById(function (DocumentRequest $request) use (&$count): void {
                $request->update(['status' => DocumentRequest::STATUS_UNCLAIMED, 'unclaimed_at' => now()]);

                AuditLogger::record('update', 'document_requests', $request->id, ['status' => DocumentRequest::STATUS_READY], [
                    'status' => DocumentRequest::STATUS_UNCLAIMED,
                    'reference_no' => $request->reference_no,
                    'type' => $request->type,
                ], asSystem: true);

                NotificationService::notify(
                    $request->requested_by,
                    $request->resident_id,
                    'document_request',
                    "Your {$request->typeLabel()} was not picked up",
                    "Request {$request->reference_no} was ready for ".DocumentRequest::UNCLAIMED_AFTER_DAYS.' days and was not picked up, so it is now closed. If you still need it, send a new request or ask at the Barangay Hall.',
                    null,
                    route('documents.index'),
                );

                $this->count($request, 'closed');
                $count++;
            });

        return $count;
    }

    private function remindPickup(): int
    {
        $count = 0;

        DocumentRequest::query()
            ->where('skip_follow_up', false)
            ->where('status', DocumentRequest::STATUS_READY)
            ->whereNull('pickup_reminded_at')
            ->where('ready_at', '<=', now()->subDays(DocumentRequest::FOLLOW_UP_DAYS))
            ->eachById(function (DocumentRequest $request) use (&$count): void {
                $request->update(['pickup_reminded_at' => now()]);

                $deadline = $request->ready_at?->copy()->addDays(DocumentRequest::UNCLAIMED_AFTER_DAYS)->setTimezone('Asia/Manila')->format('F j, Y');

                NotificationService::notify(
                    $request->requested_by,
                    $request->resident_id,
                    'document_request',
                    "Your {$request->typeLabel()} is still waiting for you",
                    "Request {$request->reference_no} is ready for pickup at the Barangay Hall. Please pick it up by {$deadline}, or the request will be closed. Bring a valid ID.",
                    null,
                    route('documents.index'),
                );

                $this->count($request, 'waiting');
                $count++;
            });

        return $count;
    }

    private function noticeDelays(): int
    {
        $count = 0;

        DocumentRequest::query()
            ->where('skip_follow_up', false)
            ->where('status', DocumentRequest::STATUS_PENDING)
            ->whereNull('delay_notified_at')
            ->where('created_at', '<=', now()->subDays(DocumentRequest::FOLLOW_UP_DAYS))
            ->eachById(function (DocumentRequest $request) use (&$count): void {
                $request->update(['delay_notified_at' => now()]);

                NotificationService::notify(
                    $request->requested_by,
                    $request->resident_id,
                    'document_request',
                    "Your {$request->typeLabel()} request is taking longer than usual",
                    "Request {$request->reference_no} has been waiting for more than ".DocumentRequest::FOLLOW_UP_DAYS." days. The barangay has been reminded. You can also ask at the Barangay Hall and mention {$request->reference_no}.",
                    null,
                    route('documents.index'),
                );

                $this->count($request, 'delayed');
                $count++;
            });

        return $count;
    }

    /** @param 'delayed'|'waiting'|'closed' $what */
    private function count(DocumentRequest $request, string $what): void
    {
        $this->forStaff[$request->barangay_id] ??= ['delayed' => 0, 'waiting' => 0, 'closed' => 0];
        $this->forStaff[$request->barangay_id][$what]++;
    }

    /** One note per barangay to its BHWs and secretary, not one per request. */
    private function tellStaff(): void
    {
        foreach ($this->forStaff as $barangayId => $counts) {
            $lines = array_filter([
                $counts['delayed'] > 0 ? "{$counts['delayed']} request(s) still being prepared after ".DocumentRequest::FOLLOW_UP_DAYS.' days.' : null,
                $counts['waiting'] > 0 ? "{$counts['waiting']} certificate(s) ready for ".DocumentRequest::FOLLOW_UP_DAYS.' days and not picked up. The residents were reminded; you may also call them.' : null,
                $counts['closed'] > 0 ? "{$counts['closed']} certificate(s) not picked up after ".DocumentRequest::UNCLAIMED_AFTER_DAYS.' days were closed as Not claimed. You can still release one if the resident comes.' : null,
            ]);

            User::query()
                ->whereIn('role', [User::ROLE_BHW, User::ROLE_BARANGAY_ADMIN])
                ->where('barangay_id', $barangayId)
                ->pluck('id')
                ->each(fn (int $staffId) => NotificationService::notify(
                    $staffId,
                    null,
                    'document_request',
                    'Certificate requests need attention',
                    implode("\n", $lines),
                    null,
                    route('document-requests.index', ['status' => $counts['delayed'] > 0 ? DocumentRequest::STATUS_PENDING : DocumentRequest::STATUS_READY]),
                ));
        }
    }
}
