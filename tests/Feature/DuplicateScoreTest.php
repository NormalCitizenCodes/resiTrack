<?php

use App\Models\Barangay;
use App\Models\DuplicateAlert;
use App\Models\Resident;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use App\Services\DuplicateScore;
use App\Support\JaroWinkler;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The duplicate percentage is worked out field by field (record linkage), not picked by hand.
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);

    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);

    $this->person = fn (array $more = []) => Resident::factory()->create([
        'barangay_id' => $this->b22->id, 'first_name' => 'Juan', 'last_name' => 'Cruz', 'middle_name' => null,
        'date_of_birth' => '1990-05-10', 'sex' => 'male', 'address' => null, 'philsys_card_no' => null, ...$more,
    ]);
    $this->state = fn (array $match, string $field): string => collect($match['fields'])->firstWhere('field', $field)['state'];
});

it('scores names the way the published Jaro-Winkler examples do', function (string $a, string $b, float $expected) {
    expect(round(JaroWinkler::similarity($a, $b), 3))->toBe($expected);
})->with([
    ['martha', 'marhta', 0.961],
    ['dwayne', 'duane', 0.840],
    ['dixon', 'dicksonx', 0.813],
    ['jon', 'john', 0.933],
    ['juan', 'juan', 1.0],
    ['reyes', 'ramos', 0.6],
]);

// The live site answers several requests at once, so a second save of the same pair can arrive
// after the first one made its alert. It must carry on quietly, not fail on the unique pair.
it('records one alert per pair, however many saves reach it', function () {
    $first = ($this->person)();
    $second = ($this->person)();
    $scanner = app(DuplicateDetectionService::class);

    expect($scanner->scan($second))->toBe(1)
        ->and($scanner->scan($second))->toBe(0)
        ->and($scanner->scan($first))->toBe(0)
        ->and(DuplicateAlert::count())->toBe(1);

    $alert = DuplicateAlert::sole();
    expect($alert->status)->toBe('pending')
        ->and([$alert->resident_id_1, $alert->resident_id_2])->toBe([min($first->id, $second->id), max($first->id, $second->id)])
        ->and($alert->created_at)->not->toBeNull()
        ->and($alert->detected_at)->not->toBeNull();
});

it('gives full marks when every compared field agrees and leaves blank fields out', function () {
    $match = DuplicateScore::compare(($this->person)(), ($this->person)());

    // First name 20, last name 20, birth date 30 and sex 5: 75 of 75. Nothing else is filled in.
    expect($match['score'])->toBe(1.0)
        ->and($match['points'])->toBe(75.0)
        ->and($match['possible'])->toBe(75)
        ->and($match['level'])->toBe('likely')
        ->and($match['basis'])->toBe('name_dob')
        ->and(($this->state)($match, 'middle_name'))->toBe('blank')
        ->and(($this->state)($match, 'address'))->toBe('blank');
});

it('counts a name typed a little differently as close, for half the points', function (array $one, array $two) {
    $match = DuplicateScore::compare(($this->person)($one), ($this->person)($two));
    $field = array_key_first($one);

    // The close name gives 10 of 20, the rest agree: 65 of 75.
    expect(($this->state)($match, $field))->toBe('close')
        ->and($match['score'])->toBe(0.87)
        ->and($match['alert'])->toBeTrue();
})->with([
    'a missing letter' => [['first_name' => 'Jon'], ['first_name' => 'John']],
    'swapped letters' => [['first_name' => 'Jhon'], ['first_name' => 'John']],
    'one letter in a short surname' => [['last_name' => 'Cruz'], ['last_name' => 'Crus']],
    'a different ending' => [['last_name' => 'Gonzales'], ['last_name' => 'Gonzalez']],
    'a second given name left out' => [['first_name' => 'Maria', 'sex' => 'female'], ['first_name' => 'Maria Luisa', 'sex' => 'female']],
]);

