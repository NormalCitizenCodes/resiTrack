<?php

namespace App\Http\Controllers;

use App\Models\SusResponse;
use App\Services\AuditLogger;
use App\Services\SusResults;
use App\Support\Csv;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The answers to the usability questionnaire and their scores. Super admin only: they can hold names. */
class SusResultsController extends Controller
{
    public function index(SusResults $results): Response
    {
        return Inertia::render('sus/results', [
            ...$results->summary(),
            'average' => SusResults::AVERAGE,
            'open' => (bool) config('sus.open'),
            'link' => route('sus.show'),
            'qr_svg' => QrCode::svg(route('sus.show')),
            'responses' => SusResponse::query()->latest('id')->paginate(20)->through(fn (SusResponse $response) => [
                'id' => $response->id,
                'answered_at' => $response->created_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y g:i A'),
                'role' => SusResponse::ROLES[$response->role] ?? $response->role,
                'about' => implode(', ', [$response->barangay, SusResponse::AGE_GROUPS[$response->age_group] ?? $response->age_group, SusResponse::DEVICES[$response->device] ?? $response->device]),
                'answers' => array_map(fn (string $question) => $response->getAttribute($question), array_keys(SusResponse::STATEMENTS)),
                'score' => $response->score,
                'counted' => $response->countsInScore(),
                'tasks' => $response->taskLabels(),
                'contact' => implode(', ', array_filter([$response->name, $response->email])) ?: null,
                'comments' => $response->comments,
            ]),
        ]);
    }

    /** For a test answer, or for someone who asks for theirs to be removed. */
    public function destroy(SusResponse $response): RedirectResponse
    {
        AuditLogger::record('delete', 'sus_responses', $response->id, null, ['number' => (string) $response->id]);
        $response->delete();

        return back()->with('success', "Answer #{$response->id} was deleted.");
    }

    public function export(): StreamedResponse
    {
        AuditLogger::record('generated_report', 'sus_responses', null, null, ['format' => 'csv']);

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // Excel reads the file as UTF-8 only when it starts with this mark.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['No.', 'Answered (Manila time)', 'Group', 'Barangay', 'Age group', 'Device', 'Uses websites or apps', 'Tried in resiTrack', ...array_map(fn (string $question) => strtoupper($question).'. '.SusResponse::STATEMENTS[$question], array_keys(SusResponse::STATEMENTS)), 'SUS score', 'Name', 'Email', 'Comments', 'Counted in the scores']);

            SusResponse::query()->orderBy('id')->each(function (SusResponse $response) use ($out): void {
                fputcsv($out, array_map(Csv::text(...), [
                    $response->id,
                    $response->created_at?->copy()->setTimezone('Asia/Manila')->format('Y-m-d H:i'),
                    SusResponse::ROLES[$response->role] ?? $response->role,
                    $response->barangay,
                    SusResponse::AGE_GROUPS[$response->age_group] ?? $response->age_group,
                    SusResponse::DEVICES[$response->device] ?? $response->device,
                    SusResponse::WEB_USE[$response->web_use] ?? $response->web_use,
                    implode('; ', $response->taskLabels()),
                    ...array_map(fn (string $question) => $response->getAttribute($question), array_keys(SusResponse::STATEMENTS)),
                    $response->score,
                    $response->name,
                    $response->email,
                    $response->comments,
                    $response->countsInScore() ? 'Yes' : 'No, only watched the demo',
                ]));
            });

            fclose($out);
        }, 'resitrack-sus-'.Carbon::now('Asia/Manila')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
