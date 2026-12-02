<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSusResponseRequest;
use App\Models\Barangay;
use App\Models\SusResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The System Usability Scale questionnaire people answer right after a demo, at /sus. Anyone may
 * answer, signed in or not, and several people may use the same phone or computer one after another,
 * so nothing here depends on the account or the session.
 */
class SusController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('sus/form', [
            'open' => (bool) config('sus.open'),
            'study' => ['title' => config('sus.study'), 'researchers' => config('sus.researchers'), 'contact' => config('sus.contact')],
            'answerKey' => (string) Str::uuid(),
            'barangays' => [...Barangay::query()->orderBy('name')->pluck('name')->all(), ...SusResponse::OTHER_BARANGAYS],
            'roles' => SusResponse::ROLES,
            'ageGroups' => SusResponse::AGE_GROUPS,
            'devices' => SusResponse::DEVICES,
            'webUse' => SusResponse::WEB_USE,
            'tasks' => SusResponse::TASKS,
            'statements' => SusResponse::STATEMENTS,
            'statementsCeb' => SusResponse::STATEMENTS_CEB,
            'scale' => array_values(SusResponse::SCALE),
            'scaleCeb' => array_values(SusResponse::SCALE_CEB),
        ]);
    }

    public function store(StoreSusResponseRequest $request): RedirectResponse
    {
        abort_unless((bool) config('sus.open'), 403, 'The questionnaire is closed. Thank you for your interest.');

        // A field people never see: only a script fills it in. It is told all went well.
        if ($request->filled('website')) {
            return redirect()->route('sus.thanks');
        }

        $answers = $request->safe()->except(['answer_key', 'consent']);

        SusResponse::query()->createOrFirst(
            ['answer_key' => $request->validated('answer_key')],
            [...$answers['answers'], ...Arr::except($answers, 'answers'), 'tasks' => array_values(array_unique(Arr::wrap($answers['tasks'])))],
        );

        return redirect()->route('sus.thanks');
    }

    public function thanks(Request $request): Response
    {
        return Inertia::render('sus/thanks', ['open' => (bool) config('sus.open')]);
    }
}
