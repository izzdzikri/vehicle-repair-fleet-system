<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobType;
use App\Models\MaintenanceAlert;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\ServiceHistory;
use App\Models\SparePart;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenancePredictionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AdminController extends Controller
{
    public function index()
    {
        // Throttled auto-refresh of predictive maintenance alerts — cheap
        // enough to run inline rather than requiring the scheduler cron
        // to be set up on Herd, but capped to once per 6 hours so it
        // doesn't re-scan every vehicle on every dashboard load.
        Cache::remember('maintenance_predictions_autorun', 21600, function () {
            app(MaintenancePredictionService::class)->runAll();

            return true;
        });

        $recentJobs = JobCard::with(['vehicle', 'staff', 'appointment'])->latest()->take(5)->get();

        $staffWorkload = User::where('role', 'staff')
            ->withCount(['jobCards as active_jobs' => function ($q) {
                $q->where('current_stage', '!=', 'completed');
            }])->get();

        $today = today()->toDateString();
        $staleCutoff = now()->subHours(3)->toDateTimeString();
        $kpi = DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM vehicles) as total_vehicles,
                (SELECT COUNT(*) FROM users) as total_users,
                (SELECT COUNT(*) FROM job_cards WHERE current_stage != 'completed') as pending_jobs,
                (SELECT COUNT(*) FROM job_cards WHERE current_stage != 'completed' AND updated_at < ?) as stale_jobs,
                (SELECT COUNT(*) FROM spare_parts WHERE stock <= min_stock) as low_stock,
                (SELECT COUNT(*) FROM appointments WHERE date = ?) as today_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'pending') as pending_appts,
                (SELECT COUNT(*) FROM maintenance_alerts WHERE is_read = 0 AND urgency = 'high') as urgent_cnt,
                (SELECT COUNT(*) FROM maintenance_alerts WHERE is_read = 0 AND urgency = 'medium') as medium_cnt,
                (SELECT COUNT(*) FROM maintenance_alerts WHERE is_read = 0 AND urgency = 'low') as low_cnt,
                (SELECT COUNT(DISTINCT vehicle_id) FROM maintenance_alerts WHERE is_read = 0 AND urgency IN ('high', 'medium')) as vehicles_at_risk
        ", [$staleCutoff, $today]);

        $totalVehicles = (int) ($kpi->total_vehicles ?? 0);
        $urgentAlerts = (int) ($kpi->urgent_cnt ?? 0);
        $mediumAlerts = (int) ($kpi->medium_cnt ?? 0);
        $lowAlerts = (int) ($kpi->low_cnt ?? 0);
        $vehiclesAtRisk = (int) ($kpi->vehicles_at_risk ?? 0);

        $upcomingPredictions = MaintenanceAlert::with(['vehicle.owner.company', 'jobType', 'verifier'])
            ->where('is_read', false)
            ->orderByRaw("CASE urgency WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")
            ->orderBy('predicted_due_date')
            ->take(6)
            ->get();

        $topHighUrgencyAlerts = $upcomingPredictions
            ->where('urgency', 'high')
            ->take(5)
            ->values();

        // Calculate fleet health index percentage
        $fleetHealthScore = $totalVehicles > 0
            ? max(0, min(100, round((($totalVehicles - $vehiclesAtRisk) / $totalVehicles) * 100)))
            : 100;

        // Predictive Part Demand & Off-Season Savings (Admin Only, cached for 30 minutes)
        $predictionService = app(MaintenancePredictionService::class);
        [$demandForecast, $offSeasonSavings] = Cache::remember('admin_demand_forecast_and_savings_60', 1800, function () use ($predictionService) {
            $forecast = $predictionService->getDemandForecast(60);
            $savings = $predictionService->getOffSeasonSavingsAnalysis($forecast);

            return [$forecast, $savings];
        });

        return view('admin.dashboard', [
            'totalVehicles' => $totalVehicles,
            'totalUsers' => (int) ($kpi->total_users ?? 0),
            'pendingJobs' => (int) ($kpi->pending_jobs ?? 0),
            'lowStock' => (int) ($kpi->low_stock ?? 0),
            'todayAppointments' => (int) ($kpi->today_appointments ?? 0),
            'pendingAppts' => (int) ($kpi->pending_appts ?? 0),
            'staleJobs' => (int) ($kpi->stale_jobs ?? 0),
            'recentJobs' => $recentJobs,
            'staffWorkload' => $staffWorkload,
            'urgentAlerts' => $urgentAlerts,
            'mediumAlerts' => $mediumAlerts,
            'lowAlerts' => $lowAlerts,
            'topHighUrgencyAlerts' => $topHighUrgencyAlerts,
            'upcomingPredictions' => $upcomingPredictions,
            'fleetHealthScore' => $fleetHealthScore,
            'vehiclesAtRisk' => $vehiclesAtRisk,
            'demandForecast' => $demandForecast,
            'offSeasonSavings' => $offSeasonSavings,
        ]);
    }

    // Users
    public function users(Request $request)
    {
        $search = trim((string) $request->input('search'));

        $base = User::query();
        if ($request->role) {
            $base->where('role', $request->role);
        }
        if ($request->status) {
            $base->where('status', $request->status);
        }
        if ($search !== '') {
            $base->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $totalUsers = User::count();

        $users = $base->with('company')->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        $jobTypes = JobType::cachedAll();

        return view('admin.users', compact('users', 'jobTypes', 'search', 'totalUsers'));
    }

    public function showUser(User $user)
    {
        $user->load('company');
        $vehicles = null;
        $assignedJobs = null;

        if (in_array($user->role, ['individual', 'corporate'])) {
            $vehicles = Vehicle::where('user_id', $user->id)->get();
        }
        if ($user->role === 'staff') {
            $assignedJobs = JobCard::with(['vehicle', 'appointment'])
                ->where('staff_id', $user->id)->latest()->get();
        }

        return view('admin.user-show', compact('user', 'vehicles', 'assignedJobs'));
    }

    public function updateUser(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'username' => 'nullable|string|max:50|unique:users,username,'.$user->id,
            'email' => 'required|email|unique:users,email,'.$user->id,
            'contact_no' => 'nullable|string|max:20',
            'status' => 'required|in:active,inactive',
            'company_id' => 'nullable|exists:companies,id',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'contact_no' => $request->contact_no,
            'status' => $request->status,
            'company_id' => $request->company_id,
        ];

        if ($request->filled('password')) {
            $request->validate([
                'password' => ['confirmed', Password::defaults()],
                'password_confirmation' => 'required',
            ]);
            $data['password'] = Hash::make($request->password);
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        // Lock parent company row(s) before checking PIC safety guards or
        // company PIC limits so concurrent admin/account-request edits serialize.
        $error = DB::transaction(function () use ($request, $user, $data) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $oldCompanyId = $lockedUser->company_id ? (int) $lockedUser->company_id : null;
            $newCompanyId = $request->filled('company_id') ? (int) $request->company_id : null;

            $companyIds = collect([$oldCompanyId, $newCompanyId])
                ->filter()
                ->unique()
                ->sort()
                ->values();

            // Lock all involved Company rows in ascending id order in one query
            // to prevent AB-BA deadlocks when concurrent requests touch the same pair.
            $lockedCompanies = $companyIds->isEmpty()
                ? collect()
                : Company::whereIn('id', $companyIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

            if ($lockedUser->role === 'corporate') {
                $leavingCompany = $oldCompanyId !== null && $oldCompanyId !== $newCompanyId;
                $deactivating = $request->status === 'inactive' && $lockedUser->status === 'active';

                if (($deactivating || ($leavingCompany && $lockedUser->status === 'active')) && $oldCompanyId !== null) {
                    $oldName = $lockedCompanies->get($oldCompanyId)?->name ?? 'this company';
                    if ($lockedUser->isLastActivePicOfCompany()) {
                        return 'Cannot deactivate — this is the last active PIC for '.$oldName.'.';
                    }
                    if ($lockedUser->isLastActivePrimaryPicOfCompany()) {
                        return 'Cannot deactivate — this is the last active Primary PIC for '.$oldName.'. Add a new Primary PIC first.';
                    }
                }

                $enteringOrReactivating = $request->status === 'active'
                    && $newCompanyId !== null
                    && ($newCompanyId !== $oldCompanyId || $lockedUser->status !== 'active');

                if ($enteringOrReactivating) {
                    $targetCompany = $lockedCompanies->get($newCompanyId);
                    if ($targetCompany) {
                        $picRole = $lockedUser->pic_role ?? 'primary';
                        $prefix = $newCompanyId !== $oldCompanyId ? 'Cannot assign company — ' : 'Cannot activate — ';
                        if ($limitError = $targetCompany->picLimitViolation($picRole, $prefix)) {
                            return $limitError;
                        }
                    }
                }
            }

            $lockedUser->update($data);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error)->withInput();
        }

        return back()->with('success', 'User updated successfully.');
    }

    public function storeUser(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'username' => 'nullable|string|max:50|unique:users',
            'email' => 'required|email|unique:users',
            'password' => ['required', Password::defaults()],
            'role' => 'required|in:admin,staff,coordinator,corporate,individual',
            'contact_no' => 'nullable|string|max:20',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'staff_role' => 'nullable|string|in:mechanic,accountant,inventory_manager,front_desk',
        ]);

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'contact_no' => $request->contact_no,
            'status' => 'active',
            'staff_role' => $request->role === 'staff' ? $request->staff_role : null,
        ];

        if ($request->hasFile('avatar')) {
            $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user = User::create($data);
        ActivityLog::record('user.created', "Created {$user->role} account: {$user->name}", $user);

        return back()->with('success', 'User created successfully. Assign specific permissions from their profile page.');
    }

    public function toggleStatus(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $result = DB::transaction(function () use ($user) {
            $lockedCompany = null;
            if ($user->role === 'corporate' && $user->company_id) {
                $lockedCompany = Company::whereKey($user->company_id)->lockForUpdate()->first();
            }

            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $newStatus = $lockedUser->status === 'active' ? 'inactive' : 'active';

            if ($newStatus === 'inactive' && $lockedUser->role === 'corporate') {
                if ($lockedUser->isLastActivePicOfCompany()) {
                    return ['error' => 'Cannot deactivate — this is the last active PIC for '.($lockedUser->company->name ?? 'this company').'.'];
                }
                if ($lockedUser->isLastActivePrimaryPicOfCompany()) {
                    return ['error' => 'Cannot deactivate — this is the last active Primary PIC for '.($lockedUser->company->name ?? 'this company').'. The company would be left with Secondary (Viewer) access only. Add a new Primary PIC first.'];
                }
            }

            if ($newStatus === 'active' && $lockedUser->role === 'corporate' && $lockedCompany) {
                $picRole = $lockedUser->pic_role ?? 'primary';
                if ($limitError = $lockedCompany->picLimitViolation($picRole, 'Cannot activate — ')) {
                    return ['error' => $limitError];
                }
            }

            $lockedUser->update(['status' => $newStatus]);

            return ['error' => null, 'status' => $newStatus, 'user' => $lockedUser];
        });

        if ($result['error'] !== null) {
            return back()->with('error', $result['error']);
        }

        ActivityLog::record('user.status_changed', "Set {$result['user']->name}'s status to {$result['status']}", $result['user']);

        return back()->with('success', 'User status updated.');
    }

    public function deleteUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $avatarToDelete = $user->avatar;

        $error = DB::transaction(function () use ($user) {
            if ($user->role === 'corporate' && $user->company_id) {
                Company::whereKey($user->company_id)->lockForUpdate()->first();
            }

            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->role === 'corporate') {
                if ($lockedUser->isLastActivePicOfCompany()) {
                    return 'Cannot delete — this is the last active PIC for '.($lockedUser->company->name ?? 'this company').'.';
                }
                if ($lockedUser->isLastActivePrimaryPicOfCompany()) {
                    return 'Cannot delete — this is the last active Primary PIC for '.($lockedUser->company->name ?? 'this company').'. Add a new Primary PIC first.';
                }
            }

            $userVehicleIds = Vehicle::where('user_id', $lockedUser->id)->pluck('id');
            if (JobCard::whereIn('vehicle_id', $userVehicleIds)->where('current_stage', '!=', 'completed')->exists()) {
                return 'Cannot delete user with vehicles currently in repair.';
            }
            if (Invoice::whereHas('jobCard.vehicle', fn ($q) => $q->where('user_id', $lockedUser->id))->whereIn('status', ['unpaid', 'partial'])->exists()) {
                return 'Cannot delete user with outstanding unpaid invoices.';
            }

            ActivityLog::record('user.deleted', "Deleted user: {$lockedUser->name} ({$lockedUser->email})", $lockedUser);
            $lockedUser->delete();

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        if ($avatarToDelete) {
            Storage::disk('public')->delete($avatarToDelete);
        }

        return back()->with('success', 'User deleted.');
    }

    // Companies
    public function companies()
    {
        $companies = Company::withCount('representatives')->get();

        return view('admin.companies', compact('companies'));
    }

    public function storeCompany(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'registration_no' => 'nullable|string|max:50',
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email',
            'person_in_charge' => 'nullable|string|max:100',
        ]);
        Company::create($validated);

        return back()->with('success', 'Company added.');
    }

    public function showCompany(Company $company)
    {
        $company->load('representatives');
        $companyUserIds = $company->representatives->pluck('id');

        $vehicles = $companyUserIds->isEmpty()
            ? collect()
            : Vehicle::whereIn('user_id', $companyUserIds)
                ->with('owner')
                ->orderBy('plate_number')
                ->get();

        $invoices = $companyUserIds->isEmpty()
            ? collect()
            : Invoice::where('status', '!=', 'void')
                ->whereHas('jobCard.appointment', fn ($q) => $q->whereIn('user_id', $companyUserIds))
                ->with(['jobCard.vehicle', 'jobCard.appointment.user', 'payments'])
                ->orderByRaw("CASE WHEN status IN ('unpaid', 'partial') THEN 0 ELSE 1 END")
                ->orderByRaw('COALESCE(due_date, created_at) ASC')
                ->get();

        $openInvoices = $invoices->whereIn('status', ['unpaid', 'partial'])->values();

        $totalBilled = round((float) $invoices->sum('total'), 2);
        $totalPaid = round((float) $invoices->sum('amount_paid'), 2);
        $outstandingBalance = round((float) $openInvoices->sum(fn ($inv) => $inv->balance), 2);
        $today = now()->startOfDay();
        $overdueBalance = round((float) $openInvoices->filter(function ($inv) use ($today) {
            $due = $inv->due_date ? $inv->due_date->copy()->startOfDay() : $inv->created_at->copy()->startOfDay();

            return $due->lt($today);
        })->sum(fn ($inv) => $inv->balance), 2);

        return view('admin.company-show', compact(
            'company',
            'vehicles',
            'invoices',
            'openInvoices',
            'totalBilled',
            'totalPaid',
            'outstandingBalance',
            'overdueBalance'
        ));
    }

    public function batchPayment(Request $request, Company $company)
    {
        $validated = $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer|exists:invoices,id',
            'method' => 'required|in:cash,duitnow_qr,bank_transfer,card,ewallet,online',
            'reference_no' => 'nullable|string|max:100',
            'paid_at' => 'nullable|date',
            'amount' => 'nullable|numeric|min:0.01',
            'notes' => 'nullable|string|max:255',
        ]);

        $companyUserIds = User::where('company_id', $company->id)->pluck('id');

        try {
            $result = DB::transaction(function () use ($request, $validated, $company, $companyUserIds) {
                $lockedInvoices = Invoice::whereIn('id', $validated['invoice_ids'])
                    ->orderByRaw('COALESCE(due_date, created_at) ASC')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->with('jobCard.appointment')
                    ->get();

                if ($lockedInvoices->isEmpty()) {
                    throw new \InvalidArgumentException('No valid invoices selected for settlement.');
                }

                foreach ($lockedInvoices as $inv) {
                    $ownerId = $inv->jobCard?->appointment?->user_id;
                    if (! $ownerId || ! $companyUserIds->contains($ownerId)) {
                        throw new \InvalidArgumentException('One or more selected invoices do not belong to this company.');
                    }

                    if (! in_array($inv->status, ['unpaid', 'partial'], true) || (float) $inv->balance <= 0) {
                        throw new \InvalidArgumentException("Invoice {$inv->invoice_number} is not open for payment.");
                    }
                }

                $selectedBalance = round((float) $lockedInvoices->sum(fn ($i) => $i->balance), 2);
                $lumpSum = $request->filled('amount')
                    ? round((float) $request->input('amount'), 2)
                    : $selectedBalance;

                if ($lumpSum > $selectedBalance + 0.001) {
                    throw new \InvalidArgumentException(
                        'Payment amount (RM '.number_format($lumpSum, 2).') exceeds the combined balance of selected invoices (RM '.number_format($selectedBalance, 2).').'
                    );
                }

                $remaining = $lumpSum;
                $allocatedTotal = 0.0;
                $settledNumbers = [];
                $batchNote = trim(($validated['notes'] ?? '')." [Batch settlement — {$company->name}]");

                foreach ($lockedInvoices as $inv) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $alloc = round(min($remaining, (float) $inv->balance), 2);
                    if ($alloc <= 0) {
                        continue;
                    }

                    Payment::create([
                        'invoice_id' => $inv->id,
                        'amount' => $alloc,
                        'method' => $validated['method'],
                        'reference_no' => $validated['reference_no'] ?? null,
                        'paid_at' => $validated['paid_at'] ?? now(),
                        'recorded_by' => auth()->id(),
                        'notes' => $batchNote,
                    ]);

                    $inv->recalculate();
                    $settledNumbers[] = $inv->invoice_number;
                    $allocatedTotal = round($allocatedTotal + $alloc, 2);
                    $remaining = round($remaining - $alloc, 2);
                }

                ActivityLog::record(
                    'company.batch_payment',
                    'Recorded batch payment of RM '.number_format($allocatedTotal, 2).' across '.count($settledNumbers)." invoice(s) for {$company->name}: ".implode(', ', $settledNumbers),
                    $company
                );

                return [
                    'count' => count($settledNumbers),
                    'total' => $allocatedTotal,
                    'numbers' => $settledNumbers,
                ];
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($companyUserIds->isNotEmpty()) {
            Notification::sendToMany(
                $companyUserIds,
                'Fleet Payment Recorded',
                'Batch payment of RM '.number_format($result['total'], 2)." recorded across {$result['count']} invoice(s).",
                '/client/invoices'
            );
        }

        return back()->with('success', 'Batch payment of RM '.number_format($result['total'], 2)." recorded across {$result['count']} invoice(s).");
    }

    public function companyStatementPdf(Request $request, Company $company)
    {
        $companyUserIds = User::where('company_id', $company->id)->pluck('id');
        $vehicles = $companyUserIds->isEmpty()
            ? collect()
            : Vehicle::whereIn('user_id', $companyUserIds)->with('owner')->orderBy('plate_number')->get();
        $vehicleIds = $vehicles->pluck('id');

        $month = (string) $request->input('month', 'all');

        $historyQuery = $vehicleIds->isEmpty()
            ? ServiceHistory::whereRaw('1 = 0')
            : ServiceHistory::whereIn('vehicle_id', $vehicleIds)->with(['vehicle', 'jobCard']);

        $invoicesQuery = $companyUserIds->isEmpty()
            ? Invoice::whereRaw('1 = 0')
            : Invoice::where('status', '!=', 'void')
                ->whereHas('jobCard.appointment', fn ($q) => $q->whereIn('user_id', $companyUserIds))
                ->with(['jobCard.vehicle', 'jobCard.appointment.user', 'payments']);

        if ($month !== 'all') {
            try {
                $period = Carbon::createFromFormat('Y-m', $month);
                $historyQuery->whereBetween('service_date', [
                    $period->copy()->startOfMonth()->toDateString(),
                    $period->copy()->endOfMonth()->toDateString(),
                ]);
                $invoicesQuery->whereBetween('created_at', [
                    $period->copy()->startOfMonth()->startOfDay(),
                    $period->copy()->endOfMonth()->endOfDay(),
                ]);
            } catch (\Exception $e) {
                $month = 'all';
            }
        }

        $serviceHistory = $historyQuery->latest('service_date')->get();
        $invoices = $invoicesQuery->latest()->get();

        $totalSpent = (float) $serviceHistory->sum('cost');
        if ($totalSpent == 0 && $invoices->isNotEmpty()) {
            $totalSpent = (float) $invoices->sum('total');
        }

        $totalInvoiced = (float) $invoices->sum('total');
        $totalPaid = (float) $invoices->sum('amount_paid');
        $outstandingBalance = (float) $invoices->sum(fn ($i) => $i->balance);
        $totalServices = $serviceHistory->count();

        $vehicleSummary = $vehicles->map(function ($vehicle) use ($serviceHistory, $invoices) {
            $vHistory = $serviceHistory->where('vehicle_id', $vehicle->id);
            $vInvoices = $invoices->filter(fn ($inv) => $inv->jobCard?->vehicle_id === $vehicle->id);
            $spend = (float) $vHistory->sum('cost');
            if ($spend == 0 && $vInvoices->isNotEmpty()) {
                $spend = (float) $vInvoices->sum('total');
            }

            return [
                'vehicle' => $vehicle,
                'service_count' => $vHistory->count(),
                'total_spend' => $spend,
                'last_service' => $vHistory->sortByDesc('service_date')->first()?->service_date,
            ];
        })->sortByDesc('total_spend')->values();

        $pdf = Pdf::loadView('client.statement-pdf', compact(
            'company',
            'vehicles',
            'serviceHistory',
            'invoices',
            'totalSpent',
            'totalInvoiced',
            'totalPaid',
            'outstandingBalance',
            'totalServices',
            'vehicleSummary',
            'month'
        ))->setPaper('a4', 'portrait');

        $safeName = Str::slug($company->name ?: 'Corporate-Fleet');

        return $pdf->download("Fleet-Statement-{$safeName}-{$month}.pdf");
    }

    // Job Types
    public function jobTypes()
    {
        $jobTypes = JobType::cachedAll();

        return view('admin.job-types', compact('jobTypes'));
    }

    public function storeJobType(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'category' => 'required|string|max:50',
            'estimated_minutes' => 'required|integer|min:5',
            'base_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'interval_km' => 'nullable|integer|min:1',
            'interval_months' => 'nullable|integer|min:1',
        ]);
        JobType::create($validated);

        return back()->with('success', 'Job type added.');
    }

    public function updateJobType(Request $request, JobType $jobType)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'category' => 'required|string|max:50',
            'estimated_minutes' => 'required|integer|min:1',
            'base_price' => 'required|numeric|min:0',
            'interval_km' => 'nullable|integer|min:1',
            'interval_months' => 'nullable|integer|min:1',
        ]);

        $oldPrice = $jobType->base_price;
        $jobType->update($request->only([
            'name', 'category', 'estimated_minutes', 'base_price', 'description',
            'interval_km', 'interval_months',
        ]));

        if ((float) $oldPrice !== (float) $request->base_price) {
            ActivityLog::record(
                'pricing.changed',
                "Changed price of '{$jobType->name}' from RM".number_format($oldPrice, 2).' to RM'.number_format($request->base_price, 2),
                $jobType
            );
        }

        return back()->with('success', 'Job type updated.');
    }

    public function deleteJobType(JobType $jobType)
    {
        $jobType->delete();

        return back()->with('success', 'Job type deleted.');
    }

    public function updateSpecialties(Request $request, User $user)
    {
        $request->validate([
            'specialties' => 'nullable|array',
            'specialties.*' => 'exists:job_types,id',
        ]);

        $user->update(['specialties' => $request->specialties ?? []]);

        return back()->with('success', 'Staff specialties updated.');
    }

    /**
     * Assign a staff sub-role and specific permissions (e.g. Accountant +
     * Inventory Manager) independently from the full profile edit form.
     */
    public function updateRole(Request $request, User $user)
    {
        $request->validate([
            'staff_role' => 'nullable|string|in:mechanic,accountant,inventory_manager,front_desk',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|in:inventory.manage,pricing.manage,invoice.manage,job_cards.manage_all',
        ]);

        $user->update([
            'staff_role' => $request->staff_role,
            'permissions' => $request->permissions ?? [],
        ]);

        return back()->with('success', 'Role & permissions updated.');
    }

    // Activity Log
    public function activityLog()
    {
        $logs = ActivityLog::with('user')->latest()->paginate(30);

        return view('admin.activity-log', compact('logs'));
    }

    /**
     * Prediction Engine Proofreading & Audit Workspace.
     * Allows workshop administrators and academic reviewers to transparently inspect
     * predictive telemetry, backtest accuracy metrics, review empirical derivations,
     * verify predictions, or override due dates with audit justifications.
     */
    public function proofreadPredictions(Request $request)
    {
        $predictionService = app(MaintenancePredictionService::class);

        // Run backtest evaluation
        $backtest = $predictionService->evaluate();

        // Get demand and procurement forecast
        $forecast = $predictionService->getDemandForecast(60);
        $offSeasonSavings = $predictionService->getOffSeasonSavingsAnalysis($forecast);

        // Check if migration has been executed
        $hasVerificationColumns = false;
        try {
            $hasVerificationColumns = Schema::hasColumn('maintenance_alerts', 'is_verified');
        } catch (\Throwable $e) {
            $hasVerificationColumns = false;
        }

        // Query all active predicted alerts with vehicle, owner, company, and optional verifier relations
        $withRelations = ['vehicle.owner.company', 'jobType'];
        if ($hasVerificationColumns) {
            $withRelations[] = 'verifier';
        }

        $query = MaintenanceAlert::with($withRelations)
            ->where('source', 'predicted');

        $statusFilter = $request->input('filter', 'all');
        if ($statusFilter === 'verified') {
            if ($hasVerificationColumns) {
                $query->where('is_verified', true);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($statusFilter === 'pending') {
            if ($hasVerificationColumns) {
                $query->where('is_verified', false);
            }
        } elseif ($statusFilter === 'overridden') {
            if ($hasVerificationColumns) {
                $query->where(function ($q) {
                    $q->whereNotNull('overridden_due_date')->orWhereNotNull('overridden_urgency');
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $search = trim((string) $request->input('search'));
        if ($search !== '') {
            $query->whereHas('vehicle', function ($q) use ($search) {
                $q->where('plate_number', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%");
            });
        }

        $alerts = $query->orderByRaw("CASE urgency WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")
            ->orderBy('predicted_due_date')
            ->paginate(25)
            ->withQueryString();

        $totalPredictions = MaintenanceAlert::where('source', 'predicted')->count();
        $verifiedCount = 0;
        $pendingCount = $totalPredictions;
        $overriddenCount = 0;

        if ($hasVerificationColumns) {
            try {
                $verifiedCount = MaintenanceAlert::where('source', 'predicted')->where('is_verified', true)->count();
                $pendingCount = MaintenanceAlert::where('source', 'predicted')->where('is_verified', false)->count();
                $overriddenCount = MaintenanceAlert::where('source', 'predicted')->where(function ($q) {
                    $q->whereNotNull('overridden_due_date')->orWhereNotNull('overridden_urgency');
                })->count();
            } catch (\Throwable $e) {
                $verifiedCount = 0;
                $pendingCount = $totalPredictions;
                $overriddenCount = 0;
            }
        }

        $stats = [
            'total_predictions' => $totalPredictions,
            'verified_count' => $verifiedCount,
            'pending_count' => $pendingCount,
            'overridden_count' => $overriddenCount,
        ];

        return view('admin.predictions.proofread', compact(
            'alerts', 'backtest', 'forecast', 'offSeasonSavings', 'stats', 'statusFilter', 'search', 'hasVerificationColumns'
        ));
    }

    /**
     * Mark a prediction as human-verified and accurate.
     */
    public function verifyPrediction(Request $request, MaintenanceAlert $alert)
    {
        $hasVerificationColumns = false;
        try {
            $hasVerificationColumns = Schema::hasColumn('maintenance_alerts', 'is_verified');
        } catch (\Throwable $e) {
        }

        if (! $hasVerificationColumns) {
            return back()->with('error', 'Database migration required: please run "php artisan migrate" in your terminal first to activate prediction verification.');
        }

        $alert->update([
            'is_verified' => true,
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'admin_notes' => $request->input('admin_notes') ?: 'Confirmed accurate by workshop administrator after telemetry audit.',
        ]);

        ActivityLog::record(
            'prediction.verified',
            "Administrator verified prediction for vehicle {$alert->vehicle?->plate_number} ({$alert->alert_type})"
        );

        return back()->with('success', "Prediction for {$alert->vehicle?->plate_number} successfully verified.");
    }

    /**
     * Override / adjust a predicted due date or urgency with justification note.
     */
    public function adjustPrediction(Request $request, MaintenanceAlert $alert)
    {
        $hasVerificationColumns = false;
        try {
            $hasVerificationColumns = Schema::hasColumn('maintenance_alerts', 'is_verified');
        } catch (\Throwable $e) {
        }

        if (! $hasVerificationColumns) {
            return back()->with('error', 'Database migration required: please run "php artisan migrate" in your terminal first to activate prediction parameter overrides.');
        }

        $request->validate([
            'overridden_due_date' => 'nullable|date',
            'overridden_urgency' => 'nullable|in:low,medium,high',
            'admin_notes' => 'required|string|max:1000',
        ]);

        $alert->update([
            'overridden_due_date' => $request->overridden_due_date ?: null,
            'overridden_urgency' => $request->overridden_urgency ?: null,
            'admin_notes' => $request->admin_notes,
            'is_verified' => true,
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        ActivityLog::record(
            'prediction.adjusted',
            "Administrator adjusted prediction for vehicle {$alert->vehicle?->plate_number}: {$request->admin_notes}"
        );

        return back()->with('success', "Prediction parameters adjusted and verified for {$alert->vehicle?->plate_number}.");
    }

    /**
     * Auto-draft a Purchase Order from the predictive shortfall forecast with off-season discount support.
     */
    public function draftForecastPurchaseOrder(Request $request)
    {
        $request->validate([
            'spare_part_id' => 'required|exists:spare_parts,id',
            'quantity' => 'required|integer|min:1',
            'unit_cost' => 'nullable|numeric|min:0.01',
            'is_off_season' => 'nullable|boolean',
        ]);

        $part = SparePart::findOrFail($request->spare_part_id);
        $supplier = Supplier::where('name', $part->supplier_name)->first()
            ?? Supplier::first();

        $unitCost = $request->unit_cost ?: (float) $part->unit_price;
        $isOffSeason = (bool) $request->input('is_off_season', false);

        $notes = $isOffSeason
            ? 'Auto-drafted: Locked in Off-Season Supplier Discount (RM '.number_format($unitCost, 2).'/unit vs regular RM '.number_format($part->unit_price, 2).').'
            : 'Auto-drafted from Predictive Maintenance Demand Forecast shortfall analysis.';

        $po = PurchaseOrder::create([
            'supplier_id' => $supplier?->id,
            'spare_part_id' => $part->id,
            'quantity' => $request->quantity,
            'unit_cost' => $unitCost,
            'status' => 'draft',
            'auto_generated' => true,
            'notes' => $notes,
            'created_by' => auth()->id(),
        ]);

        ActivityLog::record(
            'purchase_order.auto_drafted',
            "Auto-drafted PO #{$po->id} for {$part->name} ({$request->quantity} units) ".($isOffSeason ? 'with Off-Season Discount' : '')
        );

        $savedMsg = $isOffSeason ? ' with locked-in off-season discount rate (RM '.number_format($unitCost, 2).'/unit)' : '';

        return redirect('/admin/purchase-orders')
            ->with('success', "Purchase Order #{$po->id} auto-drafted for {$part->name} ({$request->quantity} units){$savedMsg}.");
    }
}
