<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\PsgcLocation;
use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmission;
use App\Models\Resident;
use App\Models\User;
use App\Services\ActivityLogPresenter;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    Storage::fake('documents');

    PsgcLocation::create(['code' => '100000000', 'name' => 'Northern Mindanao (Region X)', 'level' => PsgcLocation::REGION, 'parent_code' => null]);
    PsgcLocation::create(['code' => '104300000', 'name' => 'Misamis Oriental', 'level' => PsgcLocation::PROVINCE, 'parent_code' => '100000000']);
    PsgcLocation::create(['code' => '104305000', 'name' => 'City of Cagayan De Oro', 'level' => PsgcLocation::CITY, 'parent_code' => '104300000']);
    PsgcLocation::create(['code' => '104305018', 'name' => 'Barangay 22 (Pob.)', 'level' => PsgcLocation::BARANGAY, 'parent_code' => '104305000']);

    $this->b22 = Barangay::where('name', 'Barangay 22')->first();
    $this->b23 = Barangay::where('name', 'Barangay 23')->first();
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->secretary = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);

    // Signed up online: no resident record yet, email not verified.
    $this->account = User::factory()->create([
        'name' => 'Maria Santos',
        'email' => 'maria@example.com',
        'role' => User::ROLE_RESIDENT,
        'barangay_id' => $this->b22->id,
        'resident_id' => null,
        'registration_id' => 'REG-000123',
        'email_verified_at' => null,
    ]);
});

/** A complete, valid RBI form as the resident sends it. Files are faked by type, so no GD is needed. */
function rbiForm(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'date_of_birth' => now()->subYears(66)->toDateString(),
        'sex' => 'female',
        'civil_status' => 'widowed',
        'citizenship' => 'Filipino',
        'contact_number' => '09171234567',
        'address_region_code' => '100000000',
        'address_province_code' => '104300000',
        'address_city_code' => '104305000',
        'address_barangay_code' => '104305018',
        'address_street' => 'Purok 3',
        'residency_start_date' => now()->subYears(20)->toDateString(),
        'documents' => ['valid_id' => [UploadedFile::fake()->create('senior-id.jpg', 200, 'image/jpeg')]],
    ], $overrides);
}

it('sends a pending resident straight to the registration form, from any page', function () {
    $this->actingAs($this->account)->get('/dashboard')->assertRedirect('/registration-form');
    $this->actingAs($this->account)->get('/programs/create')->assertRedirect('/registration-form');

    $this->actingAs($this->account)->get('/registration-form')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('registration-form')->where('submission', null));
});

it('sends a profiled resident away from the form, to the dashboard', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->b22->id]);
    $this->account->update(['resident_id' => $resident->id]);

    $this->actingAs($this->account)->get('/registration-form')->assertRedirect('/dashboard');
    $this->actingAs($this->account)->post('/registration-form', rbiForm())->assertForbidden();
});

it('saves the form with its documents privately and tells the barangay staff', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect('/registration-form');

    $submission = RegistrationSubmission::where('user_id', $this->account->id)->firstOrFail();
    $document = $submission->documents()->firstOrFail();

    expect($submission->status)->toBe('pending')
        ->and($submission->data['last_name'])->toBe('Santos')
        // The readable address is composed from the picked codes.
        ->and($submission->data['address'])->toContain('Barangay 22')
        ->and($document->type)->toBe('valid_id')
        ->and($document->original_name)->toBe('senior-id.jpg');
    Storage::disk('documents')->assertExists($document->path);

    foreach ([$this->bhw, $this->secretary] as $staff) {
        expect(AppNotification::where('user_id', $staff->id)->where('title', 'Registration form to review')->exists())->toBeTrue();
    }
});

