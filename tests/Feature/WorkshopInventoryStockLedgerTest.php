<?php

namespace Tests\Feature;

use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\PurchaseOrder;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkshopInventoryStockLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_part_creation_and_quick_stock_adjustments_log_movements_and_block_negative_stock(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $sku = 'TST-LEDGER-'.uniqid();

        $createResponse = $this->post('/inventory/spare-parts', [
            'name' => 'Synthetic Brake Fluid DOT4',
            'brand' => 'Brembo',
            'part_number' => $sku,
            'category' => 'Brakes',
            'unit_price' => 120.00,
            'cost_price' => 80.00,
            'stock' => 10,
            'min_stock' => 3,
        ]);

        $createResponse->assertSessionHas('success');

        $part = SparePart::where('part_number', $sku)->firstOrFail();
        $this->assertEquals(80.00, (float) $part->cost_price);
        $this->assertEquals(33.3, $part->profit_margin);

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'initial',
            'quantity_change' => 10,
            'stock_before' => 0,
            'stock_after' => 10,
            'performed_by' => $admin->id,
        ]);

        // Quick Add
        $this->post("/inventory/spare-parts/{$part->id}/adjust", [
            'action_type' => 'add',
            'quantity' => 5,
            'reason' => 'Supplier walk-in restock',
        ])->assertSessionHas('success');

        $this->assertEquals(15, $part->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'manual_add',
            'quantity_change' => 5,
            'stock_before' => 10,
            'stock_after' => 15,
            'reason' => 'Supplier walk-in restock',
        ]);

        // Quick Deduct
        $this->post("/inventory/spare-parts/{$part->id}/adjust", [
            'action_type' => 'deduct',
            'quantity' => 4,
            'reason' => 'Damaged seal write-off',
        ])->assertSessionHas('success');

        $this->assertEquals(11, $part->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'manual_deduct',
            'quantity_change' => -4,
            'stock_before' => 15,
            'stock_after' => 11,
            'reason' => 'Damaged seal write-off',
        ]);

        // Over-deduct blocked
        $this->post("/inventory/spare-parts/{$part->id}/adjust", [
            'action_type' => 'deduct',
            'quantity' => 99,
            'reason' => 'Should be rejected',
        ])->assertSessionHas('error');

        $this->assertEquals(11, $part->fresh()->stock);

        // Stocktake Set
        $this->post("/inventory/spare-parts/{$part->id}/adjust", [
            'action_type' => 'set',
            'quantity' => 8,
            'reason' => 'Monthly physical count',
        ])->assertSessionHas('success');

        $this->assertEquals(8, $part->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'stocktake',
            'quantity_change' => -3,
            'stock_before' => 11,
            'stock_after' => 8,
            'reason' => 'Monthly physical count',
        ]);
    }

    public function test_job_card_part_usage_and_return_automatically_log_stock_movements(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $jobCard = JobCard::where('current_stage', '!=', 'completed')->firstOrFail();
        $part = SparePart::where('stock', '>', 5)->firstOrFail();
        $initialStock = (int) $part->stock;

        $this->post("/admin/job-cards/{$jobCard->id}/parts", [
            'spare_part_id' => $part->id,
            'quantity' => 2,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'job_card_use',
            'quantity_change' => -2,
            'stock_before' => $initialStock,
            'stock_after' => $initialStock - 2,
            'reference_type' => 'job_card',
            'reference_id' => $jobCard->id,
        ]);

        $jobCardPart = JobCardPart::where('job_card_id', $jobCard->id)
            ->where('spare_part_id', $part->id)
            ->latest('id')
            ->firstOrFail();

        $this->delete("/admin/job-cards/{$jobCard->id}/parts/{$jobCardPart->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'job_card_return',
            'quantity_change' => 2,
            'stock_before' => $initialStock - 2,
            'stock_after' => $initialStock,
            'reference_type' => 'job_card',
            'reference_id' => $jobCard->id,
        ]);
    }

    public function test_po_receive_logs_stock_movement_updates_cost_price_and_blocks_double_receive(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $part = SparePart::create([
            'name' => 'Iridium Spark Plug Set',
            'brand' => 'NGK',
            'part_number' => 'TST-PO-'.uniqid(),
            'category' => 'Engine',
            'unit_price' => 100.00,
            'cost_price' => 50.00,
            'stock' => 4,
            'min_stock' => 5,
        ]);

        $supplier = Supplier::first();

        $po = PurchaseOrder::create([
            'supplier_id' => $supplier?->id,
            'spare_part_id' => $part->id,
            'quantity' => 6,
            'unit_cost' => 62.50,
            'status' => 'ordered',
            'ordered_at' => now(),
            'created_by' => $admin->id,
        ]);

        $this->patch("/admin/purchase-orders/{$po->id}/receive")
            ->assertSessionHas('success');

        $part->refresh();
        $po->refresh();

        $this->assertEquals('received', $po->status);
        $this->assertEquals(10, $part->stock);
        $this->assertEquals(62.50, (float) $part->cost_price);

        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $part->id,
            'type' => 'po_receive',
            'quantity_change' => 6,
            'stock_before' => 4,
            'stock_after' => 10,
            'unit_cost' => 62.50,
            'reference_type' => 'purchase_order',
            'reference_id' => $po->id,
        ]);

        // Double receive must be blocked
        $this->patch("/admin/purchase-orders/{$po->id}/receive")
            ->assertSessionHas('error');

        $this->assertEquals(10, $part->fresh()->stock);
        $this->assertEquals(
            1,
            StockMovement::where('reference_type', 'purchase_order')
                ->where('reference_id', $po->id)
                ->where('type', 'po_receive')
                ->count()
        );
    }

    public function test_inventory_filters_and_stock_ledger_enforce_workshop_rbac(): void
    {
        $lowPart = SparePart::create([
            'name' => 'Test Filter Cartridge',
            'brand' => 'Denso',
            'part_number' => 'TST-RBAC-'.uniqid(),
            'category' => 'Filters',
            'unit_price' => 45.00,
            'cost_price' => 25.00,
            'stock' => 1,
            'min_stock' => 5,
        ]);

        StockMovement::log($lowPart, 'initial', 1, 0, 1, 25.00, null, null, 'RBAC filter seed');

        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin)
            ->get('/admin/spare-parts?category=Filters&status=low')
            ->assertStatus(200)
            ->assertSee($lowPart->part_number);

        $this->actingAs($admin)
            ->get('/inventory/movements?spare_part_id='.$lowPart->id)
            ->assertStatus(200)
            ->assertSee('RBAC filter seed');

        $coordinator = User::where('role', 'coordinator')->firstOrFail();
        $this->actingAs($coordinator)
            ->get('/coordinator/inventory')
            ->assertStatus(200);
        $this->actingAs($coordinator)
            ->get('/inventory/movements')
            ->assertStatus(200);

        $plainStaff = User::create([
            'name' => 'Plain Technician',
            'email' => 'plain.tech.'.uniqid().'@teraju.test',
            'password' => Hash::make('password123'),
            'role' => 'staff',
            'permissions' => [],
        ]);

        $this->actingAs($plainStaff)
            ->get('/staff/inventory')
            ->assertStatus(200);
        $this->actingAs($plainStaff)
            ->get('/inventory/movements')
            ->assertStatus(200);
        $this->actingAs($plainStaff)
            ->post("/inventory/spare-parts/{$lowPart->id}/adjust", [
                'action_type' => 'add',
                'quantity' => 5,
                'reason' => 'Unauthorized',
            ])
            ->assertStatus(403);

        $individual = User::where('role', 'individual')->firstOrFail();
        $this->actingAs($individual)
            ->get('/inventory/movements')
            ->assertStatus(403);
        $this->actingAs($individual)
            ->post("/inventory/spare-parts/{$lowPart->id}/adjust", [
                'action_type' => 'add',
                'quantity' => 5,
                'reason' => 'Unauthorized',
            ])
            ->assertStatus(403);
    }
}
