<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\PsgcLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // A small slice of the real PSGC tree: the city, two barangays under it, one
    // already onboarded as a resiTrack barangay, one not.
    PsgcLocation::create(['code' => '100000000', 'name' => 'Northern Mindanao (Region X)', 'level' => PsgcLocation::REGION, 'parent_code' => null]);
    PsgcLocation::create(['code' => '104300000', 'name' => 'Misamis Oriental', 'level' => PsgcLocation::PROVINCE, 'parent_code' => '100000000']);
    PsgcLocation::create(['code' => '104305000', 'name' => 'City of Cagayan De Oro', 'level' => PsgcLocation::CITY, 'parent_code' => '104300000']);
    PsgcLocation::create(['code' => '104305018', 'name' => 'Barangay 22 (Pob.)', 'level' => PsgcLocation::BARANGAY, 'parent_code' => '104305000']);
    PsgcLocation::create(['code' => '104305099', 'name' => 'Lumbia', 'level' => PsgcLocation::BARANGAY, 'parent_code' => '104305000']);
    // A barangay outside Cagayan de Oro entirely, which must never show up as "available".
    PsgcLocation::create(['code' => '999990001', 'name' => 'Somewhere Else', 'level' => PsgcLocation::BARANGAY, 'parent_code' => '999990000']);

    Barangay::factory()->create(['name' => 'Barangay 22', 'psgc_code' => '104305018']);

    $this->superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
});

it('lists onboarded barangays and the real ones still available, excluding places outside Cagayan de Oro', function () {
    $this->actingAs($this->superAdmin)->get('/barangays')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('barangays.0.name', 'Barangay 22')
            ->where('barangays.0.psgc_code', '104305018')
            ->has('available', 1)
            ->where('available.0.code', '104305099')
            ->where('available.0.name', 'Lumbia'));
});

it('onboards a real barangay by its PSGC code, filling in the name and city itself', function () {
    $this->actingAs($this->superAdmin)->post('/barangays', ['psgc_code' => '104305099'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $barangay = Barangay::where('psgc_code', '104305099')->firstOrFail();
    expect($barangay->name)->toBe('Lumbia')
        ->and($barangay->city_municipality)->toBe('Cagayan de Oro City')
        ->and($barangay->province)->toBe('Misamis Oriental');

    expect(AuditLog::where('action', 'create')->where('table_affected', 'barangays')->where('record_id', $barangay->id)->exists())->toBeTrue();
});

it('refuses a barangay already onboarded, or one outside Cagayan de Oro, or a made-up code', function () {
    $this->actingAs($this->superAdmin);

    $this->post('/barangays', ['psgc_code' => '104305018'])->assertSessionHasErrors('psgc_code');
    $this->post('/barangays', ['psgc_code' => '999990001'])->assertSessionHasErrors('psgc_code');
    $this->post('/barangays', ['psgc_code' => 'not-a-real-code'])->assertSessionHasErrors('psgc_code');

    expect(Barangay::count())->toBe(1);
});

it('keeps every other role out', function () {
    $this->getJson('/barangays')->assertUnauthorized();

    foreach ([User::ROLE_BARANGAY_ADMIN, User::ROLE_BHW, User::ROLE_PARTNER_AGENCY, User::ROLE_RESIDENT] as $role) {
        $user = User::factory()->create(['role' => $role, 'barangay_id' => Barangay::first()->id]);
        $this->actingAs($user)->get('/barangays')->assertForbidden();
        $this->actingAs($user)->post('/barangays', ['psgc_code' => '104305099'])->assertForbidden();
    }

    expect(Barangay::count())->toBe(1);
});
