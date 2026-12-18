<?php

namespace Tests\Feature;

use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\LabourCharge;
use App\Models\ServicePackage;
use App\Models\ServicePackageItem;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ServicePackageBundleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_crud_service_packages_and_plain_staff_is_blocked(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $part1 = SparePart::where('stock', '>', 2)->firstOrFail();
        $part2 = SparePart::where('id', '!=', $part1->id)->firstOrFail();

        $this->actingAs($admin)
            ->get('/pricing/service-packages')
            ->assertStatus(200);

        $pkgName = 'Minor 10k Service Bundle '.uniqid();
        $this->actingAs($admin)
            ->post('/pricing/service-packages', [
                'name' => $pkgName,
                'category' => 'Periodic Service',
                'description' => 'Engine oil + oil filter',
                'labour_description' => 'Periodic inspection labour',
                'labour_charge' => 65.00,
                'items' => [
                    ['spare_part_id' => $part1->id, 'quantity' => 1],
                    ['spare_part_id' => $part2->id, 'quantity' => 2],
                ],
            ])
            ->assertSessionHas('success');

        $package = ServicePackage::where('name', $pkgName)->firstOrFail();
        $this->assertTrue($package->is_active);
        $this->assertEquals(2, $package->items()->count());

        // Update items
        $this->actingAs($admin)
            ->put("/pricing/service-packages/{$package->id}", [
                'name' => $pkgName.' Updated',
                'category' => 'Periodic Service',
                'labour_description' => 'Updated labour',
                'labour_charge' => 75.00,
                'items' => [
                    ['spare_part_id' => $part1->id, 'quantity' => 3],
                ],
            ])
            ->assertSessionHas('success');

        $package->refresh();
        $this->assertEquals($pkgName.' Updated', $package->name);
        $this->assertEquals(1, $package->items()->count());
        $this->assertEquals(3, $package->items()->first()->quantity);

        // Toggle active state
        $this->actingAs($admin)
            ->patch("/pricing/service-packages/{$package->id}/toggle")
            ->assertSessionHas('success');
        $this->assertFalse($package->fresh()->is_active);

        // Plain staff without pricing.manage permission gets 403
        $plainStaff = User::create([
            'name' => 'No Pricing Tech',
            'email' => 'nopricing.'.uniqid().'@teraju.test',
            'password' => Hash::make('password123'),
            'role' => 'staff',
            'permissions' => [],
        ]);

        $this->actingAs($plainStaff)
            ->get('/pricing/service-packages')
            ->assertStatus(403);

        $this->actingAs($plainStaff)
            ->post('/pricing/service-packages', ['name' => 'Forbidden', 'category' => 'General'])
            ->assertStatus(403);

        // Delete package
        $this->actingAs($admin)
            ->delete("/pricing/service-packages/{$package->id}")
            ->assertSessionHas('success');
        $this->assertNull(ServicePackage::find($package->id));
    }

    public function test_applying_service_package_atomically_adds_parts_labour_cost_snapshot_and_stock_movements(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $jobCard = JobCard::where('current_stage', '!=', 'completed')->firstOrFail();
        $initialTotal = (float) $jobCard->total_cost;

        $partA = SparePart::create([
            'name' => 'Pkg Engine Oil 4L',
            'brand' => 'Petronas',
            'part_number' => 'TST-PKGA-'.uniqid(),
            'category' => 'Lubricants',
            'unit_price' => 140.00,
            'cost_price' => 95.00,
            'stock' => 12,
            'min_stock' => 2,
        ]);

        $partB = SparePart::create([
            'name' => 'Pkg Oil Filter',
            'brand' => 'Denso',
            'part_number' => 'TST-PKGB-'.uniqid(),
            'category' => 'Filters',
            'unit_price' => 30.00,
            'cost_price' => 15.00,
            'stock' => 20,
            'min_stock' => 3,
        ]);

        $package = ServicePackage::create([
            'name' => 'Oil & Filter Bundle',
            'category' => 'Periodic Service',
            'labour_description' => 'Service Oil Change Labour',
            'labour_charge' => 80.00,
            'is_active' => true,
        ]);

        ServicePackageItem::create([
            'service_package_id' => $package->id,
            'spare_part_id' => $partA->id,
            'quantity' => 1,
        ]);
        ServicePackageItem::create([
            'service_package_id' => $package->id,
            'spare_part_id' => $partB->id,
            'quantity' => 2,
        ]);

        $this->post("/admin/job-cards/{$jobCard->id}/apply-package", [
            'service_package_id' => $package->id,
        ])->assertSessionHas('success');

        $this->assertEquals(11, $partA->fresh()->stock);
        $this->assertEquals(18, $partB->fresh()->stock);

        $lineA = JobCardPart::where('job_card_id', $jobCard->id)->where('spare_part_id', $partA->id)->firstOrFail();
        $lineB = JobCardPart::where('job_card_id', $jobCard->id)->where('spare_part_id', $partB->id)->firstOrFail();
        $this->assertEquals(95.00, (float) $lineA->unit_cost);
        $this->assertEquals(15.00, (float) $lineB->unit_cost);
        $this->assertEquals(2, $lineB->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $partA->id,
            'type' => 'job_card_use',
            'quantity_change' => -1,
            'stock_before' => 12,
            'stock_after' => 11,
            'reference_type' => 'job_card',
            'reference_id' => $jobCard->id,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $partB->id,
            'type' => 'job_card_use',
            'quantity_change' => -2,
            'stock_before' => 20,
            'stock_after' => 18,
            'reference_type' => 'job_card',
            'reference_id' => $jobCard->id,
        ]);

        $this->assertDatabaseHas('labour_charges', [
            'job_card_id' => $jobCard->id,
            'description' => 'Service Oil Change Labour',
            'charge' => 80.00,
        ]);

        // Expected increase: (1 * 140) + (2 * 30) + 80 = 280.00
        $this->assertEquals($initialTotal + 280.00, (float) $jobCard->fresh()->total_cost);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'job_card.package_applied',
            'subject_id' => $jobCard->id,
        ]);
    }

    public function test_applying_package_rolls_back_entirely_if_any_part_lacks_stock(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $jobCard = JobCard::where('current_stage', '!=', 'completed')->firstOrFail();
        $initialPartsCount = $jobCard->parts()->count();
        $initialLabourCount = $jobCard->labourCharges()->count();

        $partOk = SparePart::create([
            'name' => 'Rollback Safe Fluid',
            'brand' => 'Bosch',
            'part_number' => 'TST-RBK1-'.uniqid(),
            'category' => 'Brakes',
            'unit_price' => 60.00,
            'cost_price' => 30.00,
            'stock' => 10,
            'min_stock' => 2,
        ]);

        $partShort = SparePart::create([
            'name' => 'Short Brake Pad Set',
            'brand' => 'Brembo',
            'part_number' => 'TST-RBK2-'.uniqid(),
            'category' => 'Brakes',
            'unit_price' => 200.00,
            'cost_price' => 120.00,
            'stock' => 1,
            'min_stock' => 2,
        ]);

        $package = ServicePackage::create([
            'name' => 'Brake Overhaul Kit',
            'category' => 'Brakes',
            'labour_description' => 'Brake Overhaul Labour',
            'labour_charge' => 120.00,
            'is_active' => true,
        ]);

        ServicePackageItem::create([
            'service_package_id' => $package->id,
            'spare_part_id' => $partOk->id,
            'quantity' => 2,
        ]);
        ServicePackageItem::create([
            'service_package_id' => $package->id,
            'spare_part_id' => $partShort->id,
            'quantity' => 5,
        ]);

        $this->post("/admin/job-cards/{$jobCard->id}/apply-package", [
            'service_package_id' => $package->id,
        ])->assertSessionHas('error');

        // Zero partial deduction or orphaned lines
        $this->assertEquals(10, $partOk->fresh()->stock);
        $this->assertEquals(1, $partShort->fresh()->stock);
        $this->assertEquals($initialPartsCount, $jobCard->parts()->count());
        $this->assertEquals($initialLabourCount, $jobCard->labourCharges()->count());
        $this->assertEquals(0, StockMovement::where('spare_part_id', $partOk->id)->count());
    }

    public function test_inactive_package_or_completed_job_card_is_rejected(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $inactivePkg = ServicePackage::create([
            'name' => 'Archived Package',
            'category' => 'General',
            'labour_charge' => 50.00,
            'is_active' => false,
        ]);

        $openJob = JobCard::where('current_stage', '!=', 'completed')->firstOrFail();
        $this->post("/admin/job-cards/{$openJob->id}/apply-package", [
            'service_package_id' => $inactivePkg->id,
        ])->assertSessionHas('error');

        $completedJob = JobCard::where('current_stage', 'completed')->firstOrFail();
        $activePkg = ServicePackage::create([
            'name' => 'Active Inspection',
            'category' => 'General',
            'labour_charge' => 50.00,
            'is_active' => true,
        ]);

        $this->post("/admin/job-cards/{$completedJob->id}/apply-package", [
            'service_package_id' => $activePkg->id,
        ])->assertSessionHas('error');
    }
}
