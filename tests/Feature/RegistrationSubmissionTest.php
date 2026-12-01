<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\BarangayZone;
use App\Models\Household;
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
        'household_status' => 'unsure',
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

// --- Household and family, described by the resident and matched by staff ---

/** Sends the form, then opens the review page's props as the BHW. */
function reviewProps($test, array $form): array
{
    $test->actingAs($test->account)->post('/registration-form', rbiForm($form))->assertSessionHasNoErrors();

    return $test->actingAs($test->bhw)->get("/resident-registrations/{$test->account->id}")->assertOk()->viewData('page')['props']['submission'];
}

it('asks about the household, and for a registered one needs its number or the head', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm(['household_status' => null]))->assertSessionHasErrors('household_status');
    $this->actingAs($this->account)->post('/registration-form', rbiForm(['household_status' => 'registered']))->assertSessionHasErrors('household_number');

    foreach ([['household_number' => 'HH-1'], ['household_head_name' => 'Pedro Santos'], ['is_household_head' => true]] as $answer) {
        $this->actingAs($this->account->fresh())->post('/registration-form', rbiForm(['household_status' => 'registered', ...$answer]))->assertSessionHasNoErrors();
        RegistrationSubmission::query()->delete();
    }
});

it('answers the resident the same way whether or not the household number exists', function () {
    Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-777']);

    foreach (['HH-777', 'HH-000000'] as $number) {
        $this->actingAs($this->account->fresh())->post('/registration-form', rbiForm(['household_status' => 'registered', 'household_number' => $number]))
            ->assertSessionHasNoErrors()->assertRedirect('/registration-form');
        $page = $this->actingAs($this->account->fresh())->get('/registration-form')->viewData('page')['props'];

        expect($page['submission'])->not->toHaveKey('matches')
            ->and($page)->toHaveKeys(['account', 'zones'])
            ->and($page)->not->toHaveKeys(['households', 'residents']);
        RegistrationSubmission::query()->delete();
    }
});

it('keeps the record searches closed to an account that is not approved', function () {
    foreach (['/households/search?q=a', '/residents/search?q=a'] as $url) {
        $this->actingAs($this->account)->getJson($url)->assertForbidden();
    }
});

it('finds the household by number however it is typed, in this barangay only', function (string $typed) {
    $mine = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-0777']);
    Household::factory()->create(['barangay_id' => $this->b23->id, 'household_number' => 'HH-0777']);

    $households = reviewProps($this, ['household_status' => 'registered', 'household_number' => $typed])['matches']['households'];

    expect(collect($households)->pluck('id')->all())->toBe([$mine->id])
        ->and($households[0]['clue'])->toBe('number');
})->with(['HH-0777', 'hh 0777', 'HH0777', '0777']);

it('finds the household by its generated ID', function () {
    $mine = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => null]);
    $mine->assignPublicId();

    $households = reviewProps($this, ['household_status' => 'registered', 'household_number' => $mine->getAttribute('household_id')])['matches']['households'];

    expect(collect($households)->pluck('id')->all())->toBe([$mine->id]);
});

it('shows every household with the number when staff used it twice', function () {
    Household::factory()->count(2)->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-5']);

    expect(reviewProps($this, ['household_status' => 'registered', 'household_number' => 'HH-5'])['matches']['households'])->toHaveCount(2);
});

it('suggests households and parents by name, from this barangay only', function () {
    $home = Household::factory()->create(['barangay_id' => $this->b22->id]);
    $mother = Resident::factory()->create(['barangay_id' => $this->b22->id, 'household_id' => $home->id, 'first_name' => 'Lorna', 'middle_name' => null, 'last_name' => 'Santos', 'sex' => 'female', 'is_active' => true]);
    Resident::factory()->create(['barangay_id' => $this->b23->id, 'first_name' => 'Lorna', 'middle_name' => null, 'last_name' => 'Santos', 'sex' => 'female', 'is_active' => true]);

    $matches = reviewProps($this, ['household_head_name' => 'Lorna Santos', 'mother_name' => 'Lorna Santos', 'father_name' => 'Lorna Santos'])['matches'];

    expect(collect($matches['mother'])->pluck('id')->all())->toBe([$mother->id])
        ->and($matches['father'])->toBe([])
        ->and(collect($matches['households'])->pluck('id')->all())->toBe([$home->id]);
});

it('warns about another waiting form from the same address', function () {
    $sibling = User::factory()->create(['name' => 'Jun Santos', 'role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => null, 'registration_id' => 'REG-000124']);
    $this->actingAs($sibling)->post('/registration-form', rbiForm(['first_name' => 'Jun', 'address_street' => 'purok 3']))->assertSessionHasNoErrors();

    $forms = reviewProps($this, [])['matches']['other_forms'];

    expect($forms)->toHaveCount(1)->and($forms[0]['name'])->toBe('Jun Santos')->and($forms[0]['reason'])->toBe('same address');

    // Profiled in person since: no longer waiting, and its page would not open.
    $sibling->update(['resident_id' => Resident::factory()->create(['barangay_id' => $this->b22->id])->id]);
    expect(reviewProps($this, [])['matches']['other_forms'])->toBe([]);
});

it('shows no matches to the super admin, who cannot act on them', function () {
    $this->actingAs($this->account)->post('/registration-form', rbiForm());
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)->get("/resident-registrations/{$this->account->id}")
        ->assertInertia(fn ($page) => $page->where('submission.matches', null));
});

it('adds the resident to the household and family staff chose, never to what they typed', function () {
    $typed = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-1']);
    $chosen = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-2']);
    $mother = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(90), 'is_active' => true]);
    reviewProps($this, ['household_status' => 'registered', 'household_number' => 'HH-1', 'mother_name' => 'Someone Else']);

    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve", [
        'household_action' => 'existing', 'household_id' => $chosen->id, 'mother_resident_id' => $mother->id,
    ])->assertSessionHasNoErrors();

    $resident = Resident::findOrFail($this->account->fresh()->resident_id);
    expect($resident->household_id)->toBe($chosen->id)
        ->and($resident->mother_resident_id)->toBe($mother->id)
        ->and($typed->residents()->count())->toBe(0)
        ->and(AuditLog::where('table_affected', 'households')->where('record_id', $chosen->id)->exists())->toBeTrue();
});

