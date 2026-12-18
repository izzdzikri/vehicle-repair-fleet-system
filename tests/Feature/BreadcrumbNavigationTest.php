<?php

namespace Tests\Feature;

use App\Models\JobCard;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BreadcrumbNavigationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_appointments_renders_file_explorer_breadcrumb_from_source_without_broken_admin_link(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin/appointments');

        $response->assertStatus(200);
        $response->assertSee('aria-label="Breadcrumb"', false);
        $response->assertSee('href="/admin/dashboard"', false);
        $response->assertSee('Admin');
        $response->assertSee('Front Desk');
        $response->assertSee('Appointments');
        $response->assertDontSee('href="/admin"', false);
    }

    public function test_nested_pages_include_record_ids_and_valid_parent_links(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $jobCard = JobCard::firstOrFail();

        $queueResponse = $this->actingAs($admin)->get('/admin/appointments/queue');
        $queueResponse->assertStatus(200);
        $queueResponse->assertSee('Admin');
        $queueResponse->assertSee('Front Desk');
        $queueResponse->assertSee('href="/admin/appointments"', false);
        $queueResponse->assertSeeText("Today's Queue");

        $jobResponse = $this->actingAs($admin)->get("/admin/job-cards/{$jobCard->id}");
        $jobResponse->assertStatus(200);
        $jobResponse->assertSee('Admin');
        $jobResponse->assertSee('Workshop');
        $jobResponse->assertSee('href="/admin/job-cards"', false);
        $jobResponse->assertSee("#{$jobCard->id}");
    }

    public function test_shared_inventory_ledger_breadcrumb_adapts_source_by_role(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $staff = User::where('role', 'staff')->firstOrFail();
        $coordinator = User::where('role', 'coordinator')->firstOrFail();

        $adminResp = $this->actingAs($admin)->get('/inventory/movements');
        $adminResp->assertStatus(200);
        $adminResp->assertSee('href="/admin/dashboard"', false);
        $adminResp->assertSee('Inventory');
        $adminResp->assertSee('href="/admin/spare-parts"', false);
        $adminResp->assertSee('Stock Ledger');

        $staffResp = $this->actingAs($staff)->get('/inventory/movements');
        $staffResp->assertStatus(200);
        $staffResp->assertSee('href="/staff/dashboard"', false);
        $staffResp->assertSee('Workshop');
        $staffResp->assertSee('href="/staff/inventory"', false);
        $staffResp->assertSee('Stock Ledger');

        $coordResp = $this->actingAs($coordinator)->get('/inventory/movements');
        $coordResp->assertStatus(200);
        $coordResp->assertSee('href="/coordinator/dashboard"', false);
        $coordResp->assertSee('Inventory');
        $coordResp->assertSee('href="/coordinator/inventory"', false);
        $coordResp->assertSee('Stock Ledger');
    }

    public function test_staff_queue_breadcrumb_omits_nonexistent_appointments_link(): void
    {
        $staff = User::where('role', 'staff')->firstOrFail();

        $response = $this->actingAs($staff)->get('/staff/appointments/queue');

        $response->assertStatus(200);
        $response->assertSee('href="/staff/dashboard"', false);
        $response->assertSee('Front Desk');
        $response->assertSeeText("Today's Queue");
        $response->assertDontSee('href="/staff/appointments"', false);
        $response->assertDontSee('href="/staff"', false);
    }
}