it('requires a valid ID, and the matching proof for every sector claimed', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm(['documents' => []]))
        ->assertSessionHasErrors('documents.valid_id');

    $this->actingAs($this->account)->post('/registration-form', rbiForm(['is_pwd' => true, 'is_solo_parent' => true]))
        ->assertSessionHasErrors(['documents.pwd_id', 'documents.solo_parent_id']);

    expect(RegistrationSubmission::count())->toBe(0);
});

it('refuses files that are not photos or PDFs, or too large', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm([
        'documents' => ['valid_id' => [UploadedFile::fake()->create('id.exe', 10, 'application/octet-stream')]],
    ]))->assertSessionHasErrors('documents.valid_id.0');

    $this->actingAs($this->account)->post('/registration-form', rbiForm([
        'documents' => ['valid_id' => [UploadedFile::fake()->create('huge.jpg', 6000, 'image/jpeg')]],
    ]))->assertSessionHasErrors('documents.valid_id.0');
});

it('lets the owner and their barangay staff open a document, logging staff views, and nobody else', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());
    $document = RegistrationDocument::firstOrFail();
    $url = "/registration-documents/{$document->id}";

    $this->actingAs($this->account)->get($url)->assertOk();
    $this->actingAs($this->bhw)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $log = AuditLog::where('action', 'view')->where('table_affected', 'registration_documents')->firstOrFail();
    expect($log->user_id)->toBe($this->bhw->id)
        ->and(app(ActivityLogPresenter::class)->describe($log)['summary'])->toBe('Opened a registration document of');

    $outsider = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b23->id]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $otherResident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => Resident::factory()->create(['barangay_id' => $this->b22->id])->id]);

    $this->actingAs($outsider)->get($url)->assertForbidden();
    $this->actingAs($superAdmin)->get($url)->assertForbidden();
    $this->actingAs($otherResident)->get($url)->assertForbidden();
});

it('approves the form into a resident record, verifying only the tags staff checked', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm([
        'is_solo_parent' => true,
        'documents' => [
            'valid_id' => [UploadedFile::fake()->create('id.jpg', 200, 'image/jpeg')],
            'solo_parent_id' => [UploadedFile::fake()->create('solo.jpg', 200, 'image/jpeg')],
        ],
    ]));

    $this->actingAs($this->bhw)->get("/resident-registrations/{$this->account->id}")
        ->assertInertia(fn ($page) => $page
            ->where('submission.status', 'pending')
            ->where('submission.tags', fn ($tags) => collect($tags)->pluck('code')->sort()->values()->all() === ['SENIOR', 'SOLO_PARENT'])
            ->has('submission.documents', 2));

    $this->actingAs($this->bhw)
        ->post("/resident-registrations/{$this->account->id}/approve", ['verify_sectors' => ['SENIOR']])
        ->assertRedirect();

    $account = $this->account->fresh();
    $resident = Resident::findOrFail($account->resident_id);

    expect($account->hasVerifiedEmail())->toBeTrue()
        ->and($resident->full_name)->toBe('Maria Santos')
        ->and($resident->profiled_by_user_id)->toBe($this->bhw->id)
        ->and($resident->resident_id)->not->toBeNull()
        ->and($resident->is_solo_parent)->toBeTrue()
        // Checked: a beneficiary at once. Not checked: waits on the Sector Lists.
        ->and($resident->sectors()->pluck('code')->all())->toBe(['SENIOR'])
        ->and($resident->sectorTags()->pluck('code')->sort()->values()->all())->toBe(['SENIOR', 'SOLO_PARENT'])
        ->and(RegistrationSubmission::first()->status)->toBe('approved');

    // Approved, so the app opens for them and the form no longer does.
    $this->actingAs($account)->get('/dashboard')->assertOk();
    $this->actingAs($account)->get('/registration-form')->assertRedirect('/dashboard');
});

