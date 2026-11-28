<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\AccountReactivationRequest;
use App\Models\Barangay;
use App\Models\BarangayZone;
use App\Models\Household;
use App\Models\PartnerAgency;
use App\Models\Resident;
use App\Models\User;
use App\Models\VulnerabilitySector;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_the_sidebar_state_is_restored_from_the_sidebar_state_cookie()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withUnencryptedCookie('sidebar_state', 'false')->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('sidebarOpen', false));

        $this->actingAs($user)->withUnencryptedCookie('sidebar_state', 'true')->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('sidebarOpen', true));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('sidebarOpen', true));
    }

    public function test_super_admin_sees_a_city_wide_barangay_summary_with_sector_breakdown(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'barangay_id' => null]);

        $this->actingAs($superAdmin)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('scope', 'City-wide')
                // the slow parts come in a second request, so the page can be drawn first
                ->missing('stats')
                ->missing('barangays')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('stats.age_distribution')
                    ->has('barangays', Barangay::count())
                    ->has('barangays.0.sector_counts')));
    }

    public function test_partner_agency_also_sees_the_city_wide_barangay_summary_but_its_own_stats_stay_scoped(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $barangay = Barangay::first();
        $agency = PartnerAgency::first();
        $agencyUser = User::factory()->create([
            'role' => User::ROLE_PARTNER_AGENCY,
            'agency_id' => $agency->id,
            'barangay_id' => $barangay->id,
        ]);

        $this->actingAs($agencyUser)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('scope', $barangay->name)
                ->loadDeferredProps(fn ($reload) => $reload->has('barangays', Barangay::count())));
    }

    public function test_barangay_admin_and_bhw_do_not_get_the_city_wide_barangay_summary(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $barangay = Barangay::first();

        foreach ([User::ROLE_BARANGAY_ADMIN, User::ROLE_BHW] as $role) {
            $staff = User::factory()->create(['role' => $role, 'barangay_id' => $barangay->id]);

            $this->actingAs($staff)->get(route('dashboard'))
                ->assertInertia(fn ($page) => $page
                    ->where('scope', $barangay->name)
                    ->has('barangays', 0));
        }
    }

    public function test_staff_get_a_needs_attention_list_scoped_to_their_own_barangay(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $own = Barangay::where('name', 'Barangay 22')->first();
        $other = Barangay::where('name', 'Barangay 23')->first();
        $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $own->id]);
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $own->id]);
        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $own->id]);
        $outsider = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $other->id]);

        AccountDeletionRequest::create(['user_id' => $resident->id, 'barangay_id' => $own->id, 'reason' => 'x', 'status' => AccountDeletionRequest::STATUS_PENDING]);
        AccountDeletionRequest::create(['user_id' => $outsider->id, 'barangay_id' => $other->id, 'reason' => 'x', 'status' => AccountDeletionRequest::STATUS_PENDING]);
        AccountReactivationRequest::create(['user_id' => $resident->id, 'barangay_id' => $own->id, 'reason' => 'x', 'status' => AccountReactivationRequest::STATUS_PENDING]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('attention', fn ($items) => collect($items)->pluck('count', 'key')->all() === ['duplicates' => 0, 'registrations' => 0, 'documents' => 0, 'concerns' => 0, 'deletions' => 1, 'reactivations' => 1])));

        $this->actingAs($bhw)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('attention', fn ($items) => collect($items)->pluck('key')->all() === ['duplicates', 'registrations', 'documents', 'concerns'])));
    }

    public function test_the_needs_attention_list_says_how_long_the_oldest_item_has_waited(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $own = Barangay::where('name', 'Barangay 22')->first();
        $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $own->id]);
        $resident = User::factory()->create(['role' => User::ROLE_RESIDENT, 'barangay_id' => $own->id]);

        $old = AccountDeletionRequest::create(['user_id' => $resident->id, 'barangay_id' => $own->id, 'reason' => 'x', 'status' => AccountDeletionRequest::STATUS_PENDING]);
        $old->forceFill(['created_at' => now()->subDays(12)])->save();
        AccountDeletionRequest::create(['user_id' => $resident->id, 'barangay_id' => $own->id, 'reason' => 'y', 'status' => AccountDeletionRequest::STATUS_PENDING]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('attention', fn ($items) => collect($items)->pluck('oldest_days', 'key')->all() === [
                    'duplicates' => null,
                    'registrations' => null,
                    'documents' => null,
                    'concerns' => null,
                    'deletions' => 12,
                    'reactivations' => null,
                ])));
    }

    public function test_the_dashboard_shows_registrations_per_month_and_household_facts_for_its_own_barangay_only(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $own = Barangay::where('name', 'Barangay 22')->first();
        $other = Barangay::where('name', 'Barangay 23')->first();
        $bhw = User::factory()->create(['role' => User::ROLE_BHW, 'barangay_id' => $own->id]);

        $home = Household::factory()->create(['barangay_id' => $own->id, 'is_4ps_beneficiary' => true, 'zone_id' => null]);
        Household::factory()->create(['barangay_id' => $own->id, 'is_4ps_beneficiary' => false, 'zone_id' => BarangayZone::create(['barangay_id' => $own->id, 'zone_name' => 'Purok 1'])->id]);

        Resident::factory()->count(3)->create(['barangay_id' => $own->id, 'household_id' => $home->id, 'registered_at' => now()->startOfMonth()->addDay()]);
        Resident::factory()->create(['barangay_id' => $own->id, 'registered_at' => now()->startOfMonth()->subMonth()->addDays(3)]);
        Resident::factory()->count(5)->create(['barangay_id' => $other->id, 'registered_at' => now()->startOfMonth()->addDay()]);

        $this->actingAs($bhw)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->has('stats.registrations', 6)
                ->where('stats.registrations.5.count', 3)
                ->where('stats.registrations.4.count', 1)
                ->where('stats.registrations.0.count', 0)
                ->where('stats.registrations.5.label', now()->format('F Y'))
                ->where('stats.household_facts', ['average_size' => 1.5, 'fourps' => 1, 'no_purok' => 1])));
    }

    public function test_only_barangay_staff_get_the_needs_attention_list(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $barangay = Barangay::first();
        $agencyUser = User::factory()->create([
            'role' => User::ROLE_PARTNER_AGENCY,
            'agency_id' => PartnerAgency::first()->id,
            'barangay_id' => $barangay->id,
        ]);

        $this->actingAs($agencyUser)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('attention', []));
    }

    public function test_the_dashboard_splits_age_groups_by_sex_and_counts_residents_in_several_sectors(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $own = Barangay::where('name', 'Barangay 22')->first();
        $other = Barangay::where('name', 'Barangay 23')->first();
        $admin = User::factory()->create(['role' => User::ROLE_BARANGAY_ADMIN, 'barangay_id' => $own->id]);
        $senior = VulnerabilitySector::where('code', 'SENIOR')->first();
        $pwd = VulnerabilitySector::where('code', 'PWD')->first();

        $both = Resident::factory()->create(['barangay_id' => $own->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(70)->toDateString()]);
        $both->sectors()->attach([$senior->id, $pwd->id], ['verified_at' => now()]);
        $onlySenior = Resident::factory()->create(['barangay_id' => $own->id, 'sex' => 'female', 'date_of_birth' => now()->subYears(65)->toDateString()]);
        $onlySenior->sectors()->attach($senior->id, ['verified_at' => now()]);
        $elsewhere = Resident::factory()->create(['barangay_id' => $other->id, 'sex' => 'male', 'date_of_birth' => now()->subYears(70)->toDateString()]);
        $elsewhere->sectors()->attach([$senior->id, $pwd->id], ['verified_at' => now()]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('stats.compound.with_sector', 2)
                ->where('stats.compound.multi', 1)
                ->where('stats.compound.combos.0.count', 1)
                ->where('stats.age_distribution', fn ($brackets) => collect($brackets)->firstWhere('label', '60+') === ['label' => '60+', 'count' => 2, 'male' => 1, 'female' => 1])));
    }
}
