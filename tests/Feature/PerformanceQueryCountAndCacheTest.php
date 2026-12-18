<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\JobType;
use App\Models\ServiceHistory;
use App\Models\SparePart;
use App\Models\TripLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenancePredictionService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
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

    public function test_maintenance_prediction_service_is_not_singleton_and_does_not_leak_state_across_calls(): void
    {
        $this->assertFalse(
            app()->isShared(MaintenancePredictionService::class),
            'MaintenancePredictionService must be resolved per call/request, not bound as a singleton.'
        );

        $staff = User::where('role', 'staff')->first() ?? User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $jobType = JobType::whereNotNull('interval_km')->first();
        $owner = User::factory()->create(['role' => 'individual', 'status' => 'active']);

        $vehicleA = Vehicle::create([
            'user_id' => $owner->id,
            'plate_number' => 'ST-AAA-101',
            'brand' => 'Toyota',
            'model' => 'Vios',
            'year' => 2021,
            'mileage' => 50000,
        ]);
        $vehicleB = Vehicle::create([
            'user_id' => $owner->id,
            'plate_number' => 'ST-BBB-202',
            'brand' => 'Honda',
            'model' => 'City',
            'year' => 2022,
            'mileage' => 30000,
        ]);

        // Seed 2 historical services for Vehicle A so evaluate() scores it
        foreach (['2026-01-10', '2026-06-10'] as $date) {
            $apt = Appointment::create([
                'user_id' => $owner->id,
                'vehicle_id' => $vehicleA->id,
                'date' => $date,
                'time' => '09:00:00',
                'service_type' => $jobType->name,
                'status' => 'completed',
            ]);
            $jc = JobCard::create([
                'appointment_id' => $apt->id,
                'vehicle_id' => $vehicleA->id,
                'staff_id' => $staff->id,
                'job_type_id' => $jobType->id,
                'current_stage' => 'completed',
                'completed_at' => $date.' 12:00:00',
            ]);
            ServiceHistory::create([
                'vehicle_id' => $vehicleA->id,
                'job_card_id' => $jc->id,
                'service_date' => $date,
                'description' => $jobType->name,
                'cost' => $jobType->base_price,
            ]);
        }

        $shared = app(MaintenancePredictionService::class);
        $eval1Shared = $shared->evaluate();
        $eval1Fresh = (new MaintenancePredictionService())->evaluate();
        $this->assertSame($eval1Fresh, $eval1Shared);

        // Mutate Vehicle B (services + high trip logs) after evaluate() on the same instance
        foreach (['2026-02-01', '2026-07-01'] as $date) {
            $apt = Appointment::create([
                'user_id' => $owner->id,
                'vehicle_id' => $vehicleB->id,
                'date' => $date,
                'time' => '10:00:00',
                'service_type' => $jobType->name,
                'status' => 'completed',
            ]);
            $jc = JobCard::create([
                'appointment_id' => $apt->id,
                'vehicle_id' => $vehicleB->id,
                'staff_id' => $staff->id,
                'job_type_id' => $jobType->id,
                'current_stage' => 'completed',
                'completed_at' => $date.' 14:00:00',
            ]);
            ServiceHistory::create([
                'vehicle_id' => $vehicleB->id,
                'job_card_id' => $jc->id,
                'service_date' => $date,
                'description' => $jobType->name,
                'cost' => $jobType->base_price,
            ]);
        }
        TripLog::create(['vehicle_id' => $vehicleB->id, 'trip_date' => '2026-11-20', 'distance_km' => 110, 'terrain_type' => 'highway']);
        TripLog::create(['vehicle_id' => $vehicleB->id, 'trip_date' => '2026-11-28', 'distance_km' => 130, 'terrain_type' => 'highway']);

        // Run runAll(), then evaluate() again for Vehicle A & B on the SAME instance and compare vs fresh instance
        $shared->runAll();
        $eval2Shared = $shared->evaluate();
        $eval2Fresh = (new MaintenancePredictionService())->evaluate();
        $this->assertSame($eval2Fresh, $eval2Shared);
        $this->assertGreaterThan($eval1Shared['pairs'], $eval2Shared['pairs']);

        // Confirm TripLog additions after runAll() are not shadowed by stale preloaded trips
        TripLog::create(['vehicle_id' => $vehicleA->id, 'trip_date' => '2026-11-01', 'distance_km' => 140, 'terrain_type' => 'urban']);
        TripLog::create(['vehicle_id' => $vehicleA->id, 'trip_date' => '2026-11-10', 'distance_km' => 150, 'terrain_type' => 'urban']);
        $this->assertSame(
            (new MaintenancePredictionService())->getUsageStats($vehicleA)['daily_km'],
            $shared->getUsageStats($vehicleA)['daily_km']
        );
        $this->assertSame(
            (new MaintenancePredictionService())->getVehicleTelemetry($vehicleB)['health_score'],
            $shared->getVehicleTelemetry($vehicleB)['health_score']
        );
    }

    public function test_job_type_cache_invalidates_via_admin_update_delete_and_reseed_command(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin', 'status' => 'active']);

        // Prime cache and create JobType via model (triggers saved event)
        JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));

        $jt = JobType::create([
            'name' => 'Phase 8 Cache Check Service',
            'category' => 'Engine',
            'estimated_minutes' => 60,
            'base_price' => 120.00,
        ]);
        $this->assertFalse(Cache::has('job_types.all'));

        // Update via controller clears cache
        JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));
        $this->actingAs($admin)->put(route('pricing.job-types.update', $jt), [
            'name' => 'Phase 8 Cache Check Service',
            'category' => 'Engine',
            'estimated_minutes' => 75,
            'base_price' => 135.00,
        ])->assertStatus(302);
        $this->assertFalse(Cache::has('job_types.all'));

        // Delete via controller clears cache
        JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));
        $this->actingAs($admin)->delete(route('pricing.job-types.destroy', $jt))->assertStatus(302);
        $this->assertFalse(Cache::has('job_types.all'));

        // ReseedCommand also clears job_types.all (substitute no-op DatabaseSeeder so DatabaseTransactions stays intact)
        JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));
        $this->app->instance('Database\\Seeders\\DatabaseSeeder', new class extends Seeder
        {
            public function run(): void {}
        });
        Artisan::call('app:reseed', ['--force' => true]);
        $this->assertFalse(Cache::has('job_types.all'), 'ReseedCommand must clear job_types.all cache.');
    }

    public function test_demand_forecast_and_savings_preserve_supplier_and_tie_break_deterministically(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0));

        try {
            $staff = User::where('role', 'staff')->first() ?? User::factory()->create(['role' => 'staff', 'status' => 'active']);
            $owner = User::factory()->create(['role' => 'individual', 'status' => 'active']);
            $jobType = JobType::create([
                'name' => 'Custom Precision Tune',
                'category' => 'Engine',
                'estimated_minutes' => 60,
                'base_price' => 150.00,
                'interval_km' => 10000,
                'interval_months' => 6,
            ]);

            $partA = SparePart::create([
                'name' => 'Spark Plug Iridium A',
                'brand' => 'NGK',
                'part_number' => 'TIE-A-001',
                'category' => 'Ignition',
                'unit_price' => 45.00,
                'stock' => 2,
                'min_stock' => 5,
                'supplier_name' => 'Kluang Auto Supply Sdn Bhd',
                'supplier_contact' => '07-771 8888',
            ]);
            $partB = SparePart::create([
                'name' => 'Spark Plug Iridium B',
                'brand' => 'Denso',
                'part_number' => 'TIE-B-002',
                'category' => 'Ignition',
                'unit_price' => 46.00,
                'stock' => 2,
                'min_stock' => 5,
                'supplier_name' => 'Johor Racing Distributors',
                'supplier_contact' => '07-222 9999',
            ]);
            $partC = SparePart::create([
                'name' => 'Spark Plug Iridium C',
                'brand' => 'Bosch',
                'part_number' => 'TIE-C-003',
                'category' => 'Ignition',
                'unit_price' => 47.00,
                'stock' => 2,
                'min_stock' => 5,
                'supplier_name' => 'Malacca Parts Hub',
            ]);

            $vehicle = Vehicle::create([
                'user_id' => $owner->id,
                'plate_number' => 'TIE-9901',
                'brand' => 'Proton',
                'model' => 'X70',
                'year' => 2022,
                'mileage' => 40000,
            ]);

            // Create 1 historical service ~5.5 months ago so it falls within the 60-day forecast horizon,
            // and record equal usage counts (3-way tie = 2 each) for partA, partB, and partC.
            foreach ([0, 1] as $idx) {
                $apt = Appointment::create([
                    'user_id' => $owner->id,
                    'vehicle_id' => $vehicle->id,
                    'date' => Carbon::now()->subDays(165 + $idx)->toDateString(),
                    'time' => '09:00:00',
                    'service_type' => $jobType->name,
                    'status' => 'completed',
                ]);
                $jc = JobCard::create([
                    'appointment_id' => $apt->id,
                    'vehicle_id' => $vehicle->id,
                    'staff_id' => $staff->id,
                    'job_type_id' => $jobType->id,
                    'current_stage' => 'completed',
                    'completed_at' => Carbon::now()->subDays(165 + $idx),
                ]);
                if ($idx === 0) {
                    ServiceHistory::create([
                        'vehicle_id' => $vehicle->id,
                        'job_card_id' => $jc->id,
                        'service_date' => Carbon::now()->subDays(165)->toDateString(),
                        'description' => $jobType->name,
                        'cost' => $jobType->base_price,
                    ]);
                }
                foreach ([$partC, $partB, $partA] as $p) {
                    JobCardPart::create([
                        'job_card_id' => $jc->id,
                        'spare_part_id' => $p->id,
                        'quantity' => 1,
                        'unit_price' => $p->unit_price,
                    ]);
                }
            }

            $svc = new MaintenancePredictionService();
            $forecast1 = $svc->getDemandForecast(60);
            $forecast2 = (new MaintenancePredictionService())->getDemandForecast(60);

            $ids1 = collect($forecast1['parts_demand'])->pluck('part.id')->all();
            $ids2 = collect($forecast2['parts_demand'])->pluck('part.id')->all();
            $this->assertSame($ids1, $ids2, '3-way tie must select identical parts deterministically across calls.');
            $this->assertContains($partA->id, $ids1);
            $this->assertContains($partB->id, $ids1);
            $this->assertNotContains($partC->id, $ids1);

            $savings = $svc->getOffSeasonSavingsAnalysis($forecast1);
            $entryA = collect($savings['analyzed_parts'])->first(fn ($x) => $x['part']->id === $partA->id);
            $this->assertNotNull($entryA);
            $this->assertSame('Kluang Auto Supply Sdn Bhd', $entryA['supplier_name']);
            $this->assertSame('NGK', $entryA['part']->brand);
            $this->assertSame('07-771 8888', $entryA['part']->supplier_contact);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_job_type_cached_intervals_preserves_id_order_without_changing_cached_all_order(): void
    {
        Cache::forget('job_types.all');

        $all = JobType::cachedAll();
        $intervals = JobType::cachedIntervals();

        $expectedAllIds = JobType::orderBy('category')->orderBy('name')->pluck('id')->all();
        $expectedIntervalIds = JobType::where(function ($q) {
            $q->whereNotNull('interval_km')->orWhereNotNull('interval_months');
        })->orderBy('id')->pluck('id')->all();

        $this->assertSame($expectedAllIds, $all->pluck('id')->all());
        $this->assertSame($expectedIntervalIds, $intervals->pluck('id')->all());
    }

    public function test_admin_can_create_job_type_and_company_with_validation_and_cache_invalidation(): void
    {
        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin', 'status' => 'active']);

        // Prime cache
        JobType::cachedAll();
        $this->assertTrue(Cache::has('job_types.all'));

        // Validation failure leaves DB and cache untouched
        $this->actingAs($admin)->post(route('pricing.job-types.store'), [
            'name' => '',
            'category' => 'Engine',
            'estimated_minutes' => 2,
            'base_price' => -5,
        ])->assertSessionHasErrors(['name', 'estimated_minutes', 'base_price']);
        $this->assertTrue(Cache::has('job_types.all'));

        // Valid create succeeds and clears JobType static cache
        $this->actingAs($admin)->post(route('pricing.job-types.store'), [
            'name' => 'Phase 9 Timing Check',
            'category' => 'Engine',
            'estimated_minutes' => 45,
            'base_price' => 95.00,
            'description' => 'Valve & belt timing check',
            'interval_km' => 30000,
            'interval_months' => 12,
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertFalse(Cache::has('job_types.all'));
        $this->assertDatabaseHas('job_types', [
            'name' => 'Phase 9 Timing Check',
            'category' => 'Engine',
            'base_price' => 95.00,
        ]);

        // Valid company creation also works (fixed plain Request::validated bug)
        $this->actingAs($admin)->post('/admin/companies', [
            'name' => 'Phase 9 Logistics Sdn Bhd',
            'registration_no' => 'P9-2026-01',
        ])->assertStatus(302)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('companies', ['name' => 'Phase 9 Logistics Sdn Bhd']);
    }
}