it('does not flag two people who only look alike on paper', function (array $one, array $two) {
    $first = ($this->person)(['address' => 'Purok 3, Zone 1', 'middle_name' => 'Santos', ...$one]);
    $second = ($this->person)(['address' => 'Purok 3, Zone 1', 'middle_name' => 'Santos', ...$two]);

    expect(DuplicateScore::compare($first, $second)['alert'])->toBeFalse()
        ->and(app(DuplicateDetectionService::class)->scan($second))->toBe(0);
})->with([
    'a brother and sister one letter apart' => [['first_name' => 'Mario'], ['first_name' => 'Maria', 'sex' => 'female']],
    'twins with their own names' => [['first_name' => 'John Paul'], ['first_name' => 'John Peter']],
    'a father and the son named after him' => [['date_of_birth' => '1960-02-03', 'middle_name' => 'Reyes'], ['date_of_birth' => '1988-11-20']],
    'a surname that only starts the same' => [['last_name' => 'Peña'], ['last_name' => 'Penafiel']],
]);

it('still flags the same person when the birth date was mistyped in the same home', function () {
    $first = ($this->person)(['address' => 'Purok 3, Zone 1']);
    $second = ($this->person)(['address' => 'Purok 3, Zone 1', 'date_of_birth' => '1990-05-11']);
    $match = DuplicateScore::compare($first, $second);

    // Names 40, sex 5, address 15, and half of the 30 for a birth date one part off: 75 of 90.
    expect(($this->state)($match, 'date_of_birth'))->toBe('close')
        ->and($match['score'])->toBe(0.83)
        ->and($match['basis'])->toBe('name_address')
        ->and(app(DuplicateDetectionService::class)->scan($second))->toBe(1);
});

it('counts two different PhilSys numbers against a match, and one shared number as certain', function () {
    $first = ($this->person)(['philsys_card_no' => '1111-2222-3333']);
    $other = ($this->person)(['philsys_card_no' => '9999-8888-7777']);
    $same = ($this->person)(['first_name' => 'Pedro', 'last_name' => 'Ramos', 'philsys_card_no' => '1111 2222 3333']);

    // 75 of 115 once the 40 points for the PhilSys number are lost.
    expect(DuplicateScore::compare($first, $other)['score'])->toBe(0.65)
        ->and(DuplicateScore::compare($first, $other)['alert'])->toBeFalse()
        ->and(DuplicateScore::compare($first, $same)['score'])->toBe(1.0)
        ->and(DuplicateScore::compare($first, $same)['level'])->toBe('same_id')
        ->and(DuplicateScore::compare($first, $same)['alert'])->toBeTrue();
});

it('does not hold a new address against someone who moved to another barangay', function () {
    $origin = ($this->person)(['barangay_id' => $this->b23->id, 'address' => 'Zone 5, Barangay 23']);
    $moved = ($this->person)(['address' => 'Purok 3, Zone 1']);
    $match = DuplicateScore::compare($origin, $moved);

    expect(($this->state)($match, 'address'))->toBe('not_compared')
        ->and($match['score'])->toBe(1.0);

    app(DuplicateDetectionService::class)->scan($moved);

    expect(DuplicateAlert::sole()->match_basis)->toBe('cross_barangay_transfer');
});

it('saves the worked-out score on the alert and explains it on the alerts page', function () {
    ($this->person)(['first_name' => 'Jon', 'address' => 'Purok 3, Zone 1']);
    $second = ($this->person)(['first_name' => 'John', 'address' => 'Purok 9, Zone 4']);

    app(DuplicateDetectionService::class)->scan($second);

    // Close first name 10, last name 20, birth date 30, sex 5, different address 0: 65 of 90.
    expect(DuplicateAlert::sole()->similarity_score)->toBe(0.72);

    $this->actingAs($this->bhw)->get('/duplicate-alerts')->assertOk()->assertInertia(fn ($page) => $page
        ->where('alerts.data.0.match.score', 0.72)
        ->where('alerts.data.0.match.level', 'possible')
        ->where('alerts.data.0.match.points', 65)
        ->where('alerts.data.0.match.possible', 90)
        ->has('alerts.data.0.match.fields', 7)
        // Loaded to compare, never sent to the page.
        ->missing('alerts.data.0.resident_one.address')
        ->missing('alerts.data.0.resident_two.address'));
});
