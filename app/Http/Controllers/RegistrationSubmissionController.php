<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitRegistrationRequest;
use App\Models\BarangayZone;
use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\PsgcAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A self-registered resident fills in their RBI form and attaches proof online, so they no
 * longer have to visit the Barangay Hall to be profiled. Until staff approve it, this is the
 * only page their account opens (EnsureRegistrationComplete). The in-person form stays as the
 * fallback for anyone who cannot do it online.
 */
class RegistrationSubmissionController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->isPendingProfiling()) {
            return redirect()->route('dashboard');
        }

        $submission = $user->registrationSubmission()->with('documents')->first();

        return Inertia::render('registration-form', [
            'account' => ['name' => $user->name, 'email' => $user->email],
            'barangayName' => $user->barangay?->name,
            'submission' => $submission ? $this->submissionPayload($submission) : null,
            'addressDefaults' => app(PsgcAddress::class)->defaultsFor($user->barangay),
            'zones' => BarangayZone::query()->where('barangay_id', $user->barangay_id)->orderBy('zone_name')->get(['id', 'zone_name']),
        ]);
    }

    public function store(SubmitRegistrationRequest $request): RedirectResponse
    {
        $user = $request->user();
        $previous = $user->registrationSubmission;
        $stored = [];

        try {
            $submission = DB::transaction(function () use ($request, $user, &$stored) {
                $submission = RegistrationSubmission::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'barangay_id' => $user->barangay_id,
                        'status' => RegistrationSubmission::STATUS_PENDING,
                        'data' => RegistrationSubmission::withoutStaleHousehold(Arr::except($request->validated(), ['documents', 'remove_documents'])),
                        'review_note' => null,
                        'submitted_at' => Carbon::now(),
                    ],
                );

                // Only this submission's own files can be dropped; the model removes the file too.
                $submission->documents()
                    ->whereIn('id', array_map('intval', (array) $request->input('remove_documents', [])))
                    ->get()
                    ->each->delete();

                foreach (array_keys(RegistrationSubmission::DOCUMENT_TYPES) as $type) {
                    /** @var array<int, UploadedFile> $files */
                    $files = (array) $request->file("documents.{$type}", []);

                    foreach ($files as $file) {
                        $path = $file->store("registrations/{$user->id}", 'documents');
                        $stored[] = $path;

                        $submission->documents()->create([
                            'type' => $type,
                            'path' => $path,
                            // Cut to 200 characters without splitting a multi-byte one.
                            'original_name' => (string) preg_replace('/^(.{0,200}).*$/us', '$1', $file->getClientOriginalName()),
                            'mime_type' => (string) $file->getMimeType(),
                            'size' => (int) $file->getSize(),
                        ]);
                    }
                }

                return $submission;
            });
        } catch (\Throwable $exception) {
            // The rows rolled back, so the files saved for them must go too.
            Storage::disk('documents')->delete($stored);

            throw $exception;
        }

        AuditLogger::record('submit', 'registration_submissions', $submission->id, null, [
            'name' => $user->name,
            'resubmitted' => $previous !== null,
        ]);
        NotificationService::notifyRegistrationSubmitted($submission, $user, $previous !== null);

        return redirect()
            ->route('registration-form.show')
            ->with('success', 'Your registration form was sent. Your barangay will review it and let you know.');
    }

    /**
     * Opens one uploaded file. Only the resident who sent it, or the secretary or a BHW of their
     * barangay, ever sees it; the super admin has no desk and does not. Staff views are logged,
     * like printed name lists, because these are IDs.
     */
    public function document(Request $request, RegistrationDocument $document): StreamedResponse
    {
        $viewer = $request->user();
        $submission = $document->submission;

        $isOwner = $submission->user_id === $viewer->id;
        $isStaff = $viewer->hasRole(User::ROLE_BARANGAY_ADMIN, User::ROLE_BHW) && $viewer->barangay_id === $submission->barangay_id;

        abort_unless($isOwner || $isStaff, 403, 'You cannot open this document.');

        if ($isStaff) {
            AuditLogger::record('view', 'registration_documents', $document->id, null, [
                'name' => $submission->user?->name,
                'type' => $document->label(),
                'account_id' => $submission->user_id,
            ]);
        }

        return Storage::disk('documents')->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * @return array<string, mixed>
     */
    private function submissionPayload(RegistrationSubmission $submission): array
    {
        return [
            'status' => $submission->status,
            'data' => $submission->data,
            'review_note' => $submission->review_note,
            'submitted_at' => $submission->submitted_at?->copy()->setTimezone('Asia/Manila')->format('F j, Y g:i A'),
            'documents' => $submission->documents->map(fn (RegistrationDocument $document) => [
                'id' => $document->id,
                'type' => $document->type,
                'label' => $document->label(),
                'original_name' => $document->original_name,
                'size' => $document->size,
                'url' => route('registration-documents.show', $document),
            ])->values(),
        ];
    }
}
