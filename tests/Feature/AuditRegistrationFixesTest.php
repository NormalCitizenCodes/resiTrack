<?php

use App\Models\AccountDeletionRequest;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DuplicateAlert;
use App\Models\Program;
use App\Models\PsgcLocation;
use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmission;
use App\Models\Resident;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use App\Services\RegistrationApproval;
use App\Services\RegistrationMatcher;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// QA audit, batch 3: registration and privacy (QA-005, 007, 017, 019 to 022).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    Storage::fake('documents');

    foreach ([['100000000', 'Northern Mindanao', PsgcLocation::REGION, null], ['104300000', 'Misamis Oriental', PsgcLocation::PROVINCE, '100000000'], ['104305000', 'City of Cagayan De Oro', PsgcLocation::CITY, '104300000'], ['104305018', 'Barangay 22 (Pob.)', PsgcLocation::BARANGAY, '104305000'], ['104305019', 'Barangay 23 (Pob.)', PsgcLocation::BARANGAY, '104305000']] as [$code, $name, $level, $parent]) {
        PsgcLocation::create(['code' => $code, 'name' => $name, 'level' => $level, 'parent_code' => $parent]);
    }

    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b22->update(['psgc_code' => '104305018']);
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);

    $this->account = fn (string $email = 'maria@example.com') => User::factory()->create([
        'name' => 'Maria Peña', 'email' => $email, 'role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id,
        'resident_id' => null, 'registration_id' => 'REG-'.fake()->unique()->numerify('######'), 'email_verified_at' => null,
    ]);
    $this->file = fn (int $kb = 200) => UploadedFile::fake()->create('id.jpg', $kb, 'image/jpeg');
    $this->form = fn (array $more = []) => [...[
        'first_name' => 'Maria', 'last_name' => 'Peña', 'date_of_birth' => now()->subYears(66)->toDateString(),
        'sex' => 'female', 'civil_status' => 'widowed', 'household_status' => 'unsure',
        'address_region_code' => '100000000', 'address_province_code' => '104300000', 'address_city_code' => '104305000',
        'address_barangay_code' => '104305018', 'address_street' => 'Purok 3',
        'documents' => ['valid_id' => [($this->file)()]],
    ], ...$more];
    $this->send = function (?User $account = null, array $more = []): RegistrationSubmission {
        $account ??= ($this->account)();
        $this->actingAs($account)->post('/registration-form', ($this->form)($more))->assertSessionHasNoErrors();

        return RegistrationSubmission::where('user_id', $account->id)->firstOrFail();
    };
    $this->approve = fn (RegistrationSubmission $form, array $more = []) => $this->actingAs($this->bhw)->post("/resident-registrations/{$form->user_id}/approve", $more);
});

// --- QA-005 ---

it('lets someone whose record was permanently deleted register again from the start', function () {
    $form = ($this->send)();
    ($this->approve)($form)->assertSessionHasNoErrors();
    $resident = Resident::sole();
    $path = RegistrationDocument::sole()->path;
    $program = Program::create(['title' => 'Aid', 'status' => 'active', 'slots_available' => 1, 'slots_filled' => 1]);
    Beneficiary::create(['program_id' => $program->id, 'resident_id' => $resident->id, 'status' => 'active']);

    $this->actingAs($this->super)->delete("/residents/{$resident->id}/permanent")->assertSessionHas('success');

    $account = $form->user->fresh();
    expect($account->isPendingProfiling())->toBeTrue()
        ->and(RegistrationSubmission::count())->toBe(0)
        ->and($program->fresh()->slots_filled)->toBe(0);
    Storage::disk('documents')->assertMissing($path);

    $again = ($this->send)($account);
    ($this->approve)($again)->assertSessionHasNoErrors();
    expect($account->fresh()->resident_id)->not->toBeNull();
});

it('turns off a staff-made login when its record is permanently deleted', function () {
    $resident = Resident::factory()->create(['barangay_id' => $this->b22->id]);
    $login = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b22->id, 'resident_id' => $resident->id]);

    $this->actingAs($this->super)->delete("/residents/{$resident->id}/permanent");

    expect($login->fresh()->is_active)->toBeFalse()->and($login->fresh()->resident_id)->toBeNull();
});

