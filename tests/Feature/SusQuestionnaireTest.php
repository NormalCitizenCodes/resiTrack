<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\SusResponse;
use App\Models\User;
use App\Services\SusResults;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// The usability questionnaire at /sus and its results.
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $this->scale = fn (int ...$answers) => array_combine(array_keys(SusResponse::STATEMENTS), $answers);
    $this->form = fn (array $more = []) => [...[
        'answer_key' => (string) Str::uuid(), 'consent' => true, 'role' => 'resident', 'barangay' => 'Barangay 22',
        'age_group' => '25_39', 'device' => 'phone', 'web_use' => 'daily', 'tasks' => ['programs', 'my_id'], 'tasks_other' => null,
        'answers' => ($this->scale)(4, 2, 4, 2, 4, 2, 4, 2, 4, 2), 'name' => null, 'email' => null, 'comments' => null, 'website' => '',
    ], ...$more];
    $this->add = fn (string $role, int ...$answers) => SusResponse::create([
        'answer_key' => (string) Str::uuid(), 'role' => $role, 'barangay' => 'Barangay 22', 'age_group' => '25_39', 'device' => 'phone',
        'web_use' => 'daily', 'tasks' => [], ...($this->scale)(...$answers),
    ]);
});

it('opens for anyone without an account, kept out of search engines', function () {
    $this->get('/sus')->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertInertia(fn ($page) => $page->component('sus/form')->where('open', true)->has('statements', 10)->has('scale', 5)->has('tasks.resident')->where('barangays', fn ($list) => $list->contains('Barangay 22')));

    $this->get('/sitemap.xml')->assertDontSee('/sus');
});

it('opens for people whose account is not ready yet', function () {
    $pending = User::factory()->create(['role' => User::ROLE_RESIDENT, 'resident_id' => null, 'registration_id' => 'REG-1', 'email_verified_at' => null]);
    $this->actingAs($pending)->get('/sus')->assertOk();

    $new = User::factory()->create(['role' => User::ROLE_BHW, 'must_change_password' => true]);
    $this->actingAs($new)->get('/sus')->assertOk();
    $this->post('/sus', ($this->form)())->assertRedirect('/sus/thanks');
    $this->get('/sus/thanks')->assertOk();
});

it('saves an answer with its score and nothing about the account', function () {
    $bhw = User::factory()->create(['role' => User::ROLE_BHW]);
    $this->actingAs($bhw)->post('/sus', ($this->form)(['tasks_other' => 'The map', 'name' => 'Ana', 'email' => 'ana@example.com', 'comments' => 'Good']))
        ->assertSessionHasNoErrors()->assertRedirect('/sus/thanks');

    $saved = SusResponse::sole();
    expect($saved->score)->toBe(75.0)
        ->and($saved->only(['role', 'barangay', 'q1', 'q2', 'name', 'comments']))->toBe(['role' => 'resident', 'barangay' => 'Barangay 22', 'q1' => 4, 'q2' => 2, 'name' => 'Ana', 'comments' => 'Good'])
        ->and($saved->taskLabels())->toBe(['Opened My ID (digital ID card with QR code)', 'Viewed or applied to a program', 'Other: The map'])
        ->and(collect(Schema::getColumnListing('sus_responses'))->filter(fn ($column) => str_contains($column, 'user') || str_contains($column, 'ip')))->toBeEmpty()
        ->and(AuditLog::where('table_affected', 'sus_responses')->count())->toBe(0);
});

it('scores the standard way', function (array $answers, float $score) {
    expect(($this->add)('resident', ...$answers)->fresh()->score)->toBe($score);
})->with([
    'best' => [[5, 1, 5, 1, 5, 1, 5, 1, 5, 1], 100.0],
    'worst' => [[1, 5, 1, 5, 1, 5, 1, 5, 1, 5], 0.0],
    'all neutral' => [[3, 3, 3, 3, 3, 3, 3, 3, 3, 3], 50.0],
    'all agree' => [[5, 5, 5, 5, 5, 5, 5, 5, 5, 5], 50.0],
    'one step' => [[4, 3, 3, 3, 3, 3, 3, 3, 3, 3], 52.5],
    'even statement' => [[3, 2, 3, 3, 3, 3, 3, 3, 3, 3], 52.5],
]);

it('works the score out itself, whatever was sent', function () {
    $this->post('/sus', ($this->form)(['score' => 100, 'q1' => 5, 'id' => 99]))->assertSessionHasNoErrors();
    expect(SusResponse::sole()->score)->toBe(75.0)->and(SusResponse::sole()->q1)->toBe(4);
});

