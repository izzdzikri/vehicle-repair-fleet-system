<?php

namespace Tests\Feature;

use App\Models\AccountRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PicLimitRaceGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    }

    protected function makeCompany(string $suffix): Company
    {
        return Company::create([
            'name' => "Test Logistics {$suffix} Sdn Bhd",
            'registration_no' => "REG-{$suffix}",
            'email' => "ops-{$suffix}@example.com",
            'status' => 'active',
        ]);
    }

    public function test_third_primary_pic_cannot_be_approved(): void
    {
        $company = $this->makeCompany('P3');
        $p1 = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        $req = AccountRequest::create([
            'requested_by' => $p1->id,
            'company_id' => $company->id,
            'type' => 'add_pic',
            'pic_role' => 'primary',
            'target_name' => 'Third Primary',
            'target_email' => 'third.primary@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $req));

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'third.primary@example.com']);
        $this->assertEquals('pending', $req->fresh()->status);
    }

    public function test_eleventh_secondary_pic_cannot_be_approved(): void
    {
        $company = $this->makeCompany('S11');
        $p1 = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        User::factory()->count(10)->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'secondary',
            'status' => 'active',
        ]);

        $req = AccountRequest::create([
            'requested_by' => $p1->id,
            'company_id' => $company->id,
            'type' => 'add_pic',
            'pic_role' => 'secondary',
            'target_name' => 'Eleventh Secondary',
            'target_email' => 'eleventh.secondary@example.com',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $req));

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'eleventh.secondary@example.com']);
        $this->assertEquals('pending', $req->fresh()->status);
    }

    public function test_removing_last_primary_pic_is_blocked(): void
    {
        $company = $this->makeCompany('LASTP');
        $p1 = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        // Company still has an active Secondary PIC, so removing p1 would leave Viewer-only access
        User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'secondary',
            'status' => 'active',
        ]);

        $req = AccountRequest::create([
            'requested_by' => $p1->id,
            'company_id' => $company->id,
            'type' => 'remove_pic',
            'target_user_id' => $p1->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $req));

        $response->assertSessionHas('error');
        $this->assertEquals('active', $p1->fresh()->status);
        $this->assertEquals('pending', $req->fresh()->status);
    }

    public function test_second_pending_approval_after_limit_reached_fails_cleanly(): void
    {
        $company = $this->makeCompany('RACE');
        $p1 = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        // Two requests were both submitted while the company only had 1 Primary PIC
        $this->actingAs($p1)->post(route('client.account-requests.store'), [
            'type' => 'add_pic',
            'pic_role' => 'primary',
            'target_name' => 'Second Primary',
            'target_email' => 'second.primary@example.com',
        ])->assertSessionHas('success');

        $this->actingAs($p1)->post(route('client.account-requests.store'), [
            'type' => 'add_pic',
            'pic_role' => 'primary',
            'target_name' => 'Overflow Primary',
            'target_email' => 'overflow.primary@example.com',
        ])->assertSessionHas('success');

        $requests = AccountRequest::where('company_id', $company->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $requests);

        // First approval fills the 2-Primary cap
        $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $requests[0]))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'second.primary@example.com']);

        // Second approval must fail with no partial writes
        $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $requests[1]))
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'overflow.primary@example.com']);
        $this->assertEquals('pending', $requests[1]->fresh()->status);
    }

    public function test_limits_are_scoped_per_company(): void
    {
        $companyA = $this->makeCompany('COMPA');
        $companyB = $this->makeCompany('COMPB');

        // Fill Company A to 2 Primary + 10 Secondary = 12 total
        User::factory()->count(2)->create([
            'role' => 'corporate',
            'company_id' => $companyA->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        User::factory()->count(10)->create([
            'role' => 'corporate',
            'company_id' => $companyA->id,
            'pic_role' => 'secondary',
            'status' => 'active',
        ]);

        $primaryB = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $companyB->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        $reqB = AccountRequest::create([
            'requested_by' => $primaryB->id,
            'company_id' => $companyB->id,
            'type' => 'add_pic',
            'pic_role' => 'primary',
            'target_name' => 'Company B Second Primary',
            'target_email' => 'compb.p2@example.com',
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $reqB))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'email' => 'compb.p2@example.com',
            'company_id' => $companyB->id,
            'pic_role' => 'primary',
        ]);
    }

    public function test_admin_update_user_cannot_assign_corporate_user_into_full_company(): void
    {
        $fullCompany = $this->makeCompany('FULLA');
        $otherCompany = $this->makeCompany('OTHERB');

        User::factory()->count(2)->create([
            'role' => 'corporate',
            'company_id' => $fullCompany->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        // Give otherCompany 2 primaries so moving one out doesn't trip last-primary guard
        $movable = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $otherCompany->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        User::factory()->create([
            'role' => 'corporate',
            'company_id' => $otherCompany->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.users.update', $movable), [
                'name' => $movable->name,
                'email' => $movable->email,
                'status' => 'active',
                'company_id' => $fullCompany->id,
            ]);

        $response->assertSessionHas('error');
        $this->assertEquals($otherCompany->id, $movable->fresh()->company_id);
    }

    public function test_deactivated_primary_frees_a_primary_slot(): void
    {
        $company = $this->makeCompany('FREEP');
        $activePrimary = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'inactive',
        ]);

        // Submission and approval must succeed because only 1 active Primary exists
        $this->actingAs($activePrimary)->post(route('client.account-requests.store'), [
            'type' => 'add_pic',
            'pic_role' => 'primary',
            'target_name' => 'Replacement Primary',
            'target_email' => 'replacement.primary@example.com',
        ])->assertSessionHas('success');

        $req = AccountRequest::where('company_id', $company->id)->latest('id')->first();
        $this->actingAs($this->admin)
            ->patch(route('admin.account-requests.approve', $req))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'email' => 'replacement.primary@example.com',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
    }

    public function test_reactivating_pic_into_full_company_is_refused(): void
    {
        $company = $this->makeCompany('REACTFULL');
        User::factory()->count(2)->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        $inactivePrimary = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'inactive',
        ]);

        // Refused via toggleStatus
        $this->actingAs($this->admin)
            ->patch(route('admin.users.toggle', $inactivePrimary))
            ->assertSessionHas('error');
        $this->assertEquals('inactive', $inactivePrimary->fresh()->status);

        // Refused via updateUser
        $this->actingAs($this->admin)
            ->post(route('admin.users.update', $inactivePrimary), [
                'name' => $inactivePrimary->name,
                'email' => $inactivePrimary->email,
                'status' => 'active',
                'company_id' => $company->id,
            ])
            ->assertSessionHas('error');
        $this->assertEquals('inactive', $inactivePrimary->fresh()->status);
    }

    public function test_reactivating_pic_when_slot_is_free_succeeds(): void
    {
        $company = $this->makeCompany('REACTFREE');
        User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);
        $inactivePrimary = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'inactive',
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.toggle', $inactivePrimary))
            ->assertSessionHas('success');

        $this->assertEquals('active', $inactivePrimary->fresh()->status);
    }
}