// --- QA-007 ---

it('configures PHP to accept everything the form allows', function () {
    $docker = (string) file_get_contents(base_path('Dockerfile'));

    expect($docker)->toContain('upload_max_filesize=6M')->toContain('post_max_size=64M');
    // 11 files of 5 MB fit in one post, with room for the fields.
    expect(11 * 5)->toBeLessThan(64);

    $this->actingAs(($this->account)())->post('/registration-form', ($this->form)(['documents' => ['valid_id' => [($this->file)(4900)]]]))->assertSessionHasNoErrors();
});

it('explains a failed upload in plain words', function () {
    $broken = new UploadedFile(__FILE__, 'id.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs(($this->account)())->post('/registration-form', ($this->form)(['documents' => ['valid_id' => [$broken]]]))
        ->assertSessionHasErrors(['documents.valid_id.0' => 'This file could not be uploaded. Use a photo or PDF of 5 MB or smaller, then try again.']);
});

// --- QA-017 ---

it('finds the same person however the name or PhilSys number was typed', function (array $first, array $second, string $basis) {
    $shared = ['barangay_id' => $this->b22->id, 'address' => null];
    Resident::factory()->create([...$shared, 'date_of_birth' => '1980-01-01', 'philsys_card_no' => null, ...$first]);
    $new = Resident::factory()->create([...$shared, 'date_of_birth' => '1980-01-01', 'philsys_card_no' => null, ...$second]);

    expect(app(DuplicateDetectionService::class)->scan($new))->toBe(1)
        ->and(DuplicateAlert::sole()->match_basis)->toBe($basis);
})->with([
    'PhilSys spaced differently' => [['philsys_card_no' => '1234-5678-9012', 'first_name' => 'Ana'], ['philsys_card_no' => '1234 5678 9012', 'first_name' => 'Liza'], 'philsys'],
    'accented capitals' => [['first_name' => 'Jose', 'last_name' => 'Peña'], ['first_name' => 'JOSE', 'last_name' => 'PEÑA'], 'name_dob'],
    'accent or none' => [['first_name' => 'José', 'last_name' => 'Peña'], ['first_name' => 'Jose', 'last_name' => 'Pena'], 'name_dob'],
    'spaces and hyphens' => [['first_name' => 'Maria Luisa', 'last_name' => 'Dela Cruz'], ['first_name' => ' Maria-Luisa ', 'last_name' => 'dela  cruz'], 'name_dob'],
]);

it('does not confuse different people', function (array $second) {
    Resident::factory()->create(['barangay_id' => $this->b22->id, 'address' => null, 'date_of_birth' => '1980-01-01', 'first_name' => 'Jose', 'last_name' => 'Peña', 'sex' => 'male', 'philsys_card_no' => '1234-5678-9012']);
    $new = Resident::factory()->create(['barangay_id' => $this->b22->id, 'address' => null, 'date_of_birth' => '1980-01-01', 'first_name' => 'Jose', 'last_name' => 'Peña', 'sex' => 'male', 'philsys_card_no' => null, ...$second]);

    expect(app(DuplicateDetectionService::class)->scan($new))->toBe(0);
})->with([
    // A close first name counts only for the same sex (DuplicateScoreTest has the other half).
    'another first name' => [['first_name' => 'Josefa', 'sex' => 'female']],
    'another surname' => [['last_name' => 'Penafiel']],
    'another birth date' => [['date_of_birth' => '1980-01-02']],
    'too few PhilSys digits' => [['first_name' => 'Ana', 'philsys_card_no' => '-']],
]);

// --- QA-019 ---

it('warns when the address is in another barangay', function () {
    $here = ($this->send)();
    $there = ($this->send)(($this->account)('b@example.com'), ['address_barangay_code' => '104305019']);

    $this->actingAs($this->bhw)->get("/resident-registrations/{$here->user_id}")->assertInertia(fn ($page) => $page->where('submission.other_barangay', null));
    $this->actingAs($this->bhw)->get("/resident-registrations/{$there->user_id}")->assertInertia(fn ($page) => $page
        ->where('submission.other_barangay', fn ($text) => str_contains($text, 'Barangay 23')));
});

it('needs the reviewer to confirm before making a second record for someone', function () {
    Resident::factory()->create(['barangay_id' => $this->b23->id, 'first_name' => 'MARIA', 'last_name' => 'Pena', 'date_of_birth' => now()->subYears(66)->toDateString()]);
    $form = ($this->send)();

    $this->actingAs($this->bhw)->get("/resident-registrations/{$form->user_id}")->assertInertia(fn ($page) => $page->has('submission.possible_duplicates', 1));
    ($this->approve)($form)->assertSessionHasErrors('different_person');
    expect(Resident::count())->toBe(1);

    ($this->approve)($form, ['different_person' => true])->assertSessionHasNoErrors();
    expect(Resident::count())->toBe(2)
        ->and(AuditLog::where('action', 'approve')->where('table_affected', 'registration_submissions')->sole()->new_value)->toContain('different person');
});

it('compares waiting forms by PhilSys number too', function () {
    $first = ($this->send)(null, ['philsys_card_no' => '1234-5678-9012', 'address_street' => 'Purok 1']);
    ($this->send)(($this->account)('b@example.com'), ['philsys_card_no' => '1234 5678 9012', 'address_street' => 'Purok 9', 'first_name' => 'Other']);

    expect(app(RegistrationMatcher::class)->for($first)['other_forms'][0]['reason'])->toBe('same PhilSys number');
});

// --- QA-020 ---

it('verifies a sector without a document only when the proof was seen in person', function () {
    $form = ($this->send)();
    RegistrationDocument::query()->get()->each->delete();

    ($this->approve)($form, ['verify_sectors' => ['SENIOR']])->assertSessionHasErrors('verify_sectors');
    expect(Resident::count())->toBe(0);

    ($this->approve)($form, ['verify_sectors' => ['SENIOR'], 'seen_in_person' => ['SENIOR']])->assertSessionHasNoErrors();
    expect(Resident::sole()->sectors()->pluck('code')->all())->toBe(['SENIOR'])
        ->and(AuditLog::where('action', 'approve')->where('table_affected', 'registration_submissions')->sole()->new_value)->toContain('"seen_in_person":"SENIOR"');
});

// --- QA-021 ---

it('settles the online form when the person is profiled in person', function () {
    $form = ($this->send)();
    $resident = Resident::factory()->create(['barangay_id' => $this->b22->id, 'profiled_by_user_id' => $this->bhw->id]);
    app(RegistrationApproval::class)->linkAccount($form->user, $resident);

    expect($form->fresh()->status)->toBe('approved')
        ->and($form->fresh()->resident_id)->toBe($resident->id)
        ->and($form->fresh()->reviewed_by)->toBe($this->bhw->id);
});

it('deletes the ID files 30 days after the decision, and not before', function () {
    $decided = ($this->send)();
    ($this->approve)($decided);
    $waiting = ($this->send)(($this->account)('b@example.com'), ['first_name' => 'Other', 'date_of_birth' => '1960-02-02']);
    $path = $decided->documents()->sole()->path;

    $this->travel(29)->days();
    $this->artisan('registrations:purge-documents');
    Storage::disk('documents')->assertExists($path);

    $this->travel(2)->days();
    $this->artisan('registrations:purge-documents');
    Storage::disk('documents')->assertMissing($path);
    expect($decided->documents()->count())->toBe(0)
        ->and($decided->fresh())->not->toBeNull()
        ->and($waiting->documents()->count())->toBe(1)
        ->and(AuditLog::where('action', 'purge')->count())->toBe(1);
});

it('deletes the ID files at once when an account deletion is approved', function () {
    $form = ($this->send)();
    ($this->approve)($form);
    $account = $form->user->fresh();
    $path = RegistrationDocument::sole()->path;

    $this->actingAs($account)->post('/settings/account/deletion-request', ['reason' => 'Moving away']);
    $request = AccountDeletionRequest::sole();
    $this->actingAs($this->admin)->post("/account-deletion-requests/{$request->id}/approve")->assertSessionHas('success');

    Storage::disk('documents')->assertMissing($path);
    expect(RegistrationDocument::count())->toBe(0);
});

it('keeps the old file when sending the form again fails halfway', function () {
    $form = ($this->send)();
    $document = $form->documents()->sole();
    RegistrationDocument::creating(fn () => throw new RuntimeException('disk problem'));

    $this->withoutExceptionHandling();
    expect(fn () => $this->actingAs($form->user)->post('/registration-form', ($this->form)(['remove_documents' => [$document->id]])))
        ->toThrow(RuntimeException::class);
    RegistrationDocument::flushEventListeners();

    Storage::disk('documents')->assertExists($document->path);
    expect($form->documents()->sole()->id)->toBe($document->id)
        ->and(Storage::disk('documents')->allFiles())->toBe([$document->path]);
});

// --- QA-022 ---

it('lets staff not accept a form, with a reason, and open it again', function () {
    $form = ($this->send)();
    $url = "/resident-registrations/{$form->user_id}";
    $outsider = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b23->id]);

    $this->actingAs($outsider)->post("{$url}/reject", ['note' => 'Not from here'])->assertForbidden();
    $this->actingAs($this->super)->post("{$url}/reject", ['note' => 'Not from here'])->assertForbidden();
    $this->actingAs($this->bhw)->post("{$url}/reject")->assertSessionHasErrors('note');
    $this->actingAs($this->bhw)->post("{$url}/reject", ['note' => 'Not from here'])->assertRedirect('/resident-registrations');

    expect($form->fresh()->status)->toBe('rejected');
    $this->actingAs($form->user)->get('/registration-form')->assertInertia(fn ($page) => $page->where('submission.status', 'rejected')->where('submission.review_note', 'Not from here'));
    $this->actingAs($form->user)->post('/registration-form', ($this->form)())->assertForbidden();
    ($this->approve)($form)->assertStatus(422);

    // Not something waiting for staff any more.
    expect(User::query()->awaitingProfiling($this->b22->id)->count())->toBe(0);
    $this->actingAs($this->bhw)->get($url)->assertOk();

    $this->actingAs($this->bhw)->post("{$url}/return", ['note' => 'Please correct it'])->assertRedirect();
    $this->actingAs($form->user->fresh())->post('/registration-form', ($this->form)(['documents' => []]))->assertRedirect('/registration-form');
    expect($form->fresh()->status)->toBe('pending');
});

