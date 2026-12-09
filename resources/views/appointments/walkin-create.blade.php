@extends('layouts.app')
@section('page-title', 'Walk-in Appointment')
@section('hide-global-errors', '1')

@section('content')
<div class="max-w-2xl mx-auto">

    @php
        $backLink = match(auth()->user()->role) {
            'coordinator' => '/coordinator/appointments',
            'staff'       => '/staff/appointments/queue',
            default       => '/admin/appointments',
        };
        $postAction = match(auth()->user()->role) {
            'coordinator' => '/coordinator/appointments/walkin',
            'staff'       => '/staff/appointments/walkin',
            default       => '/admin/appointments/walkin',
        };
    @endphp
    <a href="{{ $backLink }}"
        class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm mb-4 transition">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Appointments
    </a>

    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-7">
        <div class="flex items-center justify-between mb-6 pb-4 border-b border-gray-100 flex-wrap gap-2">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 flex items-center justify-center">
                    <i data-lucide="user-plus" class="w-5 h-5" aria-hidden="true"></i>
                </div>
                <div>
                    <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">New Walk-in Appointment</h2>
                    <p class="text-xs font-medium text-gray-500 mt-0.5">Register walk-in client and schedule immediate bay queue</p>
                </div>
            </div>
            <span class="text-xs bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-1 rounded-full font-bold">
                Auto-confirmed on save
            </span>
        </div>

        @if($errors->any())
        <div x-data x-init="$nextTick(() => $el.focus())"
            role="alert" aria-live="assertive" tabindex="-1"
            class="mb-5 p-4 bg-rose-50 border border-rose-200 rounded-xl text-sm text-rose-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
        @endif

        <form method="POST" action="{{ $postAction }}" x-data="walkinIntakeForm()">
            @csrf

            {{-- Vehicle Info (first for fast plate lookup & auto-fill) --}}
            <div class="mb-6">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Vehicle Details</h3>

                <div class="mb-4">
                    <label for="plate_number" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                        Plate Number <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" name="plate_number" id="plate_number"
                        list="walkin-known-plates"
                        x-model="plateNumber"
                        @input="onPlateInput()"
                        @change="onPlateInput()"
                        placeholder="e.g. VKK 3456"
                        aria-describedby="plate-number-help @error('plate_number') plate-number-error @enderror"
                        @error('plate_number') aria-invalid="true" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm font-mono font-bold focus:outline-none focus:ring-2 focus:ring-blue-500 uppercase"
                        required>
                    <datalist id="walkin-known-plates">
                        @foreach($vehicleDirectory as $vd)
                        <option value="{{ $vd['plate_number'] }}">{{ trim($vd['brand'] . ' ' . $vd['model']) }}{{ $vd['owner_name'] ? ' — ' . $vd['owner_name'] : '' }}</option>
                        @endforeach
                    </datalist>

                    <div x-show="matchedVehicle" x-transition
                        class="mt-2 p-2.5 bg-emerald-50 border border-emerald-200 rounded-lg text-xs text-emerald-800 flex items-center justify-between flex-wrap gap-2"
                        style="display:none">
                        <div class="flex items-center gap-2">
                            <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true"></i>
                            <span>
                                Returning vehicle matched:
                                <strong x-text="`${matchedVehicle?.brand || ''} ${matchedVehicle?.model || ''} ${matchedVehicle?.year ? '(' + matchedVehicle.year + ')' : ''}`.trim() || matchedVehicle?.plate_number"></strong>
                                <span x-show="matchedVehicle?.mileage > 0"> &bull; Last Mileage: <strong x-text="Number(matchedVehicle?.mileage).toLocaleString() + ' km'"></strong></span>
                            </span>
                        </div>
                    </div>

                    <p id="plate-number-help" class="text-xs text-gray-500 mt-1">
                        Type a returning plate number to auto-fill vehicle &amp; customer details automatically.
                    </p>
                    @error('plate_number')
                    <p id="plate-number-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label for="walkin-brand" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Brand</label>
                        <input id="walkin-brand" type="text" name="brand" x-model="brand"
                            placeholder="e.g. Proton"
                            @error('brand') aria-invalid="true" aria-describedby="walkin-brand-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('brand')
                        <p id="walkin-brand-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-model" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Model</label>
                        <input id="walkin-model" type="text" name="model" x-model="model"
                            placeholder="e.g. Saga"
                            @error('model') aria-invalid="true" aria-describedby="walkin-model-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('model')
                        <p id="walkin-model-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-year" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Year</label>
                        <input id="walkin-year" type="number" name="year" x-model="year"
                            placeholder="e.g. 2021" min="1970" max="{{ date('Y') + 1 }}"
                            @error('year') aria-invalid="true" aria-describedby="walkin-year-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('year')
                        <p id="walkin-year-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-odometer" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Odometer In (km)</label>
                        <input id="walkin-odometer" type="number" name="odometer_in" x-model="odometerIn"
                            min="0" max="2000000"
                            :placeholder="matchedVehicle && matchedVehicle.mileage > 0 ? 'Last: ' + matchedVehicle.mileage : 'e.g. 85400'"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            {{-- Customer Info --}}
            <div class="mb-6 pt-5 border-t border-gray-100">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Customer Information</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="walkin-name" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Customer Name <span class="text-rose-500">*</span>
                        </label>
                        <input id="walkin-name" type="text" name="walkin_name" x-model="walkinName"
                            placeholder="e.g. Ahmad bin Razak"
                            @error('walkin_name') aria-invalid="true" aria-describedby="walkin-name-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                            required>
                        @error('walkin_name')
                        <p id="walkin-name-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-contact" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Contact Number</label>
                        <input id="walkin-contact" type="text" name="walkin_contact" x-model="walkinContact"
                            placeholder="e.g. 011-23456789"
                            @error('walkin_contact') aria-invalid="true" aria-describedby="walkin-contact-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('walkin_contact')
                        <p id="walkin-contact-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Service Info --}}
            <div class="mb-6 pt-5 border-t border-gray-100">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Service & Schedule</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label for="walkin-service-type" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Service Type <span class="text-rose-500">*</span>
                        </label>
                        @php
                            $reqWalkinType = old('service_type', request('service_type', ''));
                            $walkinTypes = ['Oil Change', 'Tyre Replacement', 'Brake Service', 'Engine Diagnostics', 'Full Service', 'Battery Check', 'Air Filter', 'Other'];
                        @endphp
                        <select id="walkin-service-type" name="service_type"
                            @error('service_type') aria-invalid="true" aria-describedby="walkin-service-type-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                            required>
                            <option value="">Select service...</option>
                            @if($reqWalkinType && !in_array($reqWalkinType, $walkinTypes))
                                <option value="{{ $reqWalkinType }}" selected>{{ $reqWalkinType }} (From Alert)</option>
                            @endif
                            @foreach($walkinTypes as $t)
                                <option value="{{ $t }}" {{ $reqWalkinType === $t ? 'selected' : '' }}>{{ $t }}</option>
                            @endforeach
                        </select>
                        @error('service_type')
                        <p id="walkin-service-type-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-date" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Date <span class="text-rose-500">*</span>
                        </label>
                        <input id="walkin-date" type="date" name="date" value="{{ old('date', request('date', date('Y-m-d'))) }}"
                            @error('date') aria-invalid="true" aria-describedby="walkin-date-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                            required>
                        @error('date')
                        <p id="walkin-date-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-time" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Time <span class="text-rose-500">*</span>
                        </label>
                        <input id="walkin-time" type="time" name="time" value="{{ old('time', request('time', date('H:i'))) }}"
                            @error('time') aria-invalid="true" aria-describedby="walkin-time-error" @enderror
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                            required>
                        @error('time')
                        <p id="walkin-time-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="walkin-notes" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Customer Notes (Optional)</label>
                    <textarea id="walkin-notes" name="notes" rows="3"
                        @error('notes') aria-invalid="true" aria-describedby="walkin-notes-error" @enderror
                        placeholder="Customer complaints, specific concerns, or instructions..."
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes') }}</textarea>
                    @error('notes')
                    <p id="walkin-notes-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @if($canInstantDispatch)
            <div class="mb-6 p-4 bg-blue-50/70 border border-blue-200/80 rounded-xl">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="dispatch_now" value="1" x-model="dispatchNow"
                        class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <div>
                        <span class="text-sm font-bold text-gray-900">Dispatch to mechanic immediately (1-step reception &rarr; Job Card)</span>
                        <p class="text-xs text-gray-600 mt-0.5">Skip the queue screen and open a Job Card straight away for a car heading straight into a bay.</p>
                    </div>
                </label>

                <div x-show="dispatchNow" x-transition class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4 pt-4 border-t border-blue-200/70" style="display:none">
                    <div>
                        <label for="walkin-staff-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Assign Mechanic <span class="text-rose-500">*</span>
                        </label>
                        <select id="walkin-staff-id" name="staff_id" x-model="staffId" :required="dispatchNow"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">Select mechanic...</option>
                            @foreach($staff as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->active_jobs_count }} active)</option>
                            @endforeach
                        </select>
                        @error('staff_id')
                        <p class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="walkin-job-type-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Job Type <span class="font-normal text-gray-400 normal-case">(optional)</span>
                        </label>
                        <select id="walkin-job-type-id" name="job_type_id" x-model="jobTypeId"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">General / Decide after inspection</option>
                            @foreach($jobTypes->groupBy('category') as $category => $types)
                            <optgroup label="{{ $category }}">
                                @foreach($types as $jt)
                                <option value="{{ $jt->id }}">{{ $jt->name }}{{ $jt->base_price > 0 ? ' — RM ' . number_format($jt->base_price, 2) : '' }}</option>
                                @endforeach
                            </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="walkin-bay-number" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                            Workshop Bay <span class="font-normal text-gray-400 normal-case">(optional)</span>
                        </label>
                        <select id="walkin-bay-number" name="bay_number"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">Assign bay later...</option>
                            @foreach(\App\Models\JobCard::BAYS as $bay)
                            <option value="{{ $bay }}" {{ old('bay_number') === $bay ? 'selected' : '' }}>
                                {{ $bay }}{{ isset($occupiedBays[$bay]) ? ' (In use: ' . $occupiedBays[$bay] . ')' : '' }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            @endif

            <div class="flex items-center gap-3 pt-3">
                <button type="submit"
                    class="bg-slate-900 text-white px-6 py-2.5 rounded-xl hover:bg-slate-800 text-sm font-bold shadow-sm transition flex items-center gap-2">
                    <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                    <span x-text="dispatchNow ? 'Create Walk-in & Dispatch Job Card' : 'Create Walk-in Appointment'">Create Walk-in Appointment</span>
                </button>
                <a href="{{ $backLink }}"
                    class="px-5 py-2.5 border border-gray-200 rounded-xl text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                    Cancel
                </a>
            </div>

        </form>
    </div>
</div>

<script>
function walkinIntakeForm() {
    const directory = @json($vehicleDirectory);
    return {
        plateNumber: @json((string) old('plate_number', request('plate_number', ''))),
        brand: @json((string) old('brand', request('brand', ''))),
        model: @json((string) old('model', request('model', ''))),
        year: @json((string) old('year', request('year', date('Y')))),
        odometerIn: @json((string) old('odometer_in', '')),
        walkinName: @json((string) old('walkin_name', request('walkin_name', ''))),
        walkinContact: @json((string) old('walkin_contact', request('walkin_contact', ''))),
        dispatchNow: @json((bool) old('dispatch_now', false)),
        staffId: @json((string) old('staff_id', '')),
        jobTypeId: @json((string) old('job_type_id', '')),
        matchedVehicle: null,
        lastAutoFilled: { brand: false, model: false, year: false, name: false, contact: false },

        init() {
            const norm = this.normalize(this.plateNumber);
            if (norm) {
                this.matchedVehicle = directory.find(v => v.normalized_plate === norm) || null;
            }
        },

        normalize(val) {
            return String(val || '').toUpperCase().replace(/\s+/g, '');
        },

        onPlateInput() {
            const norm = this.normalize(this.plateNumber);
            const found = norm ? (directory.find(v => v.normalized_plate === norm) || null) : null;
            this.matchedVehicle = found;

            if (!found) {
                return;
            }

            if (!this.brand || this.lastAutoFilled.brand) {
                if (found.brand) { this.brand = found.brand; this.lastAutoFilled.brand = true; }
            }
            if (!this.model || this.lastAutoFilled.model) {
                if (found.model) { this.model = found.model; this.lastAutoFilled.model = true; }
            }
            if (found.year && (this.lastAutoFilled.year || this.year === @json((string) date('Y')) || !this.year)) {
                this.year = found.year;
                this.lastAutoFilled.year = true;
            }
            if (!this.walkinName || this.lastAutoFilled.name) {
                if (found.owner_name) { this.walkinName = found.owner_name; this.lastAutoFilled.name = true; }
            }
            if (!this.walkinContact || this.lastAutoFilled.contact) {
                if (found.owner_contact) { this.walkinContact = found.owner_contact; this.lastAutoFilled.contact = true; }
            }
        },
    };
}
</script>
@endsection
