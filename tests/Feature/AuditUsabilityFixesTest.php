<?php

use App\Models\Barangay;
use App\Models\BarangayZone;
use App\Models\Household;
use App\Models\Resident;
use App\Models\User;
use App\Services\SectorClassificationService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

// QA audit, batch 5: usability, data quality and the small ones (QA-035, 038, 042, 043, 046, 047).
beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
    $this->b22 = Barangay::where('name', 'Barangay 22')->firstOrFail();
    $this->b23 = Barangay::where('name', 'Barangay 23')->firstOrFail();
    $this->bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $this->b22->id]);
    $this->admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);
    $this->super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);
    $this->person = ['last_name' => 'Cruz', 'first_name' => 'Ana', 'date_of_birth' => '1990-05-01', 'sex' => 'female', 'civil_status' => 'single'];
});

/** WCAG contrast ratio of two #rrggbb colors. */
function contrastOf(string $a, string $b): float
{
    $light = function (string $hex): float {
        [$r, $g, $b] = array_map(fn (string $pair) => hexdec($pair) / 255, str_split(ltrim($hex, '#'), 2));
        $linear = fn (float $c) => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $linear($r) + 0.7152 * $linear($g) + 0.0722 * $linear($b);
    };
    [$x, $y] = [$light($a), $light($b)];

    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

it('keeps the main text colors readable in both themes', function (string $theme) {
    $css = (string) file_get_contents(resource_path('css/app.css'));
    preg_match($theme === 'dark' ? '/\n\.dark \{(.*?)\n\}/s' : '/\n:root \{(.*?)\n\}/s', $css, $block);
    preg_match_all('/--([\w-]+):\s*(#[0-9a-f]{6});/i', $block[1], $found);
    $c = array_combine($found[1], $found[2]);

    foreach ([
        ['primary', 'primary-foreground'], ['primary', 'background'], ['primary', 'card'], ['primary', 'accent'], ['primary', 'muted'],
        ['muted-foreground', 'background'], ['muted-foreground', 'card'], ['muted-foreground', 'muted'], ['muted-foreground', 'accent'],
        ['success-text', 'card'], ['warning-text', 'card'], ['info-text', 'card'], ['foreground', 'background'],
    ] as [$text, $surface]) {
        expect(contrastOf($c[$text], $c[$surface]))->toBeGreaterThanOrEqual(4.5, "{$theme}: {$text} on {$surface}");
    }
})->with(['light', 'dark']);

it('tells the browser which language a signed-in page is in', function (string $cookie, string $lang) {
    $this->actingAs($this->bhw)->withUnencryptedCookie('app_lang', $cookie)->get('/help')->assertSee("<html lang=\"{$lang}\"", false);
    auth()->logout();
    $this->withUnencryptedCookie('app_lang', $cookie)->get('/login')->assertSee('<html lang="en"', false);
})->with([['fil', 'fil'], ['ceb', 'ceb'], ['en', 'en'], ['xx', 'en']]);

it('explains a whole sector list without a query per person', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->bhw)->get('/sector-lists/senior')->assertOk();

        return count(DB::getQueryLog());
    };
    $add = fn (int $n) => Resident::factory()->count($n)->create(['barangay_id' => $this->b22->id, 'date_of_birth' => now()->subYears(70)])
        ->each(fn (Resident $resident) => app(SectorClassificationService::class)->classify($resident, $this->bhw->id));

    $add(2);
    $count();
    $few = $count();
    $add(18);
    expect($count())->toBe($few);
});

it('refuses details that contradict the birth date', function (array $details, string $field) {
    $this->actingAs($this->bhw)->post('/residents', [...$this->person, ...$details])->assertSessionHasErrors($field);
})->with([
    'lived here before birth' => [['residency_start_date' => '1980-01-01'], 'residency_start_date'],
    'married child' => [['date_of_birth' => now()->subYears(5)->toDateString(), 'civil_status' => 'married'], 'civil_status'],
    'solo parent child' => [['date_of_birth' => now()->subYears(5)->toDateString(), 'is_solo_parent' => true], 'is_solo_parent'],
]);

it('accepts details that agree with the birth date', function (array $details) {
    $this->actingAs($this->bhw)->post('/residents', [...$this->person, ...$details])->assertSessionHasNoErrors();
})->with([
    'born here' => [['residency_start_date' => '1990-05-01']],
    'moved here later' => [['residency_start_date' => '2010-01-01']],
    'young spouse' => [['date_of_birth' => now()->subYears(17)->toDateString(), 'civil_status' => 'married']],
    'child' => [['date_of_birth' => now()->subYears(5)->toDateString()]],
]);

it('keeps a household to the zones and numbers of its own barangay', function () {
    $ours = BarangayZone::create(['barangay_id' => $this->b22->id, 'zone_name' => 'Our purok']);
    $theirs = BarangayZone::create(['barangay_id' => $this->b23->id, 'zone_name' => 'Their purok']);
    Household::factory()->create(['barangay_id' => $this->b23->id, 'household_number' => 'HH-2']);
    $first = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH-1']);
    $twin = Household::factory()->create(['barangay_id' => $this->b22->id, 'household_number' => 'HH 1']);
    $form = ['address' => 'Purok 1'];
    $this->actingAs($this->bhw);

    $this->post('/households', [...$form, 'zone_id' => $theirs->id])->assertSessionHasErrors('zone_id');
    $this->post('/households', [...$form, 'household_number' => 'hh1'])->assertSessionHasErrors('household_number');
    $this->post('/households', [...$form, 'zone_id' => $ours->id, 'household_number' => 'HH-2'])->assertSessionHasNoErrors();
    $this->post('/households', [...$form])->assertSessionHasNoErrors();
    $this->post('/households', [...$form])->assertSessionHasNoErrors();

    // Old households that share a number can still be edited.
    $this->put("/households/{$twin->id}", [...$form, 'household_number' => 'HH 1'])->assertSessionHasNoErrors();
    $this->put("/households/{$twin->id}", [...$form, 'household_number' => 'HH-2'])->assertSessionHasErrors('household_number');
    $this->put("/households/{$first->id}", [...$form, 'household_number' => 'HH-9'])->assertSessionHasNoErrors();
});

it('does not treat typed symbols as wildcards', function (string $term) {
    expect(Resident::searchWords($term))->toBe([]);
})->with(['%', '_', '% _ %', '___']);

it('lets only the super admin set an admin\'s password', function () {
    $peer = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $this->b22->id]);

    $this->actingAs($this->admin)->post("/staff/{$peer->id}/reset-password", ['password' => 'A-new-password1'])->assertForbidden();
    $this->actingAs($this->admin)->post("/staff/{$this->bhw->id}/reset-password", ['password' => 'A-new-password1'])->assertSessionHas('success');
    $this->actingAs($this->super)->post("/staff/{$peer->id}/reset-password", ['password' => 'A-new-password1'])->assertSessionHas('success');
});

it('gives uploaded files no web address, and no route an unnamed limit', function () {
    expect(collect(Route::getRoutes()->getRoutes())->contains(fn ($route) => str_starts_with($route->uri(), 'storage/')))->toBeFalse();

    $unnamed = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && preg_match('/^throttle:\d/', $m)))
        ->map(fn ($route) => $route->uri())->values()->all();
    expect($unnamed)->toBe([]);
});
