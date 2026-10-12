<?php

use App\Models\Barangay;
use App\Models\Household;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->first();
    $this->b23 = Barangay::where('name', 'Barangay 23')->first();

    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);

    // Lola Nena leads the household; Ana is her daughter; Mika is Ana's daughter, raised by Lola.
    $this->household = Household::factory()->create(['barangay_id' => $this->b22->id]);
    $person = fn (array $attributes) => Resident::factory()->create(['barangay_id' => $this->b22->id, 'household_id' => $this->household->id, ...$attributes]);
    $this->nena = $person(['first_name' => 'Nena', 'sex' => 'female', 'date_of_birth' => now()->subYears(68)->toDateString()]);
    $this->ana = $person(['first_name' => 'Ana', 'sex' => 'female', 'date_of_birth' => now()->subYears(40)->toDateString()]);
    $this->mika = $person(['first_name' => 'Mika', 'sex' => 'female', 'date_of_birth' => now()->subYears(8)->toDateString()]);
    $this->boarder = $person(['first_name' => 'Rey', 'sex' => 'male', 'date_of_birth' => now()->subYears(30)->toDateString()]);
});

function saveResident($test, Resident $resident, array $links)
{
    return $test->actingAs($test->bhw)->put("/residents/{$resident->id}", [
        'last_name' => $resident->last_name,
        'first_name' => $resident->first_name,
        'date_of_birth' => $resident->date_of_birth->format('Y-m-d'),
        'sex' => $resident->sex,
        'civil_status' => $resident->civil_status,
        'household_id' => $resident->household_id,
        ...$links,
    ]);
}

it('saves a mother, father and guardian from the profiling form', function () {
    $father = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(42)->toDateString()]);

    saveResident($this, $this->mika, [
        'mother_resident_id' => $this->ana->id,
        'father_resident_id' => $father->id,
        'guardian_resident_id' => $this->nena->id,
    ])->assertRedirect("/residents/{$this->mika->id}")->assertSessionHasNoErrors();

    $mika = $this->mika->fresh();
    expect($mika->mother_resident_id)->toBe($this->ana->id)
        ->and($mika->father_resident_id)->toBe($father->id)
        ->and($mika->guardian_resident_id)->toBe($this->nena->id);
});

it('works out each member\'s relationship to the household head', function () {
    $this->ana->update(['mother_resident_id' => $this->nena->id]);
    $this->mika->update(['mother_resident_id' => $this->ana->id, 'guardian_resident_id' => $this->nena->id]);
    $this->household->update(['leader_resident_id' => $this->nena->id]);

    $this->actingAs($this->bhw)->get("/households/{$this->household->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('households/show')
            ->where("relationships.{$this->nena->id}", 'Household head')
            ->where("relationships.{$this->ana->id}", 'Daughter')
            ->where("relationships.{$this->mika->id}", 'Granddaughter')
            ->where("relationships.{$this->boarder->id}", null));

    // The labels follow the leader: with Ana leading, Lola is her mother and Mika her daughter.
    $this->household->update(['leader_resident_id' => $this->ana->id]);

    $this->actingAs($this->bhw)->get("/households/{$this->household->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where("relationships.{$this->nena->id}", 'Mother')
            ->where("relationships.{$this->mika->id}", 'Daughter'));
});

it('describes members by their own links when the household has no leader', function () {
    $this->mika->update(['guardian_resident_id' => $this->nena->id]);

    $this->actingAs($this->bhw)->get("/households/{$this->household->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where("relationships.{$this->mika->id}", "In Nena's care")
            ->where("relationships.{$this->nena->id}", 'Guardian of Mika'));

    $jun = Resident::factory()->create(['barangay_id' => $this->b22->id, 'household_id' => $this->household->id, 'first_name' => 'Jun', 'sex' => 'male', 'mother_resident_id' => $this->ana->id, 'date_of_birth' => now()->subYears(12)->toDateString()]);
    $this->mika->update(['mother_resident_id' => $this->ana->id]);

    $this->actingAs($this->bhw)->get("/households/{$this->household->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where("relationships.{$this->mika->id}", 'Daughter of Ana')
            ->where("relationships.{$jun->id}", 'Son of Ana')
            // the household page lists members oldest first, and so does the label
            ->where("relationships.{$this->ana->id}", 'Mother of Jun and Mika'));
});

it('shows parents, children, siblings and people in their care on the profile', function () {
    $brother = Resident::factory()->create(['barangay_id' => $this->b22->id, 'first_name' => 'Jun', 'mother_resident_id' => $this->ana->id, 'date_of_birth' => now()->subYears(12)->toDateString()]);
    $this->ana->update(['mother_resident_id' => $this->nena->id]);
    $this->mika->update(['mother_resident_id' => $this->ana->id, 'guardian_resident_id' => $this->nena->id]);

    $this->actingAs($this->bhw)->get("/residents/{$this->mika->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('family.mother.id', $this->ana->id)
            ->where('family.guardian.id', $this->nena->id)
            ->where('family.father', null)
            ->has('family.siblings', 1)
            ->where('family.siblings.0.id', $brother->id)
            ->has('family.grandparents', 1)
            ->where('family.grandparents.0.id', $this->nena->id));

    $this->actingAs($this->bhw)->get("/residents/{$this->ana->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('family.mother.id', $this->nena->id)
            ->has('family.children', 2));

    $this->actingAs($this->bhw)->get("/residents/{$this->nena->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('family.wards', 1)
            ->where('family.wards.0.id', $this->mika->id)
            ->has('family.children', 1)
            ->has('family.grandchildren', 2));
});