it('counts files already sent toward the limit', function () {
    $form = ($this->send)(null, ['documents' => ['valid_id' => [($this->file)(), ($this->file)()]]]);

    $this->actingAs($form->user)->post('/registration-form', ($this->form)())->assertSessionHasErrors('documents.valid_id');
    expect($form->documents()->count())->toBe(2);

    $this->actingAs($form->user)->post('/registration-form', ($this->form)(['remove_documents' => [$form->documents()->first()->id]]))->assertSessionHasNoErrors();
    expect($form->documents()->count())->toBe(2);
});

it('lists pending accounts a page at a time, forms to review first', function () {
    foreach (range(1, 22) as $i) {
        ($this->account)("person{$i}@example.com");
    }
    User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $this->b23->id, 'registration_id' => 'REG-Y']);
    $form = ($this->send)(($this->account)('zz@example.com'));

    $this->actingAs($this->bhw)->get('/resident-registrations')->assertInertia(fn ($page) => $page
        ->where('registrations.total', 23)
        ->has('registrations.data', 20)
        ->where('registrations.data.0.id', $form->user_id)
        ->where('registrations.data.0.submission_status', 'pending')
        ->where('registrations.data.0.submitted_at', now()->setTimezone('Asia/Manila')->format('M j, Y')));
});
