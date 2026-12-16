<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ChatbotHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function makeUnpaidInvoice(): Invoice
    {
        $vehicle = Vehicle::first();
        if (! $vehicle) {
            $owner = User::factory()->create(['role' => 'individual', 'status' => 'active']);
            $vehicle = Vehicle::create([
                'user_id' => $owner->id,
                'plate_number' => 'WXX'.random_int(1000, 9999),
                'brand' => 'Toyota',
                'model' => 'Vios',
                'year' => 2022,
            ]);
        }
        $staff = User::where('role', 'staff')->first() ?? User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $appointment = Appointment::create([
            'vehicle_id' => $vehicle->id,
            'date' => today()->toDateString(),
            'time' => '10:00:00',
            'service_type' => 'Brake Inspection',
            'status' => 'completed',
            'is_walkin' => true,
            'walkin_name' => 'Test Client',
        ]);
        $jobCard = JobCard::create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $staff->id,
            'current_stage' => 'completed',
        ]);

        return Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => 'INV-2026-'.random_int(20000, 59999),
            'customer_name' => 'Test Client',
            'subtotal' => 200.00,
            'sst_rate' => 0,
            'sst_amount' => 0,
            'total' => 200.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);
    }

    public function test_invoice_mark_paid_requires_confirmation_and_is_single_use(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $invoice = $this->makeUnpaidInvoice();

        // Step 1: Request mark-paid -> returns summary, does NOT mutate invoice
        $step1 = $this->actingAs($admin)->postJson('/chatbot/reply', [
            'message' => "Mark invoice {$invoice->invoice_number} as paid",
        ]);

        $step1->assertStatus(200)->assertJson(['action' => 'confirm_invoice_payment']);
        $this->assertEquals('unpaid', $invoice->fresh()->status);
        $this->assertEquals(0, Payment::where('invoice_id', $invoice->id)->count());

        $sessionId = $step1->getCookie(config('session.cookie'))?->getValue();
        $this->assertNotEmpty($sessionId);

        // Step 2: Confirm within same session -> executes payment once
        $step2 = $this->actingAs($admin)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $step2->assertStatus(200);
        $this->assertStringContainsString('Marked as PAID', (string) $step2->json('reply'));
        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals(1, Payment::where('invoice_id', $invoice->id)->count());

        // Step 3: Replay confirm -> single-use, must NOT execute again
        $step3 = $this->actingAs($admin)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $step3->assertStatus(200);
        $this->assertStringContainsString('expired', strtolower($step3->json('reply')));
        $this->assertEquals(1, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_pending_invoice_confirmation_expires_after_five_minutes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $invoice = $this->makeUnpaidInvoice();

        $step1 = $this->actingAs($admin)->postJson('/chatbot/reply', [
            'message' => "Mark invoice {$invoice->invoice_number} as paid",
        ]);
        $step1->assertStatus(200)->assertJson(['action' => 'confirm_invoice_payment']);
        $sessionId = $step1->getCookie(config('session.cookie'))?->getValue();
        $this->assertNotEmpty($sessionId);

        // Advance time beyond 5-minute TTL
        Carbon::setTestNow(Carbon::now()->addMinutes(6));

        $confirm = $this->actingAs($admin)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $confirm->assertStatus(200);
        $this->assertStringContainsString('expired', strtolower($confirm->json('reply')));
        $this->assertEquals('unpaid', $invoice->fresh()->status);
    }

    public function test_different_user_or_session_cannot_confirm_another_users_pending_action(): void
    {
        $adminA = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $adminB = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $invoice = $this->makeUnpaidInvoice();

        // Admin A initiates in session S1
        $step1 = $this->actingAs($adminA)->postJson('/chatbot/reply', [
            'message' => "Mark invoice {$invoice->invoice_number} as paid",
        ]);
        $step1->assertStatus(200)->assertJson(['action' => 'confirm_invoice_payment']);

        $token = session('pending_invoice_payment_token');
        $sessionId = $step1->getCookie(config('session.cookie'))?->getValue();
        $this->assertNotEmpty($sessionId);
        $this->assertNotEmpty($token);

        // Case 1: Different user (Admin B) even with same session cookie cannot confirm
        $otherUserRes = $this->actingAs($adminB)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->withSession(['pending_invoice_payment_token' => $token, 'pending_invoice_payment' => ['invoice_id' => $invoice->id, 'amount' => 200]])
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $otherUserRes->assertStatus(200);
        $this->assertEquals('unpaid', $invoice->fresh()->status);

        // Re-initiate by Admin A, then try confirming from a rotated/different session ID
        $step2 = $this->actingAs($adminA)->postJson('/chatbot/reply', [
            'message' => "Mark invoice {$invoice->invoice_number} as paid",
        ]);
        $step2->assertStatus(200)->assertJson(['action' => 'confirm_invoice_payment']);

        $token2 = session('pending_invoice_payment_token');

        $otherSessionRes = $this->actingAs($adminA)
            ->withCredentials()
            ->withCookie(config('session.cookie'), str_repeat('a', 40))
            ->withSession(['pending_invoice_payment_token' => $token2, 'pending_invoice_payment' => ['invoice_id' => $invoice->id, 'amount' => 200]])
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $otherSessionRes->assertStatus(200);
        $this->assertEquals('unpaid', $invoice->fresh()->status);
    }

    public function test_invoice_permission_is_rechecked_at_confirmation_time(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'staff_role' => 'accountant',
            'permissions' => ['invoice.manage'],
            'status' => 'active',
        ]);
        $invoice = $this->makeUnpaidInvoice();

        $step1 = $this->actingAs($staff)->postJson('/chatbot/reply', [
            'message' => "Mark invoice {$invoice->invoice_number} as paid",
        ]);
        $step1->assertStatus(200)->assertJson(['action' => 'confirm_invoice_payment']);
        $sessionId = $step1->getCookie(config('session.cookie'))?->getValue();
        $this->assertNotEmpty($sessionId);

        // Revoke permission before user clicks confirm
        $staff->update(['permissions' => []]);

        $confirm = $this->actingAs($staff->fresh())
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->postJson('/chatbot/reply', [
                'action' => 'execute_invoice_payment',
                'message' => 'confirm',
            ]);

        $confirm->assertStatus(200);
        $this->assertStringContainsString('permission', strtolower($confirm->json('reply')));
        $this->assertEquals('unpaid', $invoice->fresh()->status);
    }

    public function test_guest_throttle_is_15_per_minute_and_auth_users_have_higher_limit(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
                ->postJson('/chatbot/reply', ['message' => 'opening hours'])
                ->assertStatus(200);
        }

        // 16th request from same guest IP within 1 minute hits 429
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->postJson('/chatbot/reply', ['message' => 'opening hours'])
            ->assertStatus(429);

        // Authenticated user has 60/min limit, so 16th request passes
        $user = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        for ($i = 1; $i <= 16; $i++) {
            $this->actingAs($user)
                ->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
                ->postJson('/chatbot/reply', ['message' => 'opening hours'])
                ->assertStatus(200);
        }
    }

    public function test_daily_gemini_cap_degrades_gracefully_and_hashes_guest_ip_in_logs(): void
    {
        config([
            'services.gemini.api_key' => 'SECRET_GEMINI_KEY_ABC',
            'chatbot.gemini_daily_cap_guest' => 2,
            'chatbot.rate_limit_guest_per_minute' => 100,
        ]);

        Log::spy();
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'AI response here.']]],
                ]],
            ], 200),
        ]);

        // Calls 1 & 2 hit Gemini
        for ($i = 1; $i <= 2; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
                ->postJson('/chatbot/reply', ['message' => "What are your opening hours #{$i}?"]);
            $res->assertStatus(200);
            $this->assertEquals('AI response here.', $res->json('reply'));
        }

        Http::assertSentCount(2);

        // Call 3 hits daily cap -> degrades to keyword fallback with polite note, HTTP 200
        $res3 = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->postJson('/chatbot/reply', ['message' => 'What are your opening hours?']);

        $res3->assertStatus(200);
        $this->assertStringContainsString('quota reached', $res3->json('reply'));
        Http::assertSentCount(2);

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $msg, array $ctx) {
            return $msg === 'Chatbot daily Gemini cap reached'
                && ($ctx['actor_type'] ?? '') === 'guest'
                && ! empty($ctx['ip_hash'])
                && ! str_contains(json_encode($ctx), '198.51.100.77');
        });
    }

    public function test_gemini_api_key_uses_header_and_never_appears_in_logs_or_responses(): void
    {
        $secretKey = 'AIzaSy_SUPER_SECRET_TEST_KEY_999';
        config(['services.gemini.api_key' => $secretKey]);
        Log::spy();

        Http::fake(function ($request) use ($secretKey) {
            $this->assertStringNotContainsString($secretKey, $request->url());
            $this->assertStringNotContainsString('?key=', $request->url());
            $this->assertEquals([$secretKey], $request->header('x-goog-api-key'));

            throw new ConnectionException("cURL error: failed connecting to https://generativelanguage.googleapis.com/?key={$secretKey}");
        });

        $res = $this->postJson('/chatbot/reply', ['message' => 'What are your opening hours?']);
        $res->assertStatus(200);
        $this->assertStringNotContainsString($secretKey, $res->getContent());

        // Check admin.gemini.status as well
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $statusRes = $this->actingAs($admin)->getJson(route('admin.gemini.status'));
        $statusRes->assertStatus(200);
        $this->assertStringNotContainsString($secretKey, $statusRes->getContent());

        Log::shouldHaveReceived('warning')->withArgs(function (string $msg, array $ctx = []) use ($secretKey) {
            return ! str_contains($msg, $secretKey)
                && ! str_contains(json_encode($ctx), $secretKey);
        });
    }

    public function test_guest_gemini_payload_scrubs_personal_data(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'We can inspect your vehicle.']]],
                ]],
            ], 200),
        ]);

        // Prior turn + current question with phone, email, plate, and name
        $this->withSession([
            'chatbot_history' => [
                ['role' => 'user', 'text' => 'Nama saya Ahmad, plate JQR 1234, phone 012-3456789'],
            ],
        ])->postJson('/chatbot/reply', [
            'message' => 'My plate is WXY 9876, email ahmad@example.com, phone 019-8765432, why is my engine vibrating?',
        ])->assertStatus(200);

        Http::assertSent(function ($request) {
            $body = json_encode($request->data());

            return ! str_contains($body, '012-3456789')
                && ! str_contains($body, '019-8765432')
                && ! str_contains($body, 'ahmad@example.com')
                && ! str_contains($body, 'JQR 1234')
                && ! str_contains($body, 'WXY 9876');
        });
    }

    public function test_logged_in_gemini_prompt_omits_name_company_and_real_plates_and_restores_plates_in_reply(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);

        $company = Company::create([
            'name' => 'Secret Logistics Sdn Bhd',
            'registration_no' => 'REG-PRIV-991',
            'status' => 'active',
        ]);

        $corporateUser = User::factory()->create([
            'name' => 'Faridah Confidential',
            'role' => 'corporate',
            'company_id' => $company->id,
            'pic_role' => 'primary',
            'status' => 'active',
        ]);

        Vehicle::create([
            'user_id' => $corporateUser->id,
            'plate_number' => 'JZZ 8881',
            'brand' => 'Isuzu',
            'model' => 'NMR 85',
            'year' => 2023,
            'mileage' => 45000,
        ]);

        Vehicle::create([
            'user_id' => $corporateUser->id,
            'plate_number' => 'WAA 9902',
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'year' => 2024,
            'mileage' => 12000,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => '{"vehicle":"VEH-1","secondary":"VEH-2","summary":"Recommend brake service for VEH-1 and oil change for VEH-2."}',
                    ]]],
                ]],
            ], 200),
        ]);

        $res = $this->actingAs($corporateUser)
            ->withSession([
                'chatbot_history' => [
                    ['role' => 'user', 'text' => 'Earlier I noticed vibration on JZZ 8881'],
                ],
            ])
            ->postJson('/chatbot/reply', [
                'message' => 'Why do commercial diesel brakes pull left at high speed?',
            ]);

        $res->assertStatus(200);

        Http::assertSent(function ($request) {
            $body = json_encode($request->data());

            return ! str_contains($body, 'Faridah Confidential')
                && ! str_contains($body, 'Secret Logistics Sdn Bhd')
                && ! str_contains($body, 'JZZ 8881')
                && ! str_contains($body, 'WAA 9902')
                && str_contains($body, 'VEH-1')
                && str_contains($body, 'VEH-2')
                && str_contains($body, 'corporate');
        });

        $reply = (string) $res->json('reply');
        $this->assertStringContainsString('JZZ 8881', $reply);
        $this->assertStringContainsString('WAA 9902', $reply);
        $this->assertStringNotContainsString('VEH-1', $reply);
        $this->assertStringNotContainsString('VEH-2', $reply);
    }

    public function test_redact_guest_pii_does_not_alter_booking_parser_or_session_data(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);
        $this->assertSame(100, config('chatbot.gemini_daily_cap_guest'));

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Estimated oil change starts from RM 120.']]],
                ]],
            ], 200),
        ]);

        // Seed an intake session, trigger Gemini via a pricing question containing PII,
        // and verify raw PII stays intact for the booking parser/session afterwards.
        $this->postJson('/chatbot/reply', ['message' => 'nak book lah'])->assertStatus(200);
        $this->postJson('/chatbot/reply', ['message' => 'My name is Zaki, plate JQR 1234, phone 012-3456789, how much?'])->assertStatus(200);

        $intake = session('chatbot_intake');
        $historyText = collect(session('chatbot_history', []))->pluck('text')->implode(' ');

        $this->assertStringContainsString('JQR 1234', $historyText);
        $this->assertStringContainsString('012-3456789', $historyText);
        $this->assertIsArray($intake);

        // Complete booking parsing turn with real contact/plate data and confirm parser extracts raw values
        $this->postJson('/chatbot/reply', ['message' => 'Toyota Vios, brake squeak, esok, 9 pagi, JQR 1234, Zaki Hassan, 012-3456789'])->assertStatus(200);
        $finalIntake = session('pending_chatbot_booking') ?? session('chatbot_intake');

        $this->assertSame('JQR 1234', $finalIntake['plate_number'] ?? null);
        $this->assertSame('012-345 6789', $finalIntake['phone'] ?? null);
    }

    public function test_symptom_and_general_questions_do_not_trigger_personal_record_handlers(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'FAKE_GEMINI_REPLY']]],
                ]],
            ], 200),
        ]);

        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);

        $prompts = [
            'My car steering wheel vibrates when braking at 80 km/h',
            'Check my car brakes, they squeak',
            'Do you do wheel balance?',
            'What payment methods do you accept?',
        ];

        foreach ($prompts as $prompt) {
            $res = $this->actingAs($customer)->postJson('/chatbot/reply', [
                'message' => $prompt,
            ]);
            $res->assertStatus(200);
            $this->assertSame('FAKE_GEMINI_REPLY', $res->json('reply'), "Prompt '{$prompt}' should fall through to Gemini rather than a personal record handler.");
        }

        Http::assertSentCount(4);
    }

    public function test_personal_record_queries_return_scoped_db_records_without_calling_gemini(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);
        Http::fake();

        $customer = User::factory()->create([
            'name' => 'Amina Test Customer',
            'role' => 'individual',
            'status' => 'active',
        ]);
        $otherUser = User::factory()->create([
            'name' => 'Other Customer Hidden',
            'role' => 'individual',
            'status' => 'active',
        ]);
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $ownVehicle = Vehicle::create([
            'user_id' => $customer->id,
            'plate_number' => 'JXY 9182',
            'brand' => 'Perodua',
            'model' => 'Bezza',
            'year' => 2023,
            'mileage' => 18500,
        ]);
        $otherVehicle = Vehicle::create([
            'user_id' => $otherUser->id,
            'plate_number' => 'WZZ 4411',
            'brand' => 'Honda',
            'model' => 'City',
            'year' => 2022,
            'mileage' => 25000,
        ]);

        $ownAppt = Appointment::create([
            'user_id' => $customer->id,
            'vehicle_id' => $ownVehicle->id,
            'date' => today()->subDays(3)->toDateString(),
            'time' => '10:00:00',
            'service_type' => 'Oil Change',
            'status' => 'completed',
        ]);
        $otherAppt = Appointment::create([
            'user_id' => $otherUser->id,
            'vehicle_id' => $otherVehicle->id,
            'date' => today()->subDays(2)->toDateString(),
            'time' => '11:00:00',
            'service_type' => 'Brake Service',
            'status' => 'completed',
        ]);

        $ownJob = JobCard::create([
            'appointment_id' => $ownAppt->id,
            'vehicle_id' => $ownVehicle->id,
            'staff_id' => $staff->id,
            'current_stage' => 'completed',
        ]);
        $otherJob = JobCard::create([
            'appointment_id' => $otherAppt->id,
            'vehicle_id' => $otherVehicle->id,
            'staff_id' => $staff->id,
            'current_stage' => 'completed',
        ]);

        $ownInvoice = Invoice::create([
            'job_card_id' => $ownJob->id,
            'invoice_number' => 'INV-2026-99101',
            'customer_name' => $customer->name,
            'subtotal' => 240.00,
            'total' => 240.00,
            'amount_paid' => 100.00,
            'status' => 'partial',
        ]);
        Invoice::create([
            'job_card_id' => $otherJob->id,
            'invoice_number' => 'INV-2026-99102',
            'customer_name' => $otherUser->name,
            'subtotal' => 550.00,
            'total' => 550.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        Payment::create([
            'invoice_id' => $ownInvoice->id,
            'amount' => 100.00,
            'method' => 'online',
            'paid_at' => now()->subDays(2),
            'recorded_by' => $staff->id,
        ]);

        $invRes = $this->actingAs($customer)->postJson('/chatbot/reply', ['message' => 'Show my invoices']);
        $invRes->assertStatus(200);
        $this->assertStringContainsString('INV-2026-99101', $invRes->json('reply'));
        $this->assertStringNotContainsString('INV-2026-99102', $invRes->json('reply'));

        $payRes = $this->actingAs($customer)->postJson('/chatbot/reply', ['message' => 'Show my payments']);
        $payRes->assertStatus(200);
        $this->assertStringContainsString('INV-2026-99101', $payRes->json('reply'));
        $this->assertStringContainsString('100.00', $payRes->json('reply'));
        $this->assertStringContainsString('140.00', $payRes->json('reply'));
        $this->assertStringNotContainsString('INV-2026-99102', $payRes->json('reply'));

        $vehRes = $this->actingAs($customer)->postJson('/chatbot/reply', ['message' => 'senarai kenderaan saya']);
        $vehRes->assertStatus(200);
        $this->assertStringContainsString('JXY 9182', $vehRes->json('reply'));
        $this->assertStringNotContainsString('WZZ 4411', $vehRes->json('reply'));

        Http::assertNothingSent();
    }

    public function test_mechanic_without_invoice_permission_cannot_view_payments_or_invoices_via_chatbot(): void
    {
        config(['services.gemini.api_key' => 'SECRET_TEST_KEY']);
        Http::fake();

        $customer = User::factory()->create([
            'name' => 'Secret Customer Name',
            'role' => 'individual',
            'status' => 'active',
        ]);
        $mechanic = User::factory()->create([
            'role' => 'staff',
            'staff_role' => 'mechanic',
            'permissions' => [],
            'status' => 'active',
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'plate_number' => 'JKA 7731',
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'year' => 2023,
            'mileage' => 15000,
        ]);
        $appt = Appointment::create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'date' => today()->toDateString(),
            'time' => '09:30:00',
            'service_type' => 'General Service',
            'status' => 'completed',
        ]);
        $job = JobCard::create([
            'appointment_id' => $appt->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        $invoice = Invoice::create([
            'job_card_id' => $job->id,
            'invoice_number' => 'INV-2026-99199',
            'customer_name' => $customer->name,
            'subtotal' => 777.00,
            'total' => 777.00,
            'amount_paid' => 333.00,
            'status' => 'partial',
        ]);
        Payment::create([
            'invoice_id' => $invoice->id,
            'amount' => 333.00,
            'method' => 'cash',
            'paid_at' => now(),
            'recorded_by' => $mechanic->id,
        ]);

        foreach (['Show my payments', 'Show my invoices'] as $prompt) {
            $res = $this->actingAs($mechanic)->postJson('/chatbot/reply', ['message' => $prompt]);
            $res->assertStatus(200);
            $reply = (string) $res->json('reply');
            $this->assertStringContainsString('permission', strtolower($reply));
            $this->assertStringNotContainsString('INV-2026-99199', $reply);
            $this->assertStringNotContainsString('Secret Customer Name', $reply);
            $this->assertStringNotContainsString('333.00', $reply);
            $this->assertStringNotContainsString('777.00', $reply);
        }

        Http::assertNothingSent();
    }
}