it('sends a form back with a note, and takes the corrected one', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());

    $this->actingAs($this->secretary)
        ->post("/resident-registrations/{$this->account->id}/return", ['note' => 'The ID photo is blurry.'])
        ->assertRedirect('/resident-registrations');

    expect(RegistrationSubmission::first()->status)->toBe('returned')
        ->and(AppNotification::where('user_id', $this->account->id)->where('message', 'The ID photo is blurry.')->exists())->toBeTrue();

    $this->actingAs($this->account)->get('/registration-form')
        ->assertInertia(fn ($page) => $page->where('submission.status', 'returned')->where('submission.review_note', 'The ID photo is blurry.'));

    // Replace the blurry photo with a clear one.
    $old = RegistrationDocument::firstOrFail();
    $this->actingAs($this->account)->post('/registration-form', rbiForm([
        'remove_documents' => [$old->id],
        'documents' => ['valid_id' => [UploadedFile::fake()->create('clear-id.jpg', 200, 'image/jpeg')]],
    ]))->assertSessionHasNoErrors();

    $submission = RegistrationSubmission::firstOrFail();
    expect($submission->status)->toBe('pending')
        ->and($submission->review_note)->toBeNull()
        ->and($submission->documents()->pluck('original_name')->all())->toBe(['clear-id.jpg']);
    Storage::disk('documents')->assertMissing($old->path);
});

it('needs a note to send a form back', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());

    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/return", ['note' => ''])
        ->assertSessionHasErrors('note');
    expect(RegistrationSubmission::first()->status)->toBe('pending');
});

it('keeps review to the resident\'s own barangay, and the super admin read-only', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());
    $outsider = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b23->id]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($outsider)->post("/resident-registrations/{$this->account->id}/approve")->assertForbidden();
    $this->actingAs($outsider)->get("/resident-registrations/{$this->account->id}")->assertForbidden();
    $this->actingAs($superAdmin)->post("/resident-registrations/{$this->account->id}/approve")->assertForbidden();
    $this->actingAs($superAdmin)->get("/resident-registrations/{$this->account->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canVerify', false)->where('submission.documents.0.url', null));

    expect($this->account->fresh()->resident_id)->toBeNull();
});

it('approves only once when two staff members act on the same form', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());

    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve")->assertRedirect();
    // The second staff member's page was already open; the account is no longer pending.
    $this->actingAs($this->secretary)->post("/resident-registrations/{$this->account->id}/approve")->assertNotFound();

    expect(Resident::where('email', 'maria@example.com')->count())->toBe(1);
});

it('warns the reviewer when the person may already have a resident record', function () {
    $existing = Resident::factory()->create([
        'barangay_id' => $this->b22->id,
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'date_of_birth' => now()->subYears(66)->toDateString(),
    ]);
    $this->actingAs($this->account)->post('/registration-form', rbiForm());

    $this->actingAs($this->bhw)->get("/resident-registrations/{$this->account->id}")
        ->assertInertia(fn ($page) => $page
            ->where('submission.possible_duplicates.0.reason', 'Same name and birth date')
            ->where('submission.possible_duplicates.0.url', route('residents.show', $existing)));
});

it('still lets staff profile a pending account in person', function () {
    $this->actingAs($this->bhw)->get("/residents/create?linked_user={$this->account->id}")->assertOk();
});

it('lets a brand new account load every level of the address lists its form needs', function () {
    $levels = ['regions' => '100000000', '100000000/children' => '104300000', '104300000/children' => '104305000', '104305000/children' => '104305018'];

    foreach ($levels as $path => $code) {
        $this->actingAs($this->account)->getJson("/psgc/{$path}")->assertOk()->assertJsonFragment(['code' => $code]);
    }
});

it('keeps the address lists to signed-in people', function () {
    $this->getJson('/psgc/regions')->assertUnauthorized();
});

it('does not let the browser keep an empty address list', function () {
    PsgcLocation::query()->delete();

    expect($this->actingAs($this->account)->getJson('/psgc/regions')->assertOk()->assertExactJson([])->headers->get('Cache-Control'))
        ->toContain('no-store');
});