it('creates the household from the form, with its head, and never takes 4Ps from a resident', function () {
    $zone = BarangayZone::where('barangay_id', $this->b22->id)->firstOrFail();
    reviewProps($this, ['household_status' => 'new', 'household_zone_id' => $zone->id, 'household_member_count' => 4, 'is_household_head' => true, 'is_4ps_beneficiary' => true]);

    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve", [
        'household_action' => 'create', 'new_household_number' => 'HH-900', 'set_household_head' => true,
    ])->assertSessionHasNoErrors();

    $resident = Resident::findOrFail($this->account->fresh()->resident_id);
    $household = Household::findOrFail($resident->household_id);
    expect($household->barangay_id)->toBe($this->b22->id)
        ->and($household->zone_id)->toBe($zone->id)
        ->and($household->member_count)->toEqual(4)
        ->and($household->household_number)->toBe('HH-900')
        ->and($household->getAttribute('household_id'))->toBe(sprintf('HH-%06d', $household->id))
        ->and($household->address)->toContain('Purok 3')
        ->and((bool) $household->is_4ps_beneficiary)->toBeFalse()
        ->and($household->leader_resident_id)->toBe($resident->id);
});

it('approves with no household when staff leave it for later', function () {
    reviewProps($this, []);
    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve", ['household_action' => 'none'])->assertSessionHasNoErrors();

    expect(Resident::findOrFail($this->account->fresh()->resident_id)->household_id)->toBeNull();
});

it('refuses a household or parent of another barangay, approving nothing', function () {
    $outside = Household::factory()->create(['barangay_id' => $this->b23->id]);
    $stranger = Resident::factory()->create(['barangay_id' => $this->b23->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(90), 'is_active' => true]);
    reviewProps($this, []);
    $url = "/resident-registrations/{$this->account->id}/approve";

    $this->actingAs($this->bhw)->post($url, ['household_action' => 'existing', 'household_id' => $outside->id])->assertSessionHasErrors('household_id');
    $this->actingAs($this->bhw)->post($url, ['household_action' => 'existing'])->assertSessionHasErrors('household_id');
    $this->actingAs($this->bhw)->post($url, ['mother_resident_id' => $stranger->id])->assertSessionHasErrors('mother_resident_id');

    expect($this->account->fresh()->resident_id)->toBeNull();
});

it('holds the family staff choose to the same rules as the staff form', function () {
    $man = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(90), 'is_active' => true]);
    $younger = Resident::factory()->create(['barangay_id' => $this->b22->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(20), 'is_active' => true]);
    reviewProps($this, []);

    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve", ['mother_resident_id' => $man->id, 'father_resident_id' => $younger->id])
        ->assertSessionHasErrors(['mother_resident_id', 'father_resident_id']);
});

it('does not let a minor be the household head', function () {
    $minor = ['date_of_birth' => now()->subYears(16)->toDateString(), 'civil_status' => 'single', 'residency_start_date' => null];
    $this->actingAs($this->account)->post('/registration-form', rbiForm([...$minor, 'is_household_head' => true]))->assertSessionHasErrors('is_household_head');

    reviewProps($this, $minor);
    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve", ['household_action' => 'create', 'set_household_head' => true])
        ->assertSessionHasErrors('set_household_head');
});

it('drops answers left over from a household choice that was changed', function () {
    $zone = BarangayZone::where('barangay_id', $this->b22->id)->firstOrFail();
    $data = reviewProps($this, ['household_status' => 'new', 'household_number' => 'HH-1', 'household_zone_id' => $zone->id])['data'];

    expect($data['household_number'])->toBeNull()->and((int) $data['household_zone_id'])->toBe($zone->id);
});

it('refuses a purok of another barangay', function () {
    $zone = BarangayZone::create(['barangay_id' => $this->b23->id, 'zone_name' => 'Purok Elsewhere']);

    $this->actingAs($this->account)->post('/registration-form', rbiForm(['household_status' => 'new', 'household_zone_id' => $zone->id]))
        ->assertSessionHasErrors('household_zone_id');
});

it('carries the previous address onto the resident record', function () {
    reviewProps($this, ['previous_region_code' => '100000000', 'previous_province_code' => '104300000', 'previous_city_code' => '104305000', 'previous_barangay_code' => '104305018', 'previous_street' => 'Old Street']);
    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve")->assertSessionHasNoErrors();

    expect(Resident::findOrFail($this->account->fresh()->resident_id)->previous_address)->toContain('Old Street');
});

it('still opens a form sent before the household question existed', function () {
    reviewProps($this, []);
    $submission = RegistrationSubmission::firstOrFail();
    $submission->update(['data' => array_diff_key($submission->data, array_flip(['household_status', 'household_number', 'household_head_name', 'mother_name', 'is_household_head']))]);

    $this->actingAs($this->bhw)->get("/resident-registrations/{$this->account->id}")->assertOk();
    $this->actingAs($this->bhw)->post("/resident-registrations/{$this->account->id}/approve")->assertSessionHasNoErrors();
});
