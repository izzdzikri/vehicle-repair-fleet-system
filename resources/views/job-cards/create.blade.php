@extends('layouts.app')
@section('page-title', 'Create Job Card')

@section('content')
@php
    $prefix = auth()->user()->role === 'coordinator' ? '/coordinator' : '/admin';
@endphp
<div class="max-w-2xl mx-auto">
    <a href="{{ $prefix }}/appointments"
        class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm mb-4 transition">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Appointments
    </a>

    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-7">
        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 flex items-center justify-center">
                <i data-lucide="wrench" class="w-5 h-5" aria-hidden="true"></i>
            </div>
            <div>
                <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">Create & Assign Job Card</h2>
                <p class="text-xs font-medium text-gray-500 mt-0.5">Initialize repair order, assign technician, and link parts</p>
            </div>
        </div>

        @if($appointments->isEmpty())
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm font-medium text-amber-900 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i data-lucide="alert-circle" class="w-5 h-5 text-amber-600" aria-hidden="true"></i>
                <span>No confirmed appointments available for job card dispatch.</span>
            </div>
            <a href="{{ $prefix }}/appointments" class="text-xs font-bold text-amber-800 hover:underline">
                Review Appointments &rarr;
            </a>
        </div>
        @else

        @php
            $cleanNoteFn = function($notes) {
                if (!$notes) return '';
                if (str_contains($notes, 'Customer Complaint & Symptoms:')) {
                    $extracted = \Illuminate\Support\Str::after($notes, 'Customer Complaint & Symptoms:');
                    return trim(explode('•', explode("\n", $extracted)[0])[0]);
                }
                return $notes;
            };
        @endphp

        <form method="POST" action="{{ $prefix }}/job-cards" class="space-y-4"
            x-data="{
                selectedJobType: '{{ old('job_type_id', '') }}',
                selectedAppointmentId: '{{ old('appointment_id', request('appointment_id', '')) }}',
                selectedStaffId: '{{ old('staff_id', '') }}',
                appointmentNotes: {{ $appointments->mapWithKeys(fn($a) => [(string)$a->id => $cleanNoteFn($a->notes)])->toJson() }},
                diagnosisText: {{ json_encode(old('diagnosis', $cleanNoteFn($appointments->firstWhere('id', request('appointment_id'))?->notes))) }},

                init() {
                    if (!this.diagnosisText && this.selectedAppointmentId && this.appointmentNotes[this.selectedAppointmentId]) {
                        this.diagnosisText = this.appointmentNotes[this.selectedAppointmentId];
                    }
                },

                onAppointmentChange(evt) {
                    const id = evt.target.value;
                    this.selectedAppointmentId = id;
                    if (id && this.appointmentNotes[id]) {
                        this.diagnosisText = this.appointmentNotes[id];
                    }
                },

                allStaff: {{ $staff->map(fn($s) => [
                    'id'          => $s->id,
                    'name'        => $s->name,
                    'active_jobs' => $s->jobCards()->where('current_stage','!=','completed')->count(),
                    'specialties' => array_map('intval', $s->specialties ?? []),
                ])->values()->toJson() }},

                get filteredStaff() {
                    if (!this.selectedJobType) return this.allStaff;
                    const jid = parseInt(this.selectedJobType);
                    const matched = this.allStaff.filter(s =>
                        s.specialties.length === 0 || s.specialties.includes(jid)
                    );
                    return matched.length > 0 ? matched : this.allStaff;
                },

                get hasSpecialtyMatch() {
                    if (!this.selectedJobType) return true;
                    const jid = parseInt(this.selectedJobType);
                    const matched = this.allStaff.filter(s =>
                        s.specialties.length > 0 && s.specialties.includes(jid)
                    );
                    return matched.length > 0;
                },

                get estimatedTime() {
                    if (!this.selectedJobType) return '';
                    const jt = this.allJobTypes.find(j => j.id === parseInt(this.selectedJobType));
                    if (!jt) return '';
                    const hrs  = Math.floor(jt.minutes / 60);
                    const mins = jt.minutes % 60;
                    return hrs > 0
                        ? (mins > 0 ? hrs+'h '+mins+'m' : hrs+'h')
                        : mins+'m';
                },

                get basePrice() {
                    if (!this.selectedJobType) return '';
                    const jt = this.allJobTypes.find(j => j.id === parseInt(this.selectedJobType));
                    return jt ? 'RM '+parseFloat(jt.price).toFixed(2) : '';
                },

                allJobTypes: {{ $jobTypes->map(fn($j) => [
                    'id'      => $j->id,
                    'name'    => $j->name,
                    'minutes' => $j->estimated_minutes,
                    'price'   => $j->base_price,
                ])->values()->toJson() }}
            }">
            @csrf

            {{-- Appointment --}}
            <div>
                <label for="job-appointment-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                    Confirmed Appointment <span class="text-rose-500">*</span>
                </label>
                <select id="job-appointment-id" name="appointment_id"
                    x-model="selectedAppointmentId"
                    @change="onAppointmentChange($event)"
                    @error('appointment_id') aria-invalid="true" aria-describedby="job-appointment-id-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                    required>
                    <option value="">Select confirmed appointment...</option>
                    @foreach($appointments as $apt)
                    <option value="{{ $apt->id }}"
                        {{ (string)old('appointment_id', request('appointment_id')) === (string)$apt->id ? 'selected' : '' }}>
                        #{{ $apt->id }} — {{ $apt->vehicle->plate_number ?? '?' }}
                        | {{ $apt->service_type }}
                        | {{ \Carbon\Carbon::parse($apt->date)->format('d M Y') }} {{ $apt->time }}
                        | {{ $apt->is_walkin ? 'Walk-in: '.$apt->walkin_name : ($apt->user->name ?? '?') }}
                    </option>
                    @endforeach
                </select>
                @error('appointment_id')
                <p id="job-appointment-id-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            {{-- Job Type --}}
            <div>
                <label for="job-type-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Job Type & Standard Rate</label>
                <select id="job-type-id" name="job_type_id"
                    x-model="selectedJobType"
                    @error('job_type_id') aria-invalid="true" aria-describedby="job-type-id-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                    <option value="">Select standard job type (optional)...</option>
                    @foreach($jobTypes->groupBy('category') as $cat => $types)
                    <optgroup label="{{ $cat }}">
                        @foreach($types as $jt)
                        <option value="{{ $jt->id }}" {{ (string)old('job_type_id') === (string)$jt->id ? 'selected' : '' }}>
                            {{ $jt->name }}
                            @php
                                $mins = $jt->estimated_minutes;
                                $hrs  = floor($mins / 60);
                                $rem  = $mins % 60;
                                $time = $hrs > 0 ? $hrs.'h '.($rem > 0 ? $rem.'m' : '') : $rem.'m';
                            @endphp
                            — ~{{ $time }} — RM {{ number_format($jt->base_price, 2) }}
                        </option>
                        @endforeach
                    </optgroup>
                    @endforeach
                </select>
                @error('job_type_id')
                <p id="job-type-id-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror

                {{-- Job type info pill --}}
                <div x-show="selectedJobType" class="mt-2.5 flex gap-2 flex-wrap" style="display:none">
                    <span class="text-xs bg-blue-50 border border-blue-200 text-blue-700 px-2.5 py-1 rounded-md font-bold">
                        ⏱ Est: <span x-text="estimatedTime"></span>
                    </span>
                    <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-2.5 py-1 rounded-md font-bold">
                        Base Labour: <span x-text="basePrice"></span>
                    </span>
                </div>
            </div>

            {{-- Assign Staff --}}
            <div>
                <label for="job-staff-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                    Assign Technician / Mechanic <span class="text-rose-500">*</span>
                </label>

                @if($staff->isEmpty())
                <div class="bg-rose-50 border border-rose-200 rounded-xl p-4 text-sm text-rose-700 font-medium">
                    No active staff accounts found in database.
                    @if(auth()->user()->role === 'admin')
                    <a href="/admin/users" class="underline font-bold ml-1">Create a staff account first &rarr;</a>
                    @else
                    <span class="ml-1">Please ask an administrator to create a staff account.</span>
                    @endif
                </div>
                @else

                <select id="job-staff-id" name="staff_id"
                    x-model="selectedStaffId"
                    @error('staff_id') aria-invalid="true" aria-describedby="job-staff-id-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                    required>
                    <option value="">Select technician...</option>
                    <template x-for="s in filteredStaff" :key="s.id">
                        <option :value="s.id"
                            :selected="String(s.id) === String(selectedStaffId)"
                            x-text="s.name + ' (' + s.active_jobs + ' active job' + (s.active_jobs !== 1 ? 's' : '') + ')'">
                        </option>
                    </template>
                </select>
                @error('staff_id')
                <p id="job-staff-id-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror

                {{-- Staff filter status --}}
                <div class="mt-2 text-xs">
                    <p class="text-blue-600 font-semibold"
                        x-show="selectedJobType && hasSpecialtyMatch">
                        ✓ Showing <span x-text="filteredStaff.length"></span> technician(s) matching this job specialty
                    </p>
                    <p class="text-amber-600 font-semibold"
                        x-show="selectedJobType && !hasSpecialtyMatch">
                        ⚠ No technicians specialized in this task — showing all <span x-text="filteredStaff.length"></span> workshop staff
                    </p>
                    <p class="text-gray-400 font-medium"
                        x-show="!selectedJobType">
                        Select a job type above to filter mechanics by specialty
                    </p>
                </div>

                @endif
            </div>

            {{-- Odometer In & Workshop Bay --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="job-odometer-in" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                        Odometer In (km)
                        <span class="font-normal text-gray-400 normal-case">(optional)</span>
                    </label>
                    <input id="job-odometer-in" type="number" name="odometer_in" min="0" max="2000000"
                        value="{{ old('odometer_in') }}"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        placeholder="e.g. 85400">
                </div>
                <div>
                    <label for="job-bay-number" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                        Workshop Bay / Lift
                        <span class="font-normal text-gray-400 normal-case">(optional)</span>
                    </label>
                    <select id="job-bay-number" name="bay_number"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                        <option value="">Assign bay later...</option>
                        @foreach(\App\Models\JobCard::BAYS as $bay)
                        <option value="{{ $bay }}" {{ old('bay_number') === $bay ? 'selected' : '' }}>
                            {{ $bay }}{{ isset($occupiedBays[$bay]) ? ' (In use: ' . $occupiedBays[$bay] . ')' : '' }}
                        </option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Initial Diagnosis --}}
            <div>
                <label for="job-diagnosis" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                    Initial Diagnosis / Work Instructions
                    <span class="font-normal text-gray-400 normal-case">(optional)</span>
                </label>
                <textarea id="job-diagnosis" name="diagnosis" rows="4"
                    x-model="diagnosisText"
                    @error('diagnosis') aria-invalid="true" aria-describedby="job-diagnosis-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                    placeholder="e.g. Engine ticking on idle, inspect brake pads and rotor wear..."></textarea>
                @error('diagnosis')
                <p id="job-diagnosis-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="pt-3">
                <button type="submit"
                    class="w-full bg-slate-900 text-white py-2.5 rounded-xl hover:bg-slate-800 text-sm font-bold shadow-sm transition flex items-center justify-center gap-2">
                    <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Dispatch & Create Job Card
                </button>
            </div>
        </form>

        @endif
    </div>
</div>
@endsection