it('refuses an incomplete or impossible answer', function (array $change, string $field) {
    $this->post('/sus', ($this->form)($change))->assertSessionHasErrors($field);
    expect(SusResponse::count())->toBe(0);
})->with([
    'no consent' => [['consent' => false], 'consent'],
    'no group' => [['role' => ''], 'role'],
    'made-up group' => [['role' => 'super_admin'], 'role'],
    'group as a list' => [['role' => ['resident']], 'role'],
    'made-up barangay' => [['barangay' => 'Atlantis'], 'barangay'],
    'no age group' => [['age_group' => null], 'age_group'],
    'no device' => [['device' => 'toaster'], 'device'],
    'no habit' => [['web_use' => ''], 'web_use'],
    'task of another group' => [['tasks' => ['reports']], 'tasks.0'],
    'one statement missing' => [['answers' => ['q1' => 1, 'q2' => 1, 'q3' => 1, 'q4' => 1, 'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1, 'q9' => 1]], 'answers.q10'],
    'none answered' => [['answers' => []], 'answers.q1'],
    'answer 0' => [['answers' => ['q1' => 0, 'q2' => 1, 'q3' => 1, 'q4' => 1, 'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1, 'q9' => 1, 'q10' => 1]], 'answers.q1'],
    'answer 6' => [['answers' => ['q1' => 1, 'q2' => 6, 'q3' => 1, 'q4' => 1, 'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1, 'q9' => 1, 'q10' => 1]], 'answers.q2'],
    'half an answer' => [['answers' => ['q1' => 2.5, 'q2' => 1, 'q3' => 1, 'q4' => 1, 'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1, 'q9' => 1, 'q10' => 1]], 'answers.q1'],
    'extra statement' => [['answers' => ['q1' => 1, 'q2' => 1, 'q3' => 1, 'q4' => 1, 'q5' => 1, 'q6' => 1, 'q7' => 1, 'q8' => 1, 'q9' => 1, 'q10' => 1, 'score' => 100]], 'answers'],
    'bad email' => [['email' => 'ana@'], 'email'],
    'long comment' => [['comments' => str_repeat('a', 2001)], 'comments'],
    'no key' => [['answer_key' => 'x'], 'answer_key'],
]);

it('counts a double tap once, and the next person on the same device separately', function () {
    $form = ($this->form)();
    $this->post('/sus', $form)->assertRedirect('/sus/thanks');
    $this->post('/sus', $form)->assertRedirect('/sus/thanks');
    expect(SusResponse::count())->toBe(1);

    $this->post('/sus', ($this->form)())->assertRedirect('/sus/thanks');
    expect(SusResponse::count())->toBe(2);

    $key = null;
    $this->get('/sus')->assertInertia(function ($page) use (&$key) {
        $key = $page->toArray()['props']['answerKey'];
    });
    $this->get('/sus')->assertInertia(fn ($page) => $page->where('answerKey', fn ($next) => $next !== $key && Str::isUuid($next)));
});

it('ignores a script that fills the hidden field, and limits a flood', function () {
    $this->post('/sus', ($this->form)(['website' => 'https://spam.example']))->assertRedirect('/sus/thanks');
    expect(SusResponse::count())->toBe(0);

    foreach (range(1, 40) as $i) {
        $last = $this->from('/sus')->post('/sus', ($this->form)());
    }

    $last->assertRedirect('/sus')->assertSessionHasErrors('limit');
    expect(SusResponse::count())->toBe(29);
});

it('leaves room for a hall of people on one connection', function () {
    foreach (range(1, 5) as $minute) {
        foreach (range(1, 25) as $i) {
            $this->post('/sus', ($this->form)())->assertRedirect('/sus/thanks');
        }
        $this->travel(61)->seconds();
    }

    expect(SusResponse::count())->toBe(125);
});

it('takes no answers once it is closed', function () {
    config(['sus.open' => false]);

    $this->get('/sus')->assertOk()->assertInertia(fn ($page) => $page->where('open', false));
    $this->post('/sus', ($this->form)())->assertForbidden();
    expect(SusResponse::count())->toBe(0);
});

it('shows the results to the super admin only', function () {
    $response = ($this->add)('resident', 3, 3, 3, 3, 3, 3, 3, 3, 3, 3);
    $calls = [fn () => $this->get('/sus-results'), fn () => $this->get('/sus-results/export'), fn () => $this->delete("/sus-results/{$response->id}")];

    foreach ($calls as $call) {
        $call()->assertRedirect('/login');
    }

    foreach ([User::ROLE_BARANGAY_ADMIN, User::ROLE_BHW, User::ROLE_PARTNER_AGENCY, User::ROLE_RESIDENT] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role, 'barangay_id' => Barangay::value('id')]));
        foreach ($calls as $call) {
            $call()->assertForbidden();
        }
    }

    expect(SusResponse::count())->toBe(1);
    $this->actingAs($this->super)->get('/sus-results')->assertOk()->assertInertia(fn ($page) => $page->component('sus/results')->has('responses.data', 1)->where('link', url('/sus'))->where('qr_svg', fn ($svg) => str_starts_with($svg, '<svg')));
});

it('reports the figures a study needs, for everyone and for each group', function () {
    ($this->add)('resident', 5, 1, 5, 1, 5, 1, 5, 1, 5, 1); // 100
    ($this->add)('resident', 3, 3, 3, 3, 3, 3, 3, 3, 3, 3); // 50
    ($this->add)('staff', 4, 2, 4, 2, 4, 2, 4, 2, 4, 2);    // 75

    $summary = app(SusResults::class)->summary();

    expect($summary['groups'][0])->toBe(['label' => 'Everyone who tried resiTrack', 'count' => 3, 'mean' => 75.0, 'deviation' => 25.0, 'lowest' => 50.0, 'highest' => 100.0, 'grade' => 'B', 'adjective' => 'Good', 'acceptability' => 'Acceptable'])
        ->and(array_slice($summary['groups'][1], 1, 5))->toBe(['count' => 2, 'mean' => 75.0, 'deviation' => 35.36, 'lowest' => 50.0, 'highest' => 100.0])
        ->and(array_slice($summary['groups'][2], 1, 3))->toBe(['count' => 1, 'mean' => 75.0, 'deviation' => null])
        ->and($summary['groups'][3])->toBe(['label' => 'Partner agency officer', 'count' => 0, 'mean' => null, 'deviation' => null, 'lowest' => null, 'highest' => null, 'grade' => null, 'adjective' => null, 'acceptability' => null])
        ->and($summary['statements'][0])->toBe(['text' => SusResponse::STATEMENTS['q1'], 'mean' => 4.0, 'positive' => true])
        ->and($summary['statements'][1])->toBe(['text' => SusResponse::STATEMENTS['q2'], 'mean' => 2.0, 'positive' => false]);
});

// The scale is for people who used the system. Someone who only watched is kept, but apart.
it('keeps people who only watched the demo out of every score', function () {
    ($this->add)('resident', 4, 2, 4, 2, 4, 2, 4, 2, 4, 2); // 75
    $watcher = ($this->add)('resident', 5, 1, 5, 1, 5, 1, 5, 1, 5, 1); // 100
    $watcher->update(['device' => SusResponse::WATCHED]);

    $summary = app(SusResults::class)->summary();

    expect(array_slice($summary['groups'][0], 1, 2))->toBe(['count' => 1, 'mean' => 75.0])
        ->and(array_slice($summary['groups'][1], 1, 2))->toBe(['count' => 1, 'mean' => 75.0])
        ->and(array_slice($summary['groups'][4], 0, 3))->toBe(['label' => SusResults::WATCHED_LABEL, 'count' => 1, 'mean' => 100.0])
        ->and($summary['statements'][0]['mean'])->toBe(4.0)
        ->and($summary['watched'])->toBe(1)
        ->and($watcher->fresh()->score)->toBe(100.0);

    $this->actingAs($this->super)->get('/sus-results')->assertInertia(fn ($page) => $page
        ->where('watched', 1)
        ->where('responses.data.0.counted', false)
        ->where('responses.data.1.counted', true));

    expect($this->get('/sus-results/export')->streamedContent())->toContain('Counted in the scores')->toContain('No, only watched the demo');
});

it('reads a score the way MeasuringU prints it', function (float $mean, string $grade, string $adjective, string $acceptability) {
    expect(SusResults::interpret($mean))->toBe(['grade' => $grade, 'adjective' => $adjective, 'acceptability' => $acceptability]);
})->with([
    [100.0, 'A+', 'Best Imaginable', 'Acceptable'], [84.1, 'A+', 'Best Imaginable', 'Acceptable'], [84.0, 'A', 'Excellent', 'Acceptable'], [80.8, 'A', 'Excellent', 'Acceptable'],
    [80.7, 'A-', 'Good', 'Acceptable'], [78.8, 'B+', 'Good', 'Acceptable'], [77.1, 'B', 'Good', 'Acceptable'], [74.0, 'B-', 'Good', 'Acceptable'], [71.1, 'C+', 'Good', 'Acceptable'],
    [71.0, 'C', 'OK', 'Marginal'], [68.0, 'C', 'OK', 'Marginal'], [64.9, 'C-', 'OK', 'Marginal'], [51.7, 'D', 'OK', 'Marginal'], [51.6, 'F', 'Poor', 'Not Acceptable'],
    [25.1, 'F', 'Poor', 'Not Acceptable'], [25.0, 'F', 'Worst Imaginable', 'Not Acceptable'], [0.0, 'F', 'Worst Imaginable', 'Not Acceptable'], [84.06, 'A+', 'Best Imaginable', 'Acceptable'],
]);

// Read the same way to everyone, so a researcher's own translation does not change the question.
it('shows a Bisaya reading under every statement and scale point, with the English kept official', function () {
    expect(array_keys(SusResponse::STATEMENTS_CEB))->toBe(array_keys(SusResponse::STATEMENTS))
        ->and(array_keys(SusResponse::SCALE_CEB))->toBe(array_keys(SusResponse::SCALE))
        ->and(collect(SusResponse::STATEMENTS_CEB)->every(fn (string $line) => str_contains($line, 'resiTrack')))->toBeTrue();

    $this->get('/sus')->assertInertia(fn ($page) => $page
        ->where('statements.q8', SusResponse::STATEMENTS['q8'])
        ->where('statementsCeb.q8', SusResponse::STATEMENTS_CEB['q8'])
        ->has('statementsCeb', 10)
        ->where('scaleCeb', array_values(SusResponse::SCALE_CEB)));

    // The answer is still the number, whichever language was read.
    $this->post('/sus', ($this->form)())->assertSessionHasNoErrors();
    expect(SusResponse::sole()->score)->toBe(75.0);
});

it('keeps the ten standard statements in their order', function () {
    expect(array_map(fn (string $s) => str_replace('resiTrack', 'this system', $s), array_values(SusResponse::STATEMENTS)))->toBe([
        'I think that I would like to use this system frequently.',
        'I found this system unnecessarily complex.',
        'I thought this system was easy to use.',
        'I think that I would need the support of a technical person to be able to use this system.',
        'I found the various functions in this system were well integrated.',
        'I thought there was too much inconsistency in this system.',
        'I would imagine that most people would learn to use this system very quickly.',
        // "Awkward" for "cumbersome": the published wording for people who are not native English speakers.
        'I found this system very awkward to use.',
        'I felt very confident using this system.',
        'I needed to learn a lot of things before I could get going with this system.',
    ]);
});

it('exports answers a spreadsheet can only read as text, and logs it', function () {
    $this->post('/sus', ($this->form)(['name' => '=HYPERLINK("x")', 'comments' => '@SUM(1)', 'tasks_other' => 'Mga serbisyo, ñ']));

    $csv = $this->actingAs($this->super)->get('/sus-results/export')->assertOk()->streamedContent();
    $rows = array_map(fn (string $line) => str_getcsv($line, escape: ''), array_filter(explode("\n", $csv)));

    expect($csv)->toStartWith("\u{FEFF}")->and($rows)->toHaveCount(2)->and($rows[0])->toHaveCount(23)
        ->and(array_slice($rows[1], 2, 3))->toBe(['Resident', 'Barangay 22', '25 to 39'])
        ->and(array_slice($rows[1], 8, 11))->toBe(['4', '2', '4', '2', '4', '2', '4', '2', '4', '2', '75'])
        ->and($rows[1][19])->toBe('\'=HYPERLINK("x")')->and($rows[1][21])->toBe("'@SUM(1)")
        ->and($rows[1][7])->toContain('Other: Mga serbisyo, ñ');

    $this->get('/activity-log')->assertSee('Exported the SUS answers');
});

it('deletes one answer, out of the scores, and logs which', function () {
    $test = ($this->add)('resident', 1, 5, 1, 5, 1, 5, 1, 5, 1, 5);
    ($this->add)('resident', 5, 1, 5, 1, 5, 1, 5, 1, 5, 1);

    $this->actingAs($this->super)->from('/sus-results')->delete("/sus-results/{$test->id}")->assertRedirect('/sus-results');
    expect(SusResponse::count())->toBe(1)->and(app(SusResults::class)->summary()['groups'][0]['mean'])->toBe(100.0);
    $this->get('/activity-log')->assertSee('Deleted SUS answer');
});

it('names who runs the study and whom to ask, and can do without', function () {
    $this->get('/sus')->assertInertia(fn ($page) => $page->where('study.researchers', fn ($who) => str_contains($who, 'USTP'))->where('study.contact', fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false));

    config(['sus.researchers' => null, 'sus.contact' => null]);
    $this->get('/sus')->assertOk()->assertInertia(fn ($page) => $page->where('study.researchers', null)->where('study.contact', null));

    config(['sus.researchers' => 'BSIT students of a school', 'sus.contact' => 'team@example.com']);
    $this->get('/sus')->assertInertia(fn ($page) => $page->where('study.researchers', 'BSIT students of a school')->where('study.contact', 'team@example.com'));
});

it('stays open on a shared device after the session has ended', function () {
    // The test client skips the form-token check, so the list itself is what is checked.
    expect(app(PreventRequestForgery::class)->getExcludedPaths())->toContain('sus')->not->toContain('*');
});

it('hides its table from Supabase\'s own API', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL only.');
    }

    expect(DB::selectOne("select relrowsecurity from pg_class where relname = 'sus_responses'")->relrowsecurity)->toBeTrue();
});
