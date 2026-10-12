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
    $this->household = Household::factory()->create(['barangay_id' => $this->b22->id]);
    $this->own = Resident::factory()->create(['barangay_id' => $this->b22->id, 'household_id' => $this->household->id, 'first_name' => 'Ana', 'sex' => 'female', 'date_of_birth' => now()->subYears(30)->toDateString()]);

    // Barangay 23's people, whom a Barangay 22 health worker must learn nothing about.
    $this->foreignHousehold = Household::factory()->create(['barangay_id' => $this->b23->id]);
    $foreign = fn (array $attributes) => Resident::factory()->create(['barangay_id' => $this->b23->id, 'household_id' => $this->foreignHousehold->id, ...$attributes]);
    $this->foreignMan = $foreign(['first_name' => 'Ramon', 'last_name' => 'Dagatan', 'sex' => 'male', 'date_of_birth' => now()->subYears(20)->toDateString()]);
    $this->foreignKid = $foreign(['first_name' => 'Lito', 'last_name' => 'Dagatan', 'sex' => 'male', 'date_of_birth' => now()->subYears(9)->toDateString(), 'father_resident_id' => $this->foreignMan->id]);

    $this->payload = fn (array $extra = []) => [
        'first_name' => 'Bea', 'last_name' => 'Santos', 'sex' => 'female', 'civil_status' => 'single',
        'date_of_birth' => now()->subYears(25)->toDateString(), ...$extra,
    ];
});

it('says nothing about another barangay\'s resident when one is picked as a family link', function () {
    $response = $this->actingAs($this->bhw)->postJson('/residents', ($this->payload)([
        // A man as mother, someone younger as father and a child as guardian would each draw a revealing message.
        'mother_resident_id' => $this->foreignMan->id,
        'father_resident_id' => $this->foreignMan->id,
        'guardian_resident_id' => $this->foreignKid->id,
        'date_of_birth' => now()->subYears(40)->toDateString(),
    ]));

    $response->assertUnprocessable()->assertJsonValidationErrors(['mother_resident_id', 'father_resident_id', 'guardian_resident_id']);

    foreach (['mother_resident_id', 'father_resident_id', 'guardian_resident_id'] as $field) {
        expect($response->json("errors.{$field}"))->toHaveCount(1);
    }

    $body = $response->getContent();
    foreach (['Choose a', 'older', '18', 'Ramon', 'Lito', 'Dagatan', 'child'] as $revealing) {
        expect($body)->not->toContain($revealing);
    }

    expect(Resident::where('first_name', 'Bea')->exists())->toBeFalse();
});

it('refuses to edit another barangay\'s resident before checking the form', function () {
    // Picking his own son as his mother would name the son if the form were checked first.
    $response = $this->actingAs($this->bhw)->putJson("/residents/{$this->foreignMan->id}", [
        'mother_resident_id' => $this->foreignKid->id,
    ])->assertForbidden();
    expect($response->getContent())->not->toContain('Lito')->not->toContain('errors');

    $this->actingAs($this->bhw)->put("/residents/{$this->foreignMan->id}", ($this->payload)(['first_name' => 'Changed']))
        ->assertForbidden();

    expect($this->foreignMan->fresh()->first_name)->toBe('Ramon');
});

it('keeps a resident out of another barangay\'s household', function () {
    $this->actingAs($this->bhw)->post('/residents', ($this->payload)(['household_id' => $this->foreignHousehold->id]))
        ->assertSessionHasErrors('household_id');
    expect(Resident::where('first_name', 'Bea')->exists())->toBeFalse();

    $this->actingAs($this->bhw)->put("/residents/{$this->own->id}", [
        'first_name' => $this->own->first_name, 'last_name' => $this->own->last_name, 'sex' => $this->own->sex,
        'civil_status' => $this->own->civil_status, 'date_of_birth' => $this->own->date_of_birth->format('Y-m-d'),
        'household_id' => $this->foreignHousehold->id,
    ])->assertSessionHasErrors('household_id');
    expect($this->own->fresh()->household_id)->toBe($this->household->id);

    // Their own barangay's household is still fine.
    $this->actingAs($this->bhw)->post('/residents', ($this->payload)(['household_id' => $this->household->id]))
        ->assertSessionHasNoErrors();
    expect(Resident::where('first_name', 'Bea')->value('household_id'))->toBe($this->household->id);
});

it('never shows or lets lead a resident of another barangay on a household page', function () {
    // An old record from before the check: a Barangay 22 resident pointing at Barangay 23's household.
    $this->own->update(['household_id' => $this->foreignHousehold->id]);
    $foreignStaff = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b23->id]);

    $this->actingAs($foreignStaff)->get("/households/{$this->foreignHousehold->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('households/show')
            ->has('household.residents', 2)
            ->where('household.residents', fn ($residents) => collect($residents)->pluck('id')->doesntContain($this->own->id))
            ->where('eligible_leaders', fn ($leaders) => collect($leaders)->pluck('id')->doesntContain($this->own->id))
            ->where('summary.members', 2));

    $this->actingAs($foreignStaff)->put("/households/{$this->foreignHousehold->id}/leader", ['resident_id' => $this->own->id])
        ->assertSessionHasErrors('resident_id');
    expect($this->foreignHousehold->fresh()->leader_resident_id)->toBeNull()
        ->and(Household::canLead($this->own->fresh(), $this->foreignHousehold))->toBeFalse();
});