it('refuses links that cannot be right', function () {
    $man = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(50)->toDateString()]);
    $teen = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(15)->toDateString()]);

    saveResident($this, $this->mika, ['mother_resident_id' => $man->id])->assertSessionHasErrors('mother_resident_id');
    saveResident($this, $this->mika, ['father_resident_id' => $this->ana->id])->assertSessionHasErrors('father_resident_id');
    saveResident($this, $this->ana, ['mother_resident_id' => $this->mika->id])->assertSessionHasErrors('mother_resident_id');
    saveResident($this, $this->mika, ['mother_resident_id' => $this->mika->id])->assertSessionHasErrors('mother_resident_id');
    saveResident($this, $this->mika, ['guardian_resident_id' => $teen->id])->assertSessionHasErrors('guardian_resident_id');
    saveResident($this, $this->mika, ['mother_resident_id' => $this->ana->id, 'guardian_resident_id' => $this->ana->id])->assertSessionHasErrors('guardian_resident_id');

    expect($this->mika->fresh()->mother_resident_id)->toBeNull();
});

it('only links residents of the staff member\'s own barangay', function () {
    $elsewhere = Resident::factory()->create(['barangay_id' => $this->b23->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(45)->toDateString()]);

    saveResident($this, $this->mika, ['mother_resident_id' => $elsewhere->id])->assertSessionHasErrors('mother_resident_id');

    expect($this->mika->fresh()->mother_resident_id)->toBeNull();
});

it('searches only the staff member\'s own barangay, and only for staff', function () {
    Resident::factory()->create(['barangay_id' => $this->b23->id, 'first_name' => 'Nena', 'last_name' => 'Elsewhere']);
    $foreign = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b23->id]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id]);

    $found = $this->actingAs($this->bhw)->getJson('/residents/search?q=Nena')->assertOk()->json();
    expect(collect($found)->pluck('id')->all())->toBe([$this->nena->id]);

    // Mothers are women: a filter by sex, and never the person being edited.
    $women = $this->actingAs($this->bhw)->getJson("/residents/search?sex=female&except={$this->ana->id}&household_id={$this->household->id}")->json();
    expect(collect($women)->pluck('id'))->toContain($this->nena->id)->not->toContain($this->ana->id)->not->toContain($this->boarder->id);

    $other = $this->actingAs($foreign)->getJson('/residents/search?q=Nena')->json();
    expect(collect($other)->pluck('id'))->not->toContain($this->nena->id);

    $this->actingAs($superAdmin)->getJson('/residents/search?q=Nena')->assertForbidden();
    $this->actingAs($resident)->getJson('/residents/search?q=Nena')->assertForbidden();
});

it('clears a link when the linked person is deleted for good', function () {
    $this->mika->update(['mother_resident_id' => $this->ana->id]);

    $this->ana->delete();

    expect($this->mika->fresh()->mother_resident_id)->toBeNull();
});

it('filters residents by their family links', function () {
    // Ana (40) is mother of Mika (8) and of a toddler; Rey (30) is father of a 12-year-old in Nena's care.
    $toddler = Resident::factory()->create(['barangay_id' => $this->b22->id, 'first_name' => 'Toddler', 'mother_resident_id' => $this->ana->id, 'date_of_birth' => now()->subYears(3)->toDateString()]);
    $this->mika->update(['mother_resident_id' => $this->ana->id]);
    $student = Resident::factory()->create(['barangay_id' => $this->b22->id, 'first_name' => 'Student', 'father_resident_id' => $this->boarder->id, 'guardian_resident_id' => $this->nena->id, 'date_of_birth' => now()->subYears(12)->toDateString()]);
    $loose = Resident::factory()->create(['barangay_id' => $this->b22->id, 'first_name' => 'Loose', 'date_of_birth' => now()->subYears(10)->toDateString()]);
    // A child of another barangay with no links must never show up.
    Resident::factory()->create(['barangay_id' => $this->b23->id, 'date_of_birth' => now()->subYears(10)->toDateString()]);

    $ids = fn (string $family) => collect($this->actingAs($this->bhw)->get("/residents?family={$family}")
        ->viewData('page')['props']['residents']['data'])->pluck('id')->sort()->values()->all();

    expect($ids('unlinked'))->toBe([$loose->id])
        ->and($ids('young_children'))->toBe([$this->ana->id])
        ->and($ids('school_children'))->toBe(collect([$this->ana->id, $this->boarder->id])->sort()->values()->all())
        ->and($ids('guardian_care'))->toBe([$student->id])
        ->and($ids('guardians'))->toBe([$this->nena->id]);

    // An unknown choice is ignored rather than an error.
    $this->actingAs($this->bhw)->get('/residents?family=nonsense')->assertOk();
    expect($toddler->exists)->toBeTrue();
});

it('finds households whose children are not linked yet', function () {
    $linked = Household::factory()->create(['barangay_id' => $this->b22->id]);
    Resident::factory()->create(['barangay_id' => $this->b22->id, 'household_id' => $linked->id, 'mother_resident_id' => $this->ana->id, 'date_of_birth' => now()->subYears(5)->toDateString()]);

    // Mika (8, no links) lives in the first household.
    $found = collect($this->actingAs($this->bhw)->get('/households?members=unlinked')
        ->viewData('page')['props']['households']['data'])->pluck('id')->all();

    expect($found)->toContain($this->household->id)->not->toContain($linked->id);
});
