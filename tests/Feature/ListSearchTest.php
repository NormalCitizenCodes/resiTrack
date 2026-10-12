<?php

use App\Models\Barangay;
use App\Models\BarangayZone;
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
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);

    $this->purok = BarangayZone::create(['barangay_id' => $this->b22->id, 'zone_name' => 'Purok Mangga']);
    $this->household = Household::factory()->create(['barangay_id' => $this->b22->id, 'zone_id' => $this->purok->id]);
    $person = fn (array $attributes) => Resident::factory()->create(['barangay_id' => $this->b22->id, 'suffix' => null, 'email' => null, ...$attributes]);

    $this->corbin = $person(['first_name' => 'Corbin', 'middle_name' => 'Jones', 'last_name' => 'Eichmann', 'sex' => 'male', 'date_of_birth' => now()->subYears(34)->toDateString(), 'household_id' => $this->household->id]);
    $this->lia = $person(['first_name' => 'Lia', 'middle_name' => 'Cruz', 'last_name' => 'Eichmann', 'sex' => 'female', 'date_of_birth' => now()->subYears(4)->toDateString(), 'household_id' => $this->household->id]);
    $this->other = $person(['first_name' => 'Corazon', 'middle_name' => 'Diaz', 'last_name' => 'Santos', 'sex' => 'female', 'date_of_birth' => now()->subYears(70)->toDateString()]);
});

function residentNames($test, string $query): array
{
    $names = [];

    $test->actingAs($test->bhw)->get('/residents?'.$query)->assertOk()
        ->assertInertia(function (Assert $page) use (&$names) {
            $names = collect($page->toArray()['props']['residents']['data'])->pluck('first_name')->sort()->values()->all();
        });

    return $names;
}

it('finds a resident by full name in any order, any case, and by middle name', function (string $search) {
    expect(residentNames($this, 'search='.urlencode($search)))->toBe(['Corbin']);
})->with(['Corbin Eichmann', 'eichmann, corbin', 'corb eich', 'Jones', 'CORBIN JONES EICHMANN']);

it('needs every word to match, so a full name does not list the whole family', function () {
    expect(residentNames($this, 'search=Eichmann'))->toBe(['Corbin', 'Lia'])
        ->and(residentNames($this, 'search=Lia+Eichmann'))->toBe(['Lia']);
});

it('filters residents by purok, sex and age group', function () {
    expect(residentNames($this, 'zone_id='.$this->purok->id))->toBe(['Corbin', 'Lia'])
        ->and(residentNames($this, 'sex=female'))->toBe(['Corazon', 'Lia'])
        ->and(residentNames($this, 'age=0_5'))->toBe(['Lia'])
        ->and(residentNames($this, 'age=18_59'))->toBe(['Corbin'])
        ->and(residentNames($this, 'age=60_up'))->toBe(['Corazon'])
        ->and(residentNames($this, 'age=nonsense&sex=nonsense'))->toBe(['Corazon', 'Corbin', 'Lia']);
});

it('says how many of the whole list a filter shows', function () {
    $this->actingAs($this->bhw)->get('/residents?sex=female')->assertInertia(fn (Assert $page) => $page
        ->where('residents.total', 2)
        ->where('overallTotal', 3));
});

it('finds a household by any member\'s first or full name and says who matched', function () {
    $this->actingAs($this->bhw)->get('/households?search=corbin+eichmann')->assertInertia(fn (Assert $page) => $page
        ->has('households.data', 1)
        ->where('households.data.0.id', $this->household->id)
        ->where('households.data.0.matched_members', ['Corbin Jones Eichmann']));

    // The family name already explains a surname search, so nobody is singled out.
    $this->actingAs($this->bhw)->get('/households?search=Eichmann')->assertInertia(fn (Assert $page) => $page
        ->has('households.data', 1)
        ->where('households.data.0.matched_members', []));

    $this->actingAs($this->bhw)->get('/households?search=Santos')->assertInertia(fn (Assert $page) => $page
        ->has('households.data', 0));
});
