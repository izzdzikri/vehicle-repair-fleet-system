<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAppointmentRequest;
use App\Mail\AppointmentStatusMail;
use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\JobType;
use App\Models\Notification;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $search = trim((string) $request->input('search'));
        $folder = in_array($request->input('folder'), ['today', 'upcoming', 'past'], true)
            ? (string) $request->input('folder')
            : '';
        $type = in_array($request->input('type'), ['walkin', 'corporate', 'individual'], true)
            ? (string) $request->input('type')
            : '';
        $rawMonth = trim((string) $request->input('month'));
        $month = preg_match('/^\d{4}-\d{2}$/', $rawMonth) ? $rawMonth : '';
        $sort = in_array($request->input('sort'), ['latest', 'date_asc', 'date_desc', 'status'], true)
            ? (string) $request->input('sort')
            : 'latest';
        $isWorkshop = in_array($user->role, ['admin', 'coordinator'], true);
        $perPage = 15;
        $today = today()->toDateString();

        if ($isWorkshop) {
            $base = Appointment::query();
        } elseif ($user->role === 'corporate') {
            abort_unless($user->company_id, 403, 'Your corporate account has not been assigned to a company.');
            $companyUserIds = User::where('company_id', $user->company_id)->pluck('id');
            $base = Appointment::whereIn('appointments.user_id', $companyUserIds);
        } else {
            $base = Appointment::where('appointments.user_id', $user->id);
        }

        $applySearch = function ($query) use ($search) {
            if ($search === '') {
                return;
            }
            $query->where(function ($q) use ($search) {
                $q->where('appointments.service_type', 'like', "%{$search}%")
                    ->orWhere('appointments.walkin_name', 'like', "%{$search}%")
                    ->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        };

        $countScope = clone $base;
        $applySearch($countScope);
        $counts = (clone $countScope)
            ->leftJoin('users as apt_users', 'appointments.user_id', '=', 'apt_users.id')
            ->selectRaw("
                count(*) as all_count,
                sum(case when appointments.status = 'pending' then 1 else 0 end) as pending_cnt,
                sum(case when appointments.status = 'confirmed' then 1 else 0 end) as confirmed_cnt,
                sum(case when appointments.status = 'completed' then 1 else 0 end) as completed_cnt,
                sum(case when appointments.status = 'cancelled' then 1 else 0 end) as cancelled_cnt,
                sum(case when date(appointments.date) = ? then 1 else 0 end) as today_cnt,
                sum(case when date(appointments.date) > ? then 1 else 0 end) as upcoming_cnt,
                sum(case when date(appointments.date) < ? then 1 else 0 end) as past_cnt,
                sum(case when appointments.is_walkin = 1 then 1 else 0 end) as walkin_cnt,
                sum(case when appointments.is_walkin = 0 and apt_users.role = 'corporate' then 1 else 0 end) as corporate_cnt,
                sum(case when appointments.is_walkin = 0 and (apt_users.id is null or apt_users.role != 'corporate') then 1 else 0 end) as individual_cnt
            ", [$today, $today, $today])->first();

        $statusCounts = [
            'all' => (int) ($counts->all_count ?? 0),
            'pending' => (int) ($counts->pending_cnt ?? 0),
            'confirmed' => (int) ($counts->confirmed_cnt ?? 0),
            'completed' => (int) ($counts->completed_cnt ?? 0),
            'cancelled' => (int) ($counts->cancelled_cnt ?? 0),
        ];

        $explorerCounts = [
            'today' => (int) ($counts->today_cnt ?? 0),
            'upcoming' => (int) ($counts->upcoming_cnt ?? 0),
            'past' => (int) ($counts->past_cnt ?? 0),
            'walkin' => (int) ($counts->walkin_cnt ?? 0),
            'corporate' => (int) ($counts->corporate_cnt ?? 0),
            'individual' => (int) ($counts->individual_cnt ?? 0),
        ];

        $monthFolders = $isWorkshop
            ? (clone $base)
                ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, COUNT(*) as total")
                ->whereNotNull('date')
                ->groupBy('ym')
                ->orderByDesc('ym')
                ->limit(12)
                ->get()
            : collect();

        $query = (clone $base)->with(['vehicle.owner.company', 'user.company', 'jobCard']);
        if ($request->status) {
            $query->where('status', $request->status);
        }
        if ($folder === 'today') {
            $query->whereDate('date', $today);
        } elseif ($folder === 'upcoming') {
            $query->whereDate('date', '>', $today);
        } elseif ($folder === 'past') {
            $query->whereDate('date', '<', $today);
        }

        if ($type === 'walkin') {
            $query->where('is_walkin', true);
        } elseif ($type === 'corporate') {
            $query->where('is_walkin', false)
                ->whereHas('user', fn ($u) => $u->where('role', 'corporate'));
        } elseif ($type === 'individual') {
            $query->where('is_walkin', false)->where(function ($q) {
                $q->whereNull('user_id')
                    ->orWhereHas('user', fn ($u) => $u->where('role', '!=', 'corporate'));
            });
        }

        if ($month !== '') {
            $query->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$month]);
        }

        $applySearch($query);

        if ($sort === 'date_asc') {
            $query->orderBy('date', 'asc')->orderBy('time', 'asc');
        } elseif ($sort === 'date_desc') {
            $query->orderBy('date', 'desc')->orderBy('time', 'desc');
        } elseif ($sort === 'status') {
            $query->orderByRaw("FIELD(status, 'pending', 'confirmed', 'completed', 'cancelled')")->latest('id');
        } else {
            $query->latest();
        }

        $appointments = $query->paginate($perPage)->withQueryString();

        $capacity = $user->role === 'admin' ? (int) Setting::get('daily_appointment_capacity', 20) : null;

        return view('appointments.index', compact(
            'appointments',
            'search',
            'statusCounts',
            'capacity',
            'folder',
            'type',
            'month',
            'sort',
            'explorerCounts',
            'monthFolders',
        ));
    }

    public function show(Appointment $appointment)
    {
        $user = auth()->user();

        if (! in_array($user->role, ['admin', 'coordinator'])) {
            $this->authorizeAppointmentAccess($appointment, $user);
        }

        $appointment->load(['vehicle.owner.company', 'user.company', 'jobCard']);

        if (in_array($user->role, ['admin', 'coordinator'])) {
            session(['viewed_appointment_'.$appointment->id => true]);
        }

        return view('appointments.show', compact('appointment'));
    }

    // ----------------------------------------------------------------
    // Today's Service Queue — Walk-in vs Booked priority
    // ----------------------------------------------------------------

    public function queue()
    {
        $appointments = Appointment::with(['vehicle.owner.company', 'user.company', 'jobCard.staff'])
            ->where('date', today()->toDateString())
            ->where('status', 'confirmed')
            ->get()
            ->sortBy(function ($apt) {
                $priorityWeight = $apt->is_walkin ? 1 : 0;
                $timeKey = $apt->is_walkin
                    ? $apt->created_at->format('H:i:s')
                    : substr($apt->time, 0, 8);

                return $priorityWeight.'_'.$timeKey;
            })
            ->values();

        $dailyCapacity = (int) Setting::get('daily_appointment_capacity', 25);
        $totalBooked = $appointments->count();
        $activeInBay = JobCard::whereIn('current_stage', ['diagnosing', 'awaiting_approval', 'waiting_parts', 'repairing', 'quality_check'])->count();
        $completedToday = JobCard::where('current_stage', 'completed')
            ->whereDate('completed_at', today())
            ->count();
        $capacityPercent = $dailyCapacity > 0 ? min(100, round(($totalBooked / $dailyCapacity) * 100)) : 0;
        $availableSlots = max(0, $dailyCapacity - $totalBooked);

        $stats = [
            'capacity' => $dailyCapacity,
            'total_booked' => $totalBooked,
            'active_in_bay' => $activeInBay,
            'completed_today' => $completedToday,
            'available_slots' => $availableSlots,
            'utilization_rate' => $capacityPercent,
        ];

        return view('appointments.queue', compact('appointments', 'stats'));
    }

    // ----------------------------------------------------------------
    // Customer booking (individual / corporate)
    // ----------------------------------------------------------------

    public function create()
    {
        $user = auth()->user();

        if ($user->status === 'inactive') {
            return redirect()->back()->with('error',
                'Your account is inactive. Contact the administrator to reactivate.');
        }

        if ($user->role === 'corporate') {
            abort_unless($user->company_id, 403, 'Your corporate account has not been assigned to a company.');
            $companyUserIds = User::where('company_id', $user->company_id)->pluck('id');
            $vehicles = Vehicle::whereIn('user_id', $companyUserIds)->orderBy('plate_number')->get();
        } else {
            $vehicles = Vehicle::where('user_id', $user->id)->orderBy('plate_number')->get();
        }

        return view('appointments.create', compact('vehicles'));
    }

    public function store(StoreAppointmentRequest $request)
    {
        $user = auth()->user();

        if ($user->isSecondaryPic()) {
            return redirect()->back()->with('error',
                'Secondary (Viewer) PIC cannot make bookings. Contact your Primary PIC.');
        }
        if ($user->status === 'inactive') {
            return redirect()->back()->with('error',
                'Your account is inactive. You cannot make bookings.');
        }

        $request->validate([
            'vehicle_id' => 'required|exists:vehicles,id',
            'date' => 'required|date|after:today',
            'time' => 'required',
            'service_type' => 'required|string|max:100',
        ]);

        $vehicle = Vehicle::findOrFail($request->vehicle_id);

        if ($user->role === 'corporate') {
            abort_unless($user->company_id, 403, 'Your corporate account has not been assigned to a company.');
            $companyUserIds = User::where('company_id', $user->company_id)->pluck('id');
            abort_unless($companyUserIds->contains($vehicle->user_id), 403,
                'You can only book appointments for vehicles in your company fleet.');
        } else {
            abort_unless($vehicle->user_id === $user->id, 403,
                'You can only book appointments for your own vehicles.');
        }

        // Prevent double booking the same vehicle on the same date
        $alreadyBooked = Appointment::where('vehicle_id', $request->vehicle_id)
            ->whereDate('date', $request->date)
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($alreadyBooked) {
            return back()->with('error',
                'This vehicle already has a scheduled appointment on this date.')->withInput();
        }

        // Daily booking capacity check with atomic transaction lock
        try {
            $appointment = DB::transaction(function () use ($user, $request) {
                $capacity = (int) Setting::get('daily_appointment_capacity', 20);
                $existingCount = Appointment::whereDate('date', $request->date)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->count();

                if ($existingCount >= $capacity) {
                    throw new \OverflowException('Sorry, this date is fully booked. Please choose another date.');
                }

                return Appointment::create([
                    'user_id' => $user->id,
                    'vehicle_id' => $request->vehicle_id,
                    'date' => $request->date,
                    'time' => $request->time,
                    'service_type' => $request->service_type,
                    'notes' => $request->notes,
                    'status' => 'pending',
                    'is_walkin' => false,
                ]);
            });
        } catch (\OverflowException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $this->notifyStatus($appointment, 'Submitted');

        $redirect = $user->role === 'corporate'
            ? '/client/dashboard'
            : '/customer/dashboard';

        return redirect($redirect)->with('success', 'Appointment booked successfully.');
    }

    // ----------------------------------------------------------------
    // Walk-in appointment (admin / staff only)
    // ----------------------------------------------------------------

    public function walkinCreate()
    {
        $vehicles = Vehicle::with('owner')->orderBy('plate_number')->get();

        $latestWalkins = Appointment::where('is_walkin', true)
            ->whereNotNull('vehicle_id')
            ->latest('id')
            ->get()
            ->unique('vehicle_id')
            ->keyBy('vehicle_id');

        $vehicleDirectory = $vehicles->map(function (Vehicle $v) use ($latestWalkins) {
            $lastWalkin = $latestWalkins->get($v->id);

            return [
                'id' => $v->id,
                'plate_number' => $v->plate_number,
                'normalized_plate' => strtoupper((string) preg_replace('/\s+/', '', $v->plate_number)),
                'brand' => $v->brand ?? '',
                'model' => $v->model ?? '',
                'year' => $v->year ? (string) $v->year : '',
                'mileage' => (int) ($v->mileage ?? 0),
                'owner_name' => $v->owner?->name ?? $lastWalkin?->walkin_name ?? '',
                'owner_contact' => $v->owner?->contact_no ?? $lastWalkin?->walkin_contact ?? '',
            ];
        })->values();

        $staff = User::where('role', 'staff')
            ->where('status', 'active')
            ->withCount(['jobCards as active_jobs_count' => fn ($q) => $q->where('current_stage', '!=', 'completed')])
            ->orderBy('name')
            ->get();

        $jobTypes = JobType::orderBy('category')->orderBy('name')->get();
        $occupiedBays = JobCard::with('vehicle:id,plate_number')
            ->where('current_stage', '!=', 'completed')
            ->whereNotNull('bay_number')
            ->get()
            ->mapWithKeys(fn ($j) => [$j->bay_number => $j->vehicle?->plate_number ?? ('#'.$j->id)]);
        $canInstantDispatch = in_array(auth()->user()->role, ['admin', 'coordinator'], true)
            || auth()->user()->hasPermission('job_cards.manage_all');

        return view('appointments.walkin-create', compact(
            'vehicles',
            'vehicleDirectory',
            'staff',
            'jobTypes',
            'occupiedBays',
            'canInstantDispatch'
        ));
    }

    public function walkinStore(Request $request)
    {
        $request->validate([
            'walkin_name' => 'required|string|max:100',
            'walkin_contact' => 'nullable|string|max:30',
            'service_type' => 'required|string|max:100',
            'date' => 'required|date',
            'time' => 'required',
            'notes' => 'nullable|string',
            'plate_number' => 'required|string|max:20',
            'brand' => 'nullable|string|max:60',
            'model' => 'nullable|string|max:60',
            'year' => 'nullable|integer|min:1970|max:'.(date('Y') + 1),
            'odometer_in' => 'nullable|integer|min:0|max:2000000',
            'bay_number' => 'nullable|string|max:40',
            'dispatch_now' => 'nullable|boolean',
            'staff_id' => 'required_if:dispatch_now,1|nullable|exists:users,id',
            'job_type_id' => 'nullable|exists:job_types,id',
        ]);

        $dispatchNow = $request->boolean('dispatch_now');

        if ($dispatchNow) {
            $canInstantDispatch = in_array(auth()->user()->role, ['admin', 'coordinator'], true)
                || auth()->user()->hasPermission('job_cards.manage_all');
            abort_unless($canInstantDispatch, 403, 'You do not have permission to dispatch job cards directly.');

            $assignedMechanic = User::where('id', $request->staff_id)
                ->where('role', 'staff')
                ->where('status', 'active')
                ->first();

            if (! $assignedMechanic) {
                return back()
                    ->withErrors(['staff_id' => 'Please select an active workshop mechanic.'])
                    ->withInput();
            }
        }

        try {
            $result = DB::transaction(function () use ($request, $dispatchNow) {
                $capacity = (int) Setting::get('daily_appointment_capacity', 20);
                $existingCount = Appointment::whereDate('date', $request->date)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->count();

                if ($existingCount >= $capacity) {
                    throw new \OverflowException('Workshop daily capacity reached for this date.');
                }

                $plate = strtoupper(trim($request->plate_number));
                $compactPlate = preg_replace('/\s+/', '', $plate);
                $vehicle = Vehicle::where('plate_number', $plate)
                    ->orWhereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$compactPlate])
                    ->first();

                if (! $vehicle) {
                    $vehicle = Vehicle::create([
                        'user_id' => null,
                        'plate_number' => $plate,
                        'brand' => $request->filled('brand') ? $request->brand : 'Unknown',
                        'model' => $request->filled('model') ? $request->model : 'Unknown',
                        'year' => $request->filled('year') ? (int) $request->year : (int) date('Y'),
                        'mileage' => (int) ($request->input('odometer_in') ?? 0),
                    ]);
                } else {
                    $vehicleUpdates = [];
                    if (! $vehicle->brand && $request->filled('brand')) {
                        $vehicleUpdates['brand'] = $request->brand;
                    }
                    if (! $vehicle->model && $request->filled('model')) {
                        $vehicleUpdates['model'] = $request->model;
                    }
                    if (! $vehicle->year && $request->filled('year')) {
                        $vehicleUpdates['year'] = $request->year;
                    }
                    if ($request->filled('odometer_in') && (int) $request->odometer_in > (int) $vehicle->mileage) {
                        $vehicleUpdates['mileage'] = (int) $request->odometer_in;
                    }
                    if (! empty($vehicleUpdates)) {
                        $vehicle->update($vehicleUpdates);
                    }
                }

                $appointment = Appointment::create([
                    'user_id' => null,
                    'vehicle_id' => $vehicle->id,
                    'date' => $request->date,
                    'time' => $request->time,
                    'service_type' => $request->service_type,
                    'notes' => $request->notes,
                    'status' => 'confirmed',
                    'is_walkin' => true,
                    'walkin_name' => $request->walkin_name,
                    'walkin_contact' => $request->walkin_contact,
                ]);

                $jobCard = null;
                if ($dispatchNow) {
                    $estimatedCompletion = null;
                    if ($request->filled('job_type_id')) {
                        $jobType = JobType::find($request->job_type_id);
                        if ($jobType) {
                            $estimatedCompletion = now()->addMinutes($jobType->estimated_minutes);
                        }
                    }

                    $jobCard = JobCard::create([
                        'appointment_id' => $appointment->id,
                        'vehicle_id' => $vehicle->id,
                        'staff_id' => $request->staff_id,
                        'job_type_id' => $request->input('job_type_id'),
                        'current_stage' => 'received',
                        'diagnosis' => $request->notes,
                        'odometer_in' => $request->input('odometer_in'),
                        'bay_number' => $request->input('bay_number'),
                        'estimated_completion' => $estimatedCompletion,
                    ]);
                }

                return [
                    'appointment' => $appointment,
                    'vehicle' => $vehicle,
                    'jobCard' => $jobCard,
                ];
            });
        } catch (\OverflowException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $rolePrefix = match (auth()->user()->role) {
            'coordinator' => 'coordinator',
            'staff' => 'staff',
            default => 'admin',
        };

        if ($result['jobCard']) {
            $jobCard = $result['jobCard'];
            $vehicle = $result['vehicle'];

            Notification::send(
                $jobCard->staff_id,
                'New Job Assigned',
                "You've been assigned to ".($vehicle->plate_number ?? 'a vehicle').' ('.trim(($vehicle->brand ?? '').' '.($vehicle->model ?? '')).').',
                '/staff/job-cards/'.$jobCard->id
            );

            return redirect("/{$rolePrefix}/job-cards/{$jobCard->id}")
                ->with('success', "Walk-in appointment confirmed and Job Card #{$jobCard->id} dispatched immediately.");
        }

        $appointment = $result['appointment'];
        $redirect = ($rolePrefix === 'staff')
            ? '/staff/appointments/queue'
            : "/{$rolePrefix}/appointments/{$appointment->id}";

        return redirect($redirect)
            ->with('success', 'Walk-in appointment created and confirmed.');
    }

    // ----------------------------------------------------------------
    // Booking capacity (admin only)
    // ----------------------------------------------------------------

    public function updateCapacity(Request $request)
    {
        $request->validate([
            'daily_appointment_capacity' => 'required|integer|min:1|max:200',
        ]);

        Setting::set('daily_appointment_capacity', $request->daily_appointment_capacity);

        return back()->with('success', 'Booking capacity updated.');
    }

    // ----------------------------------------------------------------
    // Status actions (admin) — each notifies the customer by email + in-app
    // ----------------------------------------------------------------

    public function confirm(Appointment $appointment)
    {
        $appointment->update(['status' => 'confirmed']);
        $this->notifyStatus($appointment, 'Confirmed');

        return back()->with('success', 'Appointment confirmed.');
    }

    public function cancel(Appointment $appointment)
    {
        $appointment->update(['status' => 'cancelled']);
        $this->notifyStatus($appointment, 'Cancelled');

        return back()->with('success', 'Appointment cancelled.');
    }

    public function complete(Appointment $appointment)
    {
        $appointment->update(['status' => 'completed']);
        $this->notifyStatus($appointment, 'Completed');

        return back()->with('success', 'Appointment marked as completed.');
    }

    /**
     * Notify the registered customer (in-app + email) about a status
     * change. Walk-in customers (no user account) are skipped entirely.
     * Users without an email still get the in-app notification. Mail
     * failures never break the request.
     */
    private function notifyStatus(Appointment $appointment, string $label): void
    {
        if ($appointment->is_walkin) {
            return;
        }

        $appointment->load(['vehicle', 'user']);
        if (! $appointment->user) {
            return;
        }

        $prefix = $appointment->user->role === 'corporate' ? '/client' : '/customer';
        Notification::send(
            $appointment->user_id,
            "Appointment {$label}",
            "Your {$appointment->service_type} appointment on ".Carbon::parse($appointment->date)->format('d M Y')." has been {$label}.",
            "{$prefix}/appointments/{$appointment->id}"
        );

        if (! $appointment->user->email) {
            return;
        }

        try {
            Mail::to($appointment->user->email)->send(new AppointmentStatusMail($appointment, $label));
        } catch (\Throwable $e) {
            Log::warning('Appointment status email failed: '.$e->getMessage());
        }
    }

    private function authorizeAppointmentAccess(Appointment $appointment, $user): void
    {
        if ($user->role === 'corporate') {
            abort_unless($user->company_id, 403, 'Your corporate account has not been assigned to a company.');
            $companyUserIds = User::where('company_id', $user->company_id)->pluck('id');
            abort_unless($companyUserIds->contains($appointment->user_id), 403,
                'You do not have access to this appointment.');

            return;
        }

        abort_unless($appointment->user_id === $user->id, 403,
            'You do not have access to this appointment.');
    }
}
