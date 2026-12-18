<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\MlDataset;
use App\Models\MlExperiment;
use App\Models\MlPredictionComparison;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteSmokePerRoleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_get_routes_return_expected_statuses_without_500_across_all_roles(): void
    {
        $admin = User::where('role', 'admin')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $staff = User::where('role', 'staff')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $coordinator = User::where('role', 'coordinator')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'coordinator', 'status' => 'active']);

        $company = Company::first() ?? Company::factory()->create(['status' => 'active']);
        $corpPrimary = User::where('role', 'corporate')->where('pic_role', 'primary')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'corporate', 'company_id' => $company->id, 'pic_role' => 'primary', 'status' => 'active']);
        $corpSecondary = User::where('role', 'corporate')->where('pic_role', 'secondary')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'corporate', 'company_id' => $company->id, 'pic_role' => 'secondary', 'status' => 'active']);
        $individual = User::where('role', 'individual')->where('status', 'active')->first()
            ?? User::factory()->create(['role' => 'individual', 'status' => 'active']);

        $actors = [
            'admin' => $admin,
            'staff' => $staff,
            'coordinator' => $coordinator,
            'corporate_primary' => $corpPrimary,
            'corporate_secondary' => $corpSecondary,
            'individual' => $individual,
            'guest' => null,
        ];

        $sharedParams = [
            'appointment' => Appointment::first()?->id ?? 1,
            'company' => Company::first()?->id ?? $company->id,
            'document' => CompanyDocument::first()?->id ?? 1,
            'invoice' => Invoice::first()?->id ?? 1,
            'job_card' => JobCard::first()?->id ?? 1,
            'jobCard' => JobCard::first()?->id ?? 1,
            'dataset' => MlDataset::first()?->id ?? 1,
            'experiment' => MlExperiment::first()?->id ?? 1,
            'prediction' => MlPredictionComparison::first()?->id ?? 1,
            'purchaseOrder' => PurchaseOrder::first()?->id ?? 1,
            'user' => $admin->id,
            'vehicle' => Vehicle::first()?->id ?? 1,
            'notification' => Notification::first()?->id ?? 1,
            'salaryPayment' => SalaryPayment::first()?->id ?? 1,
        ];

        $routes = collect(Route::getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true))
            ->reject(fn ($r) => in_array($r->uri(), ['storage/{path}', 'reset-password/{token}', 'up'], true))
            ->sortBy(fn ($r) => $r->uri())
            ->values();

        $summary = []; // [role][group][status] => count
        $unexpected = [];
        $serverErrors = [];

        foreach ($routes as $route) {
            $uri = $route->uri();
            $group = $this->routeGroup($uri);

            foreach ($actors as $role => $actor) {
                $actorParams = $sharedParams;
                if ($actor) {
                    $actorParams = array_merge($sharedParams, $this->paramsForActor($role, $actor, $sharedParams));
                }

                $path = '/'.ltrim(preg_replace_callback(
                    '/\{(\w+)\}/',
                    fn ($m) => (string) ($actorParams[$m[1]] ?? 1),
                    $uri
                ), '/');

                if ($actor) {
                    $response = $this->actingAs($actor)->get($path);
                } else {
                    auth()->logout();
                    $response = $this->get($path);
                }

                $status = $response->getStatusCode();
                $summary[$role][$group][$status] = ($summary[$role][$group][$status] ?? 0) + 1;

                if ($status >= 500) {
                    $serverErrors[] = "{$role} GET {$path} ({$uri}) -> {$status}";
                    continue;
                }

                // Expected baseline set: 200, 302, 403 (plus 404 only allowed on binary dataset download if test fixture lacks disk file)
                $allowed = ($uri === 'admin/maintenance-alerts/predictive-analytics/datasets/{dataset}/download' && $role === 'admin')
                    ? [200, 302, 403, 404]
                    : [200, 302, 403];

                if (! in_array($status, $allowed, true)) {
                    $unexpected[] = "Unexpected status {$status} for {$role} on {$uri}";
                }

                // Ensure lower-privilege / guest roles never receive 200 on privileged prefixes
                if ($status === 200) {
                    if ($group === 'admin' && $role !== 'admin') {
                        $unexpected[] = "Privilege leak: {$role} received 200 on admin route {$uri}";
                    }
                    if ($group === 'coordinator' && $role !== 'coordinator') {
                        $unexpected[] = "Cross-role leak: {$role} received 200 on coordinator route {$uri}";
                    }
                    if ($group === 'staff' && $role !== 'staff') {
                        $unexpected[] = "Cross-role leak: {$role} received 200 on staff route {$uri}";
                    }
                    if ($group === 'client' && ! str_starts_with($role, 'corporate')) {
                        $unexpected[] = "Cross-role leak: {$role} received 200 on corporate route {$uri}";
                    }
                    if ($group === 'customer' && $role !== 'individual') {
                        $unexpected[] = "Cross-role leak: {$role} received 200 on individual route {$uri}";
                    }
                }
            }
        }

        if (getenv('WRITE_ROUTE_MATRIX') === '1' || env('WRITE_ROUTE_MATRIX') === '1' || env('WRITE_ROUTE_MATRIX') === true) {
            $this->writeMatrixDoc($routes->count(), $summary);
        }

        $this->assertEmpty($serverErrors, "HTTP 500 errors detected:\n".implode("\n", $serverErrors));
        $this->assertEmpty($unexpected, "Unexpected route statuses detected:\n".implode("\n", $unexpected));
    }

    private function routeGroup(string $uri): string
    {
        $first = explode('/', ltrim($uri, '/'))[0] ?: 'root';

        return in_array($first, ['admin', 'coordinator', 'staff', 'client', 'customer'], true)
            ? $first
            : 'shared/public';
    }

    private function paramsForActor(string $role, User $actor, array $fallback): array
    {
        if (str_starts_with($role, 'corporate')) {
            $userIds = User::where('company_id', $actor->company_id)->pluck('id');
            $vehicleId = Vehicle::whereIn('user_id', $userIds)->value('id') ?? $fallback['vehicle'];
            $aptId = Appointment::whereIn('user_id', $userIds)->value('id') ?? $fallback['appointment'];
            $invId = Invoice::whereHas('jobCard.appointment', fn ($q) => $q->whereIn('user_id', $userIds))->value('id') ?? $fallback['invoice'];

            return [
                'vehicle' => $vehicleId,
                'appointment' => $aptId,
                'invoice' => $invId,
                'notification' => Notification::where('user_id', $actor->id)->value('id') ?? $fallback['notification'],
            ];
        }

        if ($role === 'individual') {
            return [
                'vehicle' => Vehicle::where('user_id', $actor->id)->value('id') ?? $fallback['vehicle'],
                'appointment' => Appointment::where('user_id', $actor->id)->value('id') ?? $fallback['appointment'],
                'invoice' => Invoice::whereHas('jobCard.appointment', fn ($q) => $q->where('user_id', $actor->id))->value('id') ?? $fallback['invoice'],
                'notification' => Notification::where('user_id', $actor->id)->value('id') ?? $fallback['notification'],
            ];
        }

        return [
            'salaryPayment' => SalaryPayment::where('staff_id', $actor->id)->value('id') ?? $fallback['salaryPayment'],
            'notification' => Notification::where('user_id', $actor->id)->value('id') ?? $fallback['notification'],
        ];
    }

    private function writeMatrixDoc(int $routeCount, array $summary): void
    {
        $groups = ['admin', 'coordinator', 'staff', 'client', 'customer', 'shared/public'];
        $lines = [
            '# Route Smoke Test Matrix (Phase 8.3)',
            '',
            "Generated by `tests/Feature/RouteSmokePerRoleTest.php` (`WRITE_ROUTE_MATRIX=1`) across **{$routeCount}** GET routes (parameterless GET routes plus single-ID seeded lookups; no `POST`/`PUT`/`PATCH`/`DELETE` routes, no arbitrary parameter fuzzing, and `storage/{path}`, `reset-password/{token}`, `up` excluded).",
            '',
            '| Role | ' . implode(' | ', $groups) . ' |',
            '|---|' . str_repeat('---|', count($groups)),
        ];

        foreach ($summary as $role => $groupStats) {
            $cells = [];
            foreach ($groups as $g) {
                $counts = $groupStats[$g] ?? [];
                ksort($counts);
                $cells[] = collect($counts)->map(fn ($cnt, $st) => "{$st}:{$cnt}")->implode(', ') ?: '—';
            }
            $lines[] = "| `{$role}` | " . implode(' | ', $cells) . ' |';
        }

        file_put_contents(base_path('docs/ROUTE_SMOKE_MATRIX.md'), implode("\n", $lines)."\n");
    }
}
