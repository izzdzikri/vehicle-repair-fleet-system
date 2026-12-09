<?php

namespace App\Http\Controllers;

use App\Mail\EstimateMail;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\JobType;
use App\Models\LabourCharge;
use App\Models\Notification;
use App\Models\ServiceHistory;
use App\Models\ServicePackage;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class JobCardController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $perPage = 15;

        // Remember the last-used stage tab across visits (e.g. via
        // sidebar navigation, not just browser back) so returning to
        // this page keeps you on the tab you were last looking at
        // instead of resetting to "All". The "All" tab always passes an
        // explicit stage=all so it can update/clear the remembered
        // value too, rather than being indistinguishable from a fresh
        // page load.
        if ($request->has('stage')) {
            session(['job_cards_filter_stage' => $request->query('stage')]);
            $activeStage = $request->query('stage');
        } else {
            $activeStage = session('job_cards_filter_stage', 'all');
        }
        $filterStage = $activeStage === 'all' ? null : $activeStage;

        $applySearch = function ($query) use ($search) {
            if ($search === '') {
                return;
            }
            $query->where(function ($q) use ($search) {
                $q->whereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', "%{$search}%"))
                    ->orWhereHas('staff', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        };

        // Stage tab counts, independent of pagination (single aggregate query).
        $countScope = JobCard::query();
        $applySearch($countScope);
        $rawCounts = (clone $countScope)
            ->selectRaw("
                count(*) as all_count,
                sum(case when current_stage = 'received' then 1 else 0 end) as received,
                sum(case when current_stage = 'diagnosing' then 1 else 0 end) as diagnosing,
                sum(case when current_stage = 'awaiting_approval' then 1 else 0 end) as awaiting_approval,
                sum(case when current_stage = 'waiting_parts' then 1 else 0 end) as waiting_parts,
                sum(case when current_stage = 'repairing' then 1 else 0 end) as repairing,
                sum(case when current_stage = 'quality_check' then 1 else 0 end) as quality_check,
                sum(case when current_stage = 'completed' then 1 else 0 end) as completed
            ")->first();

        $stageCounts = [
            'all' => (int) ($rawCounts->all_count ?? 0),
            'received' => (int) ($rawCounts->received ?? 0),
            'diagnosing' => (int) ($rawCounts->diagnosing ?? 0),
            'awaiting_approval' => (int) ($rawCounts->awaiting_approval ?? 0),
            'waiting_parts' => (int) ($rawCounts->waiting_parts ?? 0),
            'repairing' => (int) ($rawCounts->repairing ?? 0),
            'quality_check' => (int) ($rawCounts->quality_check ?? 0),
            'completed' => (int) ($rawCounts->completed ?? 0),
        ];

        $query = JobCard::with(['vehicle.owner.company', 'staff', 'appointment', 'jobType']);
        if ($filterStage) {
            $query->where('current_stage', $filterStage);
        }
        $applySearch($query);

        $jobs = $query->latest()->paginate($perPage)->withQueryString();

        return view('job-cards.index', compact('jobs', 'search', 'stageCounts', 'activeStage'));
    }

    public function create()
    {
        $appointments = Appointment::where('status', 'confirmed')
            ->whereDoesntHave('jobCard')
            ->with(['vehicle', 'user'])
            ->get();

        $staff = User::where('role', 'staff')
            ->where('status', 'active')
            ->get();
        $jobTypes = JobType::orderBy('category')->get();
        $occupiedBays = JobCard::with('vehicle:id,plate_number')
            ->where('current_stage', '!=', 'completed')
            ->whereNotNull('bay_number')
            ->get()
            ->mapWithKeys(fn ($j) => [$j->bay_number => $j->vehicle?->plate_number ?? ('#'.$j->id)]);

        return view('job-cards.create', compact('appointments', 'staff', 'jobTypes', 'occupiedBays'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'appointment_id' => 'nullable|exists:appointments,id',
            'staff_id' => 'required|exists:users,id',
            'odometer_in' => 'nullable|integer|min:0|max:2000000',
            'bay_number' => 'nullable|string|max:40',
        ]);

        // Walk-in job card: appointment_id may be null if created directly
        // from the walk-in appointment (which auto-confirms), but we still
        // require a vehicle_id in that case.
        $vehicleId = null;
        $appointmentId = $request->appointment_id;

        if ($appointmentId) {
            $appointment = Appointment::findOrFail($appointmentId);
            if ($appointment->jobCard()->exists()) {
                return back()->with('error', 'A job card already exists for this appointment.');
            }
            $vehicleId = $appointment->vehicle_id;
        } else {
            // Fallback: should not happen via normal flow, but guard anyway
            return back()->with('error', 'Please select an appointment.');
        }

        $estimatedCompletion = null;
        if ($request->job_type_id) {
            $jobType = JobType::find($request->job_type_id);
            if ($jobType) {
                $estimatedCompletion = now()->addMinutes($jobType->estimated_minutes);
            }
        }

        $jobCard = JobCard::create([
            'appointment_id' => $appointmentId,
            'vehicle_id' => $vehicleId,
            'staff_id' => $request->staff_id,
            'job_type_id' => $request->job_type_id,
            'current_stage' => 'received',
            'diagnosis' => $request->diagnosis,
            'odometer_in' => $request->input('odometer_in'),
            'bay_number' => $request->input('bay_number'),
            'estimated_completion' => $estimatedCompletion,
        ]);

        $vehicle = Vehicle::find($vehicleId);
        if ($request->filled('odometer_in') && $vehicle && (int) $request->odometer_in > (int) $vehicle->mileage) {
            $vehicle->update(['mileage' => (int) $request->odometer_in]);
        }
        Notification::send(
            $request->staff_id,
            'New Job Assigned',
            "You've been assigned to ".($vehicle->plate_number ?? 'a vehicle').' ('.($vehicle->brand ?? '').' '.($vehicle->model ?? '').').',
            '/staff/job-cards/'.$jobCard->id
        );

        $redirectUrl = auth()->user()->role === 'coordinator'
            ? '/coordinator/job-cards/'.$jobCard->id
            : '/admin/job-cards';

        return redirect($redirectUrl)->with('success', 'Job card created and assigned.');
    }

    public function show(JobCard $jobCard)
    {
        $jobCard->load(['vehicle.owner.company', 'staff', 'parts.sparePart', 'appointment.user', 'jobType', 'labourCharges', 'invoice', 'checkins.coordinator']);
        $spareParts = SparePart::where('stock', '>', 0)->orderBy('category')->get();
        $jobTypes = JobType::orderBy('category')->orderBy('name')->get();
        $servicePackages = ServicePackage::with('items.sparePart')
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
        $canEdit = $jobCard->canBeEditedBy(auth()->user());

        return view('job-cards.show', compact('jobCard', 'spareParts', 'jobTypes', 'servicePackages', 'canEdit'));
    }

    // ----------------------------------------------------------------
    // EDF (Earliest Deadline First) schedule board
    // ----------------------------------------------------------------

    public function schedule()
    {
        $jobs = JobCard::with(['vehicle', 'staff', 'jobType', 'appointment'])
            ->where('current_stage', '!=', 'completed')
            ->orderByRaw('estimated_completion IS NULL, estimated_completion ASC')
            ->get();

        $grouped = $jobs->groupBy(fn ($j) => $j->staff->name ?? 'Unassigned');
        $bayOccupancy = $jobs->whereNotNull('bay_number')->keyBy('bay_number');

        return view('job-cards.schedule', compact('jobs', 'grouped', 'bayOccupancy'));
    }

    // ----------------------------------------------------------------
    // Kanban board — drag-and-drop stage view
    // ----------------------------------------------------------------

    public function board()
    {
        $jobs = JobCard::with(['vehicle', 'staff', 'jobType'])
            ->orderByRaw('estimated_completion IS NULL, estimated_completion ASC')
            ->get();

        $stages = JobCard::STAGES;
        $grouped = collect($stages)->mapWithKeys(fn ($s) => [$s => $jobs->where('current_stage', $s)->values()]);

        return view('job-cards.board', compact('grouped', 'stages'));
    }

    /**
     * Central permission gate for all job-card WRITE actions below.
     * Viewing (show, board, schedule) stays open to every staff member —
     * only mutations are restricted to the assigned mechanic, admins,
     * coordinators, and anyone holding job_cards.manage_all.
     */
    private function assertCanEdit(Request $request, JobCard $jobCard): void
    {
        if ($jobCard->canBeEditedBy(auth()->user())) {
            return;
        }

        if ($request->wantsJson()) {
            abort(response()->json([
                'success' => false,
                'message' => 'This job card is assigned to another staff member. You can view it but not make changes.',
            ], 403));
        }

        abort(403, 'This job card is assigned to another staff member. You can view it but not make changes.');
    }

    public function updateStage(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        $request->validate([
            'current_stage' => 'required|in:received,diagnosing,awaiting_approval,waiting_parts,repairing,quality_check,completed',
        ]);

        $currentStage = $jobCard->current_stage;
        $targetStage = $request->current_stage;

        // Enforce valid workshop state transitions
        if ($currentStage !== $targetStage) {
            $allowedTransitions = [
                'received' => ['diagnosing'],
                'diagnosing' => ['awaiting_approval', 'waiting_parts', 'repairing'],
                'awaiting_approval' => ['diagnosing', 'waiting_parts', 'repairing'],
                'waiting_parts' => ['repairing', 'diagnosing', 'awaiting_approval'],
                'repairing' => ['waiting_parts', 'quality_check', 'awaiting_approval'],
                'quality_check' => ['completed', 'repairing'],
                'completed' => auth()->user()->role === 'admin' ? ['repairing', 'quality_check'] : [],
            ];

            $allowed = $allowedTransitions[$currentStage] ?? [];
            if (! in_array($targetStage, $allowed, true)) {
                $msg = "Invalid stage transition from '{$currentStage}' to '{$targetStage}'. Stages must follow the workshop workflow.";
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }

                return back()->with('error', $msg);
            }
        }

        // If an admin reopens a completed job, roll back service history and restore appointment status
        if ($currentStage === 'completed' && $targetStage !== 'completed') {
            ServiceHistory::where('job_card_id', $jobCard->id)->delete();
            if ($jobCard->appointment) {
                $jobCard->appointment->update(['status' => 'confirmed']);
            }
        }

        $jobCard->update([
            'current_stage' => $targetStage,
            'completed_at' => $targetStage === 'completed' ? now() : null,
        ]);

        if ($targetStage === 'completed') {
            ActivityLog::record(
                'job_card.completed',
                "Completed job card #{$jobCard->id} for ".($jobCard->vehicle->plate_number ?? '—'),
                $jobCard
            );

            // Mark appointment as completed too
            if ($jobCard->appointment) {
                $jobCard->appointment->update(['status' => 'completed']);
            }

            ServiceHistory::firstOrCreate(
                ['job_card_id' => $jobCard->id],
                [
                    'vehicle_id' => $jobCard->vehicle_id,
                    'service_date' => now()->toDateString(),
                    'description' => $jobCard->jobType->name
                                   ?? $jobCard->diagnosis
                                   ?? $jobCard->appointment->service_type
                                   ?? 'Service completed',
                    'cost' => $jobCard->total_cost,
                ]
            );
        }

        if ($targetStage === 'completed' || $currentStage === 'completed') {
            Cache::forget('admin_demand_forecast_and_savings_60');
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Stage updated.']);
        }

        return back()->with('success', 'Stage updated.');
    }

    /**
     * Save technician-filled symptom checklist + notes.
     */
    public function updateSymptoms(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        $request->validate([
            'symptoms' => 'nullable|array',
            'symptoms.*' => 'string|max:100',
            'diagnosis' => 'nullable|string|max:500',
            'odometer_in' => 'nullable|integer|min:0|max:2000000',
            'bay_number' => 'nullable|string|max:40',
            'technician_notes' => 'nullable|string|max:2000',
        ]);

        $data = [
            'symptoms' => $request->symptoms ?? [],
            'technician_notes' => $request->technician_notes,
        ];
        if ($request->has('diagnosis')) {
            $data['diagnosis'] = $request->input('diagnosis');
        }
        if ($request->has('odometer_in')) {
            $data['odometer_in'] = $request->input('odometer_in');
        }
        if ($request->has('bay_number')) {
            $data['bay_number'] = $request->input('bay_number');
        }

        $jobCard->update($data);

        if ($request->filled('odometer_in') && $jobCard->vehicle && (int) $request->odometer_in > (int) $jobCard->vehicle->mileage) {
            $jobCard->vehicle->update(['mileage' => (int) $request->odometer_in]);
        }

        return back()->with('success', 'Diagnosis updated.');
    }

    public function addPart(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        $request->validate([
            'spare_part_id' => 'required|exists:spare_parts,id',
            'quantity' => 'required|integer|min:1',
        ]);

        try {
            $deductedPart = DB::transaction(function () use ($jobCard, $request) {
                $lockedPart = SparePart::where('id', $request->spare_part_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $stockBefore = (int) $lockedPart->stock;
                if ($stockBefore < $request->quantity) {
                    throw new \InvalidArgumentException("Not enough stock. Available: {$stockBefore}");
                }

                $lockedPart->decrement('stock', $request->quantity);
                $stockAfter = $stockBefore - (int) $request->quantity;

                StockMovement::log(
                    $lockedPart,
                    'job_card_use',
                    -(int) $request->quantity,
                    $stockBefore,
                    $stockAfter,
                    (float) ($lockedPart->cost_price ?? 0),
                    'job_card',
                    $jobCard->id,
                    "Used on Job Card #{$jobCard->id}"
                );

                JobCardPart::create([
                    'job_card_id' => $jobCard->id,
                    'spare_part_id' => $lockedPart->id,
                    'quantity' => $request->quantity,
                    'unit_price' => $lockedPart->unit_price,
                    'unit_cost' => (float) ($lockedPart->cost_price ?? 0),
                ]);

                $partsCost = $jobCard->parts()->sum(DB::raw('quantity * unit_price'));
                $labourCost = $jobCard->labourCharges()->sum('charge');
                $jobCard->update(['total_cost' => $partsCost + $labourCost]);

                ActivityLog::record(
                    'job_card.part_added',
                    "Added {$request->quantity}x {$lockedPart->name} to Job #{$jobCard->id}.",
                    $jobCard
                );

                return $lockedPart;
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Added {$request->quantity}x {$deductedPart->name}. Stock deducted: {$deductedPart->fresh()->stock} remaining.");
    }

    public function removePart(Request $request, JobCard $jobCard, JobCardPart $jobCardPart)
    {
        $this->assertCanEdit($request, $jobCard);

        if ($jobCardPart->job_card_id !== $jobCard->id) {
            abort(404);
        }

        $partName = $jobCardPart->sparePart->name ?? 'Part';
        $qty = $jobCardPart->quantity;

        DB::transaction(function () use ($jobCard, $jobCardPart, $partName, $qty) {
            if ($jobCardPart->spare_part_id) {
                $lockedPart = SparePart::where('id', $jobCardPart->spare_part_id)
                    ->lockForUpdate()
                    ->first();
                if ($lockedPart) {
                    $stockBefore = (int) $lockedPart->stock;
                    $lockedPart->increment('stock', $qty);
                    $stockAfter = $stockBefore + (int) $qty;

                    StockMovement::log(
                        $lockedPart,
                        'job_card_return',
                        (int) $qty,
                        $stockBefore,
                        $stockAfter,
                        (float) ($lockedPart->cost_price ?? 0),
                        'job_card',
                        $jobCard->id,
                        "Returned from Job Card #{$jobCard->id}"
                    );
                }
            }

            $jobCardPart->delete();

            $partsCost = $jobCard->parts()->sum(DB::raw('quantity * unit_price'));
            $labourCost = $jobCard->labourCharges()->sum('charge');
            $jobCard->update(['total_cost' => $partsCost + $labourCost]);

            ActivityLog::record(
                'job_card.part_removed',
                "Removed {$qty}x {$partName} from Job #{$jobCard->id} (stock restored to warehouse).",
                $jobCard
            );
        });

        return back()->with('success', "Removed {$partName} (×{$qty}). Stock has been restored to inventory.");
    }

    /**
     * Atomically apply a Service Package bundle (parts + stock ledger + cost snapshot + labour).
     */
    public function applyPackage(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        if ($jobCard->current_stage === 'completed') {
            return back()->with('error', 'Cannot apply a service package to a completed job card.');
        }

        $request->validate([
            'service_package_id' => 'required|exists:service_packages,id',
        ]);

        try {
            $applied = DB::transaction(function () use ($request, $jobCard) {
                $package = ServicePackage::with('items')->findOrFail($request->service_package_id);

                if (! $package->is_active) {
                    throw new \InvalidArgumentException('This service package is currently inactive.');
                }

                if ($package->items->isEmpty() && (float) $package->labour_charge <= 0) {
                    throw new \InvalidArgumentException('This service package has no parts or labour configured.');
                }

                $partIds = $package->items->pluck('spare_part_id')->unique()->values();
                $lockedParts = $partIds->isEmpty()
                    ? collect()
                    : SparePart::whereIn('id', $partIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                $shortfalls = [];
                foreach ($package->items as $item) {
                    $lockedPart = $lockedParts->get($item->spare_part_id);
                    $available = $lockedPart ? (int) $lockedPart->stock : 0;
                    if (! $lockedPart || $available < (int) $item->quantity) {
                        $partLabel = $lockedPart?->name ?? "Part #{$item->spare_part_id}";
                        $shortfalls[] = "{$partLabel} (need {$item->quantity}, have {$available})";
                    }
                }

                if (! empty($shortfalls)) {
                    throw new \InvalidArgumentException('Insufficient stock to apply package: '.implode(', ', $shortfalls));
                }

                foreach ($package->items as $item) {
                    $lockedPart = $lockedParts->get($item->spare_part_id);
                    $before = (int) $lockedPart->stock;
                    $qty = (int) $item->quantity;

                    $lockedPart->decrement('stock', $qty);
                    $after = $before - $qty;
                    $unitCost = (float) ($lockedPart->cost_price ?? 0);

                    JobCardPart::create([
                        'job_card_id' => $jobCard->id,
                        'spare_part_id' => $lockedPart->id,
                        'quantity' => $qty,
                        'unit_price' => $lockedPart->unit_price,
                        'unit_cost' => $unitCost,
                    ]);

                    StockMovement::log(
                        $lockedPart,
                        'job_card_use',
                        -$qty,
                        $before,
                        $after,
                        $unitCost,
                        'job_card',
                        $jobCard->id,
                        "Package '{$package->name}' applied to Job Card #{$jobCard->id}"
                    );
                }

                if ((float) $package->labour_charge > 0) {
                    LabourCharge::create([
                        'job_card_id' => $jobCard->id,
                        'description' => $package->labour_description ?: "{$package->name} (Labour)",
                        'charge' => (float) $package->labour_charge,
                        'remark' => "Service Package: {$package->name}",
                    ]);
                }

                $partsCost = $jobCard->parts()->sum(DB::raw('quantity * unit_price'));
                $labourCost = $jobCard->labourCharges()->sum('charge');
                $jobCard->update(['total_cost' => $partsCost + $labourCost]);

                ActivityLog::record(
                    'job_card.package_applied',
                    "Applied service package '{$package->name}' to Job Card #{$jobCard->id}.",
                    $jobCard
                );

                return $package;
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Applied service package '{$applied->name}' to Job Card #{$jobCard->id}.");
    }

    public function addLabour(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        $request->validate([
            'description' => 'required|string|max:150',
            'charge' => 'required|numeric|min:1',
            'remark' => 'nullable|string|max:200',
        ]);

        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => $request->description,
            'charge' => $request->charge,
            'remark' => $request->remark,
        ]);

        $partsCost = $jobCard->parts()->sum(\DB::raw('quantity * unit_price'));
        $labourCost = $jobCard->labourCharges()->sum('charge');
        $jobCard->update(['total_cost' => $partsCost + $labourCost]);

        return back()->with('success', 'Labour charge added.');
    }

    public function removeLabour(Request $request, LabourCharge $labourCharge)
    {
        $jobCard = $labourCharge->jobCard;
        $this->assertCanEdit($request, $jobCard);

        $labourCharge->delete();

        $partsCost = $jobCard->parts()->sum(\DB::raw('quantity * unit_price'));
        $labourCost = $jobCard->labourCharges()->sum('charge');
        $jobCard->update(['total_cost' => $partsCost + $labourCost]);

        return back()->with('success', 'Labour charge removed.');
    }

    // ----------------------------------------------------------------
    // Inspection photos — technician-uploaded photo documentation,
    // stored as a JSON array on the job card itself (same pattern the
    // `symptoms` column already uses). Guarded by the same assertCanEdit()
    // as every other mutation above.
    // ----------------------------------------------------------------

    public function uploadPhoto(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'caption' => 'nullable|string|max:150',
        ]);

        $path = $request->file('photo')->store('inspection-photos/'.$jobCard->id, 'public');

        $photos = $jobCard->inspection_photos ?? [];
        $photos[] = [
            'id' => (string) Str::uuid(),
            'path' => $path,
            'caption' => $request->caption,
            'stage' => $jobCard->current_stage,
            'uploaded_by' => auth()->id(),
            'uploaded_at' => now()->toDateTimeString(),
        ];

        $jobCard->update(['inspection_photos' => $photos]);

        return back()->with('success', 'Inspection photo uploaded.');
    }

    public function removePhoto(Request $request, JobCard $jobCard, string $photoId)
    {
        $this->assertCanEdit($request, $jobCard);

        $photos = $jobCard->inspection_photos ?? [];
        $target = collect($photos)->firstWhere('id', $photoId);

        if (! $target) {
            return back()->with('error', 'Photo not found — it may have already been removed.');
        }

        Storage::disk('public')->delete($target['path']);

        $photos = collect($photos)->reject(fn ($p) => $p['id'] === $photoId)->values()->all();
        $jobCard->update(['inspection_photos' => $photos]);

        return back()->with('success', 'Inspection photo removed.');
    }

    /**
     * Render printable / WhatsApp-shareable Estimate (Sebut Harga) for workshop or customer.
     */
    public function estimate(JobCard $jobCard)
    {
        abort_unless(auth()->user()->can('view', $jobCard), 403);

        $jobCard->load([
            'vehicle.owner.company',
            'staff',
            'parts.sparePart',
            'appointment.user',
            'jobType',
            'labourCharges',
        ]);

        return view('job-cards.estimate', compact('jobCard'));
    }

    /**
     * Mark quotation sent and transition job card to Awaiting Customer Approval.
     */
    public function sendEstimate(Request $request, JobCard $jobCard)
    {
        $this->assertCanEdit($request, $jobCard);

        if ($jobCard->current_stage === 'completed') {
            return back()->with('error', 'Cannot send an estimate for a completed job card.');
        }

        $jobCard->loadMissing(['vehicle', 'appointment.user', 'parts', 'labourCharges']);

        $jobCard->update([
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
            'quote_sent_at' => now(),
            'quote_responded_at' => null,
            'quote_approved_by' => null,
            'quote_customer_note' => null,
        ]);

        $estTotal = number_format($jobCard->parts_cost + $jobCard->labour_cost, 2);
        $plate = $jobCard->vehicle?->plate_number ?? '—';
        $approvalUrl = URL::temporarySignedRoute('estimates.public.show', now()->addDays(14), ['jobCard' => $jobCard->id]);

        ActivityLog::record(
            'job_card.quote_sent',
            "Sent estimate (RM {$estTotal}) for Job Card #{$jobCard->id} ({$plate}).",
            $jobCard
        );

        if ($jobCard->appointment && ! $jobCard->appointment->is_walkin && $jobCard->appointment->user) {
            $cust = $jobCard->appointment->user;
            $estPrefix = $cust->role === 'corporate' ? '/client' : '/customer';
            Notification::send(
                $cust->id,
                "Estimate Ready — Job Card #{$jobCard->id}",
                "Please review and approve the repair estimate (RM {$estTotal}) for ".($jobCard->vehicle?->plate_number ?? 'your vehicle').'.',
                "{$estPrefix}/job-cards/{$jobCard->id}/estimate"
            );

            if (! empty($cust->email)) {
                try {
                    Mail::to($cust->email)->send(new EstimateMail($jobCard, $approvalUrl));
                } catch (\Throwable $e) {
                    Log::warning('Estimate email failed: '.$e->getMessage());
                }
            }
        }

        return back()->with('success', 'Estimate (Sebut Harga) sent and job card moved to Awaiting Approval.');
    }

    /**
     * Record customer or Primary PIC estimate decision (approved or revision requested).
     */
    public function respondEstimate(Request $request, JobCard $jobCard)
    {
        $user = auth()->user();

        if (in_array($user->role, ['admin', 'staff', 'coordinator'], true)) {
            $this->assertCanEdit($request, $jobCard);
            $isWorkshopRecorder = true;
        } else {
            abort_unless($user->can('view', $jobCard), 403);
            if ($user->role === 'corporate' && $user->isSecondaryPic()) {
                return back()->with('error', 'Only the Primary PIC can approve or request revisions on repair estimates.');
            }
            $isWorkshopRecorder = false;
        }

        if ($jobCard->current_stage === 'completed') {
            return back()->with('error', 'This job card is already completed.');
        }

        $request->validate([
            'decision' => 'required|in:approved,rejected',
            'customer_note' => 'nullable|string|max:500',
        ]);

        $jobCard->loadMissing('vehicle');

        $actorLabel = $isWorkshopRecorder
            ? "Phone/WhatsApp — recorded by {$user->name}"
            : ($user->role === 'corporate' ? "{$user->name} (Corporate PIC)" : "{$user->name} (Customer Portal)");

        if ($request->decision === 'approved') {
            $update = [
                'quote_status' => 'approved',
                'quote_responded_at' => now(),
                'quote_approved_by' => $actorLabel,
                'quote_customer_note' => $request->input('customer_note'),
            ];
            if ($jobCard->current_stage === 'awaiting_approval') {
                $update['current_stage'] = 'repairing';
            }
            $jobCard->update($update);

            ActivityLog::record(
                'job_card.quote_approved',
                "Estimate approved for Job Card #{$jobCard->id} by {$actorLabel}.",
                $jobCard
            );

            if (! $isWorkshopRecorder && $jobCard->staff_id) {
                Notification::send(
                    $jobCard->staff_id,
                    "Estimate Approved — Job Card #{$jobCard->id}",
                    ($jobCard->vehicle?->plate_number ?? 'Vehicle')." estimate was approved by {$user->name}. Ready to proceed with repair.",
                    "/staff/job-cards/{$jobCard->id}"
                );
            }

            return back()->with('success', 'Estimate approved. Job card is ready to proceed with repair.');
        }

        $update = [
            'quote_status' => 'rejected',
            'quote_responded_at' => now(),
            'quote_approved_by' => $actorLabel,
            'quote_customer_note' => $request->input('customer_note'),
        ];
        if ($jobCard->current_stage === 'awaiting_approval') {
            $update['current_stage'] = 'diagnosing';
        }
        $jobCard->update($update);

        ActivityLog::record(
            'job_card.quote_rejected',
            "Revision requested for Job Card #{$jobCard->id} by {$actorLabel}.",
            $jobCard
        );

        if (! $isWorkshopRecorder && $jobCard->staff_id) {
            Notification::send(
                $jobCard->staff_id,
                "Estimate Revision Requested — Job Card #{$jobCard->id}",
                ($jobCard->vehicle?->plate_number ?? 'Vehicle').' customer requested estimate changes.'
                    .($request->input('customer_note') ? " Note: {$request->input('customer_note')}" : ''),
                "/staff/job-cards/{$jobCard->id}"
            );
        }

        return back()->with('success', 'Revision requested. Job card returned to Diagnosing for quote adjustment.');
    }
}
