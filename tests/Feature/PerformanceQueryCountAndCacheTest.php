<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobCard;
use App\Models\JobType;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerformanceQueryCountAndCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_job_cards_index_has_bounded_query_count(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($admin)->get('/admin/job-cards');

        $response->assertStatus(200);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(15, count($queries), 'Job cards index exceeded query budget.');
    }

    public function test_coordinator_job_cards_has_bounded_query_count(): void
    {
        $coordinator = User::where('role', 'coordinator')->first() ?? User::factory()->create(['role' => 'coordinator']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($coordinator)->get('/coordinator/job-cards');

        $response->assertStatus(200);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(15, count($queries), 'Coordinator job cards exceeded query budget.');
    }

    public function test_admin_dashboard_warm_cache_has_bounded_query_count(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);

        // Prime the cache
        $this->actingAs($admin)->get('/admin/dashboard')->assertStatus(200);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertStatus(200);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(30, count($queries), 'Admin dashboard exceeded warm-cache query budget.');
    }

    public function test_corporate_trip_logs_has_bounded_query_count(): void
    {
        $corporate = User::where('role', 'corporate')->whereNotNull('company_id')->first();
        if (! $corporate) {
            $company = Company::factory()->create();
            $corporate = User::factory()->create(['role' => 'corporate', 'company_id' => $company->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($corporate)->get('/client/trip-logs');

        $response->assertStatus(200);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(15, count($queries), 'Corporate trip logs exceeded query budget.');
    }

    public function test_admin_vehicles_index_has_bounded_query_count(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($admin)->get('/admin/vehicles');

        $response->assertStatus(200);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(10, count($queries), 'Admin vehicles list exceeded query budget.');
    }

    public function test_cache_invalidation_when_job_card_stage_changes(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
        $jobCard = JobCard::where('current_stage', 'quality_check')->first() ?? JobCard::factory()->create(['current_stage' => 'quality_check']);

        Cache::put('admin_demand_forecast_and_savings_60', ['cached' => true], 1800);
        $this->assertTrue(Cache::has('admin_demand_forecast_and_savings_60'));

        $response = $this->actingAs($admin)->patch("/admin/job-cards/{$jobCard->id}/stage", [
            'current_stage' => 'completed',
        ]);

        $response->assertStatus(302);
        $this->assertFalse(Cache::has('admin_demand_forecast_and_savings_60'), 'Cache was not invalidated upon job card completion.');
    }

    public function test_corporate_tenant_isolation_prevents_cross_tenant_data_leakage(): void
    {
        $companyA = Company::factory()->create(['name' => 'Company Alpha']);
        $companyB = Company::factory()->create(['name' => 'Company Beta']);

        $userA = User::factory()->create(['role' => 'corporate', 'company_id' => $companyA->id]);
        $userB = User::factory()->create(['role' => 'corporate', 'company_id' => $companyB->id]);

        $vehicleB = Vehicle::factory()->create(['user_id' => $userB->id]);

        // User A cannot view User B's vehicle
        $this->actingAs($userA)
            ->get("/client/vehicles/{$vehicleB->id}")
            ->assertStatus(403);

        // User A cannot see User B's company data
        $response = $this->actingAs($userA)->get('/client/company');
        $response->assertStatus(200);
        $response->assertSee('Company Alpha');
        $response->assertDontSee('Company Beta');
    }

    public function test_role_dashboards_have_bounded_query_counts(): void
    {
        // Admin cold-cache dashboard (includes batched maintenance prediction runAll + forecast)
        Cache::flush();
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get('/admin/dashboard')->assertStatus(200);
        $this->assertLessThanOrEqual(75, count(DB::getQueryLog()), 'Admin cold-cache dashboard exceeded query budget.');

        // Coordinator dashboard
        $coordinator = User::where('role', 'coordinator')->first() ?? User::factory()->create(['role' => 'coordinator']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($coordinator)->get('/coordinator/dashboard')->assertStatus(200);
        $this->assertLessThanOrEqual(22, count(DB::getQueryLog()), 'Coordinator dashboard exceeded query budget.');

        // Staff dashboard
        $staff = User::where('role', 'staff')->first() ?? User::factory()->create(['role' => 'staff']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($staff)->get('/staff/dashboard')->assertStatus(200);
        $this->assertLessThanOrEqual(16, count(DB::getQueryLog()), 'Staff dashboard exceeded query budget.');

        // Corporate client dashboard
        $corporate = User::where('role', 'corporate')->whereNotNull('company_id')->first();
        if (! $corporate) {
            $company = Company::factory()->create();
            $corporate = User::factory()->create(['role' => 'corporate', 'company_id' => $company->id]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($corporate)->get('/client/dashboard')->assertStatus(200);
        $this->assertLessThanOrEqual(28, count(DB::getQueryLog()), 'Corporate dashboard exceeded query budget.');

        // Individual customer dashboard
        $customer = User::where('role', 'individual')->first() ?? User::factory()->create(['role' => 'individual']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($customer)->get('/customer/dashboard')->assertStatus(200);
        $this->assertLessThanOrEqual(24, count(DB::getQueryLog()), 'Customer dashboard exceeded query budget.');
    }

    public function test_heavy_index_and_researcher_pages_have_bounded_query_counts(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);

        $budgets = [
            '/admin/appointments' => 22,
            '/admin/spare-parts' => 16,
            '/admin/maintenance' => 20,
            '/admin/researcher-panel' => 22,
        ];

        foreach ($budgets as $uri => $limit) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($admin)->get($uri)->assertStatus(200);
            $count = count(DB::getQueryLog());
            $this->assertLessThanOrEqual($limit, $count, "{$uri} exceeded query budget ({$count} > {$limit}).");
        }
    }

    public function test_job_type_static_cache_hits_and_clears_on_save_and_delete(): void
    {
        Cache::forget('job_types.all');

        $first = JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));

        $created = JobType::create([
            'name' => 'Test Timing Belt Service',
            'category' => 'Engine',
            'estimated_minutes' => 90,
            'base_price' => 250.00,
        ]);
        $this->assertFalse(Cache::has('job_types.all'), 'JobType::saved must invalidate static cache.');

        $reloaded = JobType::cachedAll();
        $this->assertGreaterThan($first->count(), $reloaded->count());
        $this->assertTrue(Cache::has('job_types.all'));

        $created->delete();
        $this->assertFalse(Cache::has('job_types.all'), 'JobType::deleted must invalidate static cache.');
    }

    public function test_spare_part_stock_is_never_cached_and_reflects_live_updates(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
        $part = SparePart::first();
        if (! $part) {
            $part = SparePart::create([
                'name' => 'Live Stock Filter',
                'part_number' => 'LIVE-FLT-001',
                'category' => 'Filters',
                'unit_price' => 25.00,
                'stock' => 10,
                'min_stock' => 2,
            ]);
        }

        $this->actingAs($admin)->get('/admin/spare-parts?search='.urlencode($part->part_number))
            ->assertStatus(200)
            ->assertSee((string) $part->stock);

        $newStock = $part->stock + 7;
        $part->update(['stock' => $newStock]);

        $this->actingAs($admin)->get('/admin/spare-parts?search='.urlencode($part->part_number))
            ->assertStatus(200)
            ->assertSee((string) $newStock);
    }
}
