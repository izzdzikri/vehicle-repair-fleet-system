@php
    $rolePrefix = auth()->user()->role === 'coordinator' ? 'coordinator' : 'admin';
    $baseRoute = "/{$rolePrefix}/appointments";
    $activeStatus = (string) request('status', '');

    $explorerHref = function (array $overrides = [], bool $resetFilters = true) use ($baseRoute, $search, $sort, $folder, $type, $month, $activeStatus) {
        $params = $resetFilters
            ? ['search' => $search ?: null, 'sort' => $sort !== 'latest' ? $sort : null]
            : [
                'search' => $search ?: null,
                'sort' => $sort !== 'latest' ? $sort : null,
                'folder' => $folder ?: null,
                'type' => $type ?: null,
                'month' => $month ?: null,
                'status' => $activeStatus ?: null,
            ];

        foreach ($overrides as $k => $v) {
            $params[$k] = $v ?: null;
        }

        $query = array_filter($params, fn ($v) => $v !== null && $v !== '');
        return $baseRoute . (count($query) ? '?' . http_build_query($query) : '');
    };

    $activeFolderLabel = 'All Appointments';
    if ($folder === 'today') {
        $activeFolderLabel = 'Today';
    } elseif ($folder === 'upcoming') {
        $activeFolderLabel = 'Upcoming';
    } elseif ($folder === 'past') {
        $activeFolderLabel = 'Past / Archive';
    } elseif ($activeStatus !== '') {
        $activeFolderLabel = match ($activeStatus) {
            'pending' => 'Pending Review',
            'confirmed' => 'Confirmed',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            default => ucfirst($activeStatus),
        };
    } elseif ($type !== '') {
        $activeFolderLabel = match ($type) {
            'walkin' => 'Walk-in',
            'corporate' => 'Corporate Fleet',
            'individual' => 'Individual',
            default => ucfirst($type),
        };
    } elseif ($month !== '') {
        try {
            $activeFolderLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->format('M Y');
        } catch (\Throwable) {
            $activeFolderLabel = $month;
        }
    }

    $explorerItems = collect($appointments->items())->map(function ($apt) use ($rolePrefix) {
        $displayNote = $apt->notes ?? '';
        if ($displayNote !== '' && str_contains($displayNote, 'Customer Complaint & Symptoms:')) {
            $after = \Illuminate\Support\Str::after($displayNote, 'Customer Complaint & Symptoms:');
            $displayNote = trim(explode('•', explode("\n", $after)[0])[0]);
        }

        $isFleet = $apt->vehicle ? $apt->vehicle->isFleet() : false;
        $fleetCompany = $apt->vehicle?->company?->name ?? ($apt->user?->company?->name ?? null);

        if ($apt->is_walkin) {
            $customerName = $apt->walkin_name ?: 'Walk-in Customer';
            $customerSub = 'Walk-in';
            $customerBadge = 'walkin';
            $customerContact = $apt->walkin_contact ?: 'No phone';
        } elseif (($apt->user->role ?? '') === 'corporate' && $apt->user?->company) {
            $customerName = $apt->user->company->name;
            $customerSub = 'PIC: ' . $apt->user->name;
            $customerBadge = 'corporate';
            $customerContact = $apt->user->contact_no ?? $apt->user->email ?? '—';
        } else {
            $customerName = $apt->user->name ?? '—';
            $customerSub = 'Individual';
            $customerBadge = 'individual';
            $customerContact = $apt->user->contact_no ?? $apt->user->email ?? '—';
        }

        return [
            'id' => $apt->id,
            'date_formatted' => \Carbon\Carbon::parse($apt->date)->format('d M Y'),
            'time' => (string) $apt->time,
            'service_type' => (string) $apt->service_type,
            'symptom' => $displayNote,
            'full_notes' => (string) ($apt->notes ?? ''),
            'plate' => (string) ($apt->vehicle->plate_number ?? '—'),
            'vehicle_label' => trim(($apt->vehicle->brand ?? '') . ' ' . ($apt->vehicle->model ?? '')),
            'is_fleet' => $isFleet,
            'fleet_company' => $fleetCompany,
            'is_walkin' => (bool) $apt->is_walkin,
            'customer_name' => (string) $customerName,
            'customer_sub' => (string) $customerSub,
            'customer_badge' => $customerBadge,
            'customer_contact' => (string) $customerContact,
            'status' => (string) $apt->status,
            'detail_url' => "/{$rolePrefix}/appointments/{$apt->id}",
            'job_card_id' => $apt->jobCard?->id,
            'job_card_url' => $apt->jobCard ? "/{$rolePrefix}/job-cards/{$apt->jobCard->id}" : null,
            'create_job_url' => "/{$rolePrefix}/job-cards/create?appointment_id={$apt->id}",
            'confirm_url' => "/{$rolePrefix}/appointments/{$apt->id}/confirm",
            'complete_url' => "/{$rolePrefix}/appointments/{$apt->id}/complete",
            'cancel_url' => "/{$rolePrefix}/appointments/{$apt->id}/cancel",
        ];
    })->values();

    $hasActiveFilter = $search !== '' || $folder !== '' || $type !== '' || $month !== '' || $activeStatus !== '' || $sort !== 'latest';
@endphp

<div x-data="{
    items: @js($explorerItems),
    selectedId: @js($explorerItems->first()['id'] ?? null),
    viewMode: (function () { try { return localStorage.getItem('appointments_explorer_view') || 'details'; } catch (e) { return 'details'; } })(),
    showInspector: typeof window !== 'undefined' ? window.innerWidth >= 1280 : true,
    showMobileFolders: false,
    showCapacityModal: false,
    monthsOpen: {{ $month !== '' ? 'true' : 'false' }},
    selectItem(id) {
        this.selectedId = id;
    },
    openItem(item) {
        if (item && item.detail_url) {
            window.location.href = item.detail_url;
        }
    },
    setView(mode) {
        this.viewMode = mode;
        try { localStorage.setItem('appointments_explorer_view', mode); } catch (e) {}
    },
    moveSelection(delta) {
        if (!this.items.length) return;
        const idx = this.items.findIndex(i => i.id === this.selectedId);
        const nextIdx = idx === -1 ? 0 : Math.max(0, Math.min(this.items.length - 1, idx + delta));
        this.selectedId = this.items[nextIdx].id;
    },
    get selected() {
        return this.items.find(i => i.id === this.selectedId) || this.items[0] || null;
    }
}"
    @keydown.arrow-down.prevent="if (!['INPUT','SELECT','TEXTAREA'].includes($event.target.tagName)) moveSelection(1)"
    @keydown.arrow-up.prevent="if (!['INPUT','SELECT','TEXTAREA'].includes($event.target.tagName)) moveSelection(-1)"
    class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden flex flex-col">

    {{-- Top Explorer Window Toolbar --}}
    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200/80 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <button type="button" @click="showMobileFolders = !showMobileFolders"
                class="lg:hidden inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50 shadow-sm">
                <i data-lucide="folder" class="w-4 h-4 text-amber-500" aria-hidden="true"></i>
                <span>Folders</span>
            </button>
            <div class="w-9 h-9 rounded-xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-sm hidden sm:flex">
                <i data-lucide="folder-open" class="w-4 h-4" aria-hidden="true"></i>
            </div>
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="text-lg sm:text-xl font-extrabold text-gray-900 tracking-tight">Appointments Explorer</h2>
                    <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-white text-gray-600 border border-gray-200">
                        {{ $statusCounts['all'] }} total
                    </span>
                </div>
                <p class="text-xs text-gray-500 hidden sm:block">Browse bookings by folder, schedule, vehicle source, or month</p>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @if(auth()->user()->role === 'admin')
            <button type="button" @click="showCapacityModal = true"
                class="inline-flex items-center gap-1.5 bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                <i data-lucide="gauge" class="w-3.5 h-3.5 text-blue-600" aria-hidden="true"></i>
                <span>Capacity: <strong class="text-blue-700">{{ $capacity }}/day</strong></span>
            </button>
            @endif
            <a href="/{{ $rolePrefix }}/appointments/queue"
                class="inline-flex items-center gap-1.5 bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-slate-600" aria-hidden="true"></i>
                <span>Today's Queue</span>
            </a>
            <a href="/{{ $rolePrefix }}/appointments/walkin"
                class="inline-flex items-center gap-1.5 bg-slate-900 text-white hover:bg-slate-800 px-3.5 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                <i data-lucide="user-plus" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>New Walk-in</span>
            </a>
        </div>
    </div>

    {{-- Explorer Address Bar + Command Controls --}}
    <div class="px-4 sm:px-5 py-2.5 border-b border-gray-200/80 bg-white flex flex-col xl:flex-row xl:items-center justify-between gap-2.5">
        {{-- Breadcrumb Path Pill --}}
        <nav aria-label="Folder path" class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-gray-50 border border-gray-200/80 text-xs text-gray-600 overflow-x-auto whitespace-nowrap">
            <i data-lucide="folder" class="w-3.5 h-3.5 text-amber-500 shrink-0" aria-hidden="true"></i>
            <span class="font-semibold text-gray-500">Workshop</span>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-gray-400 shrink-0" aria-hidden="true"></i>
            <a href="{{ $baseRoute }}" class="font-semibold text-gray-700 hover:text-blue-600 transition">Appointments</a>
            @if($activeFolderLabel !== 'All Appointments')
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-gray-400 shrink-0" aria-hidden="true"></i>
                <span class="font-bold text-slate-900">{{ $activeFolderLabel }}</span>
            @endif
            @if($search !== '')
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-gray-400 shrink-0" aria-hidden="true"></i>
                <span class="font-mono text-[11px] bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded">"{{ $search }}"</span>
            @endif
        </nav>

        {{-- Search, Sort & Layout Switcher --}}
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ $baseRoute }}" class="flex items-center gap-2 flex-wrap flex-1 xl:flex-initial">
                @if($folder !== '')<input type="hidden" name="folder" value="{{ $folder }}">@endif
                @if($type !== '')<input type="hidden" name="type" value="{{ $type }}">@endif
                @if($month !== '')<input type="hidden" name="month" value="{{ $month }}">@endif
                @if($activeStatus !== '')<input type="hidden" name="status" value="{{ $activeStatus }}">@endif

                <div class="relative flex-1 sm:w-56">
                    <i data-lucide="search" class="w-3.5 h-3.5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Search plate, owner, service..."
                        class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-xs bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                </div>

                <select name="sort" onchange="this.form.submit()" aria-label="Sort appointments"
                    class="border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="latest" {{ $sort === 'latest' ? 'selected' : '' }}>Sort: Newest</option>
                    <option value="date_asc" {{ $sort === 'date_asc' ? 'selected' : '' }}>Date (Earliest)</option>
                    <option value="date_desc" {{ $sort === 'date_desc' ? 'selected' : '' }}>Date (Latest)</option>
                    <option value="status" {{ $sort === 'status' ? 'selected' : '' }}>Status Priority</option>
                </select>

                <button type="submit" class="bg-slate-900 text-white px-3 py-1.5 rounded-lg text-xs font-semibold hover:bg-slate-800 transition">
                    Search
                </button>
                @if($hasActiveFilter)
                <a href="{{ $baseRoute }}" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-gray-200 text-gray-600 hover:bg-gray-50">
                    Reset
                </a>
                @endif
            </form>

            {{-- View Switcher --}}
            <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50" role="group" aria-label="View layout">
                <button type="button" @click="setView('details')"
                    :aria-pressed="(viewMode === 'details').toString()"
                    :class="viewMode === 'details' ? 'bg-white text-slate-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold transition"
                    title="Details list view">
                    <i data-lucide="list" class="w-3.5 h-3.5" aria-hidden="true"></i>
                    <span class="hidden sm:inline">Details</span>
                </button>
                <button type="button" @click="setView('grid')"
                    :aria-pressed="(viewMode === 'grid').toString()"
                    :class="viewMode === 'grid' ? 'bg-white text-slate-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold transition"
                    title="Tiles view">
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5" aria-hidden="true"></i>
                    <span class="hidden sm:inline">Tiles</span>
                </button>
            </div>

            {{-- Inspector Toggle --}}
            <button type="button" @click="showInspector = !showInspector"
                :aria-pressed="showInspector.toString()"
                :class="showInspector ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-semibold transition"
                title="Toggle preview inspector pane">
                <i data-lucide="panel-right" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span class="hidden sm:inline">Inspector</span>
            </button>
        </div>
    </div>

    {{-- 3-Pane Split Body --}}
    <div class="flex flex-col lg:flex-row min-h-[540px]">

        {{-- LEFT PANE: Folder Tree --}}
        <aside :class="showMobileFolders ? 'block' : 'hidden lg:block'"
            aria-label="Appointment folders"
            class="w-full lg:w-60 xl:w-64 shrink-0 border-b lg:border-b-0 lg:border-r border-gray-200/80 bg-slate-50/70 p-3 space-y-5 overflow-y-auto">

            {{-- Quick Access --}}
            <div>
                <p class="px-2.5 pb-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">Quick Access</p>
                <ul class="space-y-0.5 text-xs">
                    @php
                        $isAllActive = $folder === '' && $type === '' && $month === '' && $activeStatus === '';
                    @endphp
                    <li>
                        <a href="{{ $explorerHref() }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $isAllActive ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="layers" class="w-3.5 h-3.5 shrink-0 {{ $isAllActive ? 'text-blue-600' : 'text-gray-400' }}" aria-hidden="true"></i>
                                <span class="truncate">All Appointments</span>
                            </span>
                            <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded {{ $isAllActive ? 'bg-blue-100 text-blue-700' : 'text-gray-500' }}">{{ $statusCounts['all'] }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $explorerHref(['folder' => 'today']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $folder === 'today' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="calendar" class="w-3.5 h-3.5 shrink-0 {{ $folder === 'today' ? 'text-blue-600' : 'text-amber-500' }}" aria-hidden="true"></i>
                                <span class="truncate">Today</span>
                            </span>
                            <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded {{ $folder === 'today' ? 'bg-blue-100 text-blue-700' : 'text-gray-500' }}">{{ $explorerCounts['today'] }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $explorerHref(['folder' => 'upcoming']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $folder === 'upcoming' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0 {{ $folder === 'upcoming' ? 'text-blue-600' : 'text-sky-500' }}" aria-hidden="true"></i>
                                <span class="truncate">Upcoming</span>
                            </span>
                            <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded {{ $folder === 'upcoming' ? 'bg-blue-100 text-blue-700' : 'text-gray-500' }}">{{ $explorerCounts['upcoming'] }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $explorerHref(['folder' => 'past']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $folder === 'past' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="archive" class="w-3.5 h-3.5 shrink-0 {{ $folder === 'past' ? 'text-blue-600' : 'text-gray-400' }}" aria-hidden="true"></i>
                                <span class="truncate">Past / Archive</span>
                            </span>
                            <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded {{ $folder === 'past' ? 'bg-blue-100 text-blue-700' : 'text-gray-500' }}">{{ $explorerCounts['past'] }}</span>
                        </a>
                    </li>
                </ul>
            </div>

            {{-- By Status --}}
            <div>
                <p class="px-2.5 pb-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">Status Folders</p>
                <ul class="space-y-0.5 text-xs">
                    @foreach([
                        'pending' => ['Pending Review', 'bg-amber-400', $statusCounts['pending']],
                        'confirmed' => ['Confirmed', 'bg-blue-500', $statusCounts['confirmed']],
                        'completed' => ['Completed', 'bg-emerald-500', $statusCounts['completed']],
                        'cancelled' => ['Cancelled', 'bg-rose-500', $statusCounts['cancelled']],
                    ] as $stKey => [$stLabel, $stDot, $stCount])
                    <li>
                        <a href="{{ $explorerHref(['status' => $stKey]) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $activeStatus === $stKey ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <span class="w-2 h-2 rounded-full {{ $stDot }} shrink-0"></span>
                                <span class="truncate">{{ $stLabel }}</span>
                            </span>
                            <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded {{ $activeStatus === $stKey ? 'bg-blue-100 text-blue-700' : 'text-gray-500' }}">{{ $stCount }}</span>
                        </a>
                    </li>
                    @endforeach
                </ul>
            </div>

            {{-- By Customer / Source Type --}}
            <div>
                <p class="px-2.5 pb-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400">Source Type</p>
                <ul class="space-y-0.5 text-xs">
                    <li>
                        <a href="{{ $explorerHref(['type' => 'walkin']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $type === 'walkin' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="user-plus" class="w-3.5 h-3.5 shrink-0 text-blue-500" aria-hidden="true"></i>
                                <span class="truncate">Walk-in</span>
                            </span>
                            <span class="text-[11px] font-semibold text-gray-500">{{ $explorerCounts['walkin'] }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $explorerHref(['type' => 'corporate']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $type === 'corporate' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="building-2" class="w-3.5 h-3.5 shrink-0 text-amber-600" aria-hidden="true"></i>
                                <span class="truncate">Corporate Fleet</span>
                            </span>
                            <span class="text-[11px] font-semibold text-gray-500">{{ $explorerCounts['corporate'] }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $explorerHref(['type' => 'individual']) }}"
                            class="flex items-center justify-between px-2.5 py-2 rounded-lg transition {{ $type === 'individual' ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="user" class="w-3.5 h-3.5 shrink-0 text-emerald-600" aria-hidden="true"></i>
                                <span class="truncate">Individual</span>
                            </span>
                            <span class="text-[11px] font-semibold text-gray-500">{{ $explorerCounts['individual'] }}</span>
                        </a>
                    </li>
                </ul>
            </div>

            {{-- Monthly Archive Folders --}}
            @if($monthFolders->isNotEmpty())
            <div>
                <button type="button" @click="monthsOpen = !monthsOpen" :aria-expanded="monthsOpen.toString()"
                    class="w-full flex items-center justify-between px-2.5 pb-1.5 text-[10px] font-bold uppercase tracking-wider text-gray-400 hover:text-gray-600">
                    <span>Monthly Folders</span>
                    <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="monthsOpen ? 'rotate-180' : ''" aria-hidden="true"></i>
                </button>
                <ul x-show="monthsOpen" x-transition class="space-y-0.5 text-xs" @if($month === '') style="display:none" @endif>
                    @foreach($monthFolders as $mf)
                    @php
                        try {
                            $mLabel = \Carbon\Carbon::createFromFormat('Y-m', $mf->ym)->format('M Y');
                        } catch (\Throwable) {
                            $mLabel = $mf->ym;
                        }
                    @endphp
                    <li>
                        <a href="{{ $explorerHref(['month' => $mf->ym]) }}"
                            class="flex items-center justify-between px-2.5 py-1.5 rounded-lg transition {{ $month === $mf->ym ? 'bg-blue-50 text-blue-700 font-bold border border-blue-200/80' : 'text-gray-700 hover:bg-white font-medium' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <i data-lucide="folder" class="w-3.5 h-3.5 shrink-0 {{ $month === $mf->ym ? 'text-blue-600' : 'text-amber-400' }}" aria-hidden="true"></i>
                                <span class="truncate">{{ $mLabel }}</span>
                            </span>
                            <span class="text-[11px] font-semibold text-gray-500">{{ $mf->total }}</span>
                        </a>
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif
        </aside>

        {{-- CENTER PANE: Directory Listing (Details Table or Tiles Grid) --}}
        <div class="flex-1 min-w-0 flex flex-col bg-white">
            @if($appointments->isEmpty())
                <div class="flex-1 flex items-center justify-center p-10">
                    <x-empty-state icon="folder-open" title="This folder is empty" subtitle="No appointments match the current folder or search filter." />
                </div>
            @else
                {{-- DETAILS LIST VIEW --}}
                <div x-show="viewMode === 'details'" tabindex="0" role="region" aria-label="Appointments list"
                    class="flex-1 overflow-auto max-h-[640px]">
                    <table class="w-full text-left border-separate border-spacing-0">
                        <thead class="sticky top-0 z-10 bg-gray-50/95 backdrop-blur-sm">
                            <tr class="text-[11px] font-bold uppercase tracking-wider text-gray-500">
                                <th scope="col" class="px-4 py-3 border-b border-gray-200">Booking / Vehicle</th>
                                <th scope="col" class="px-4 py-3 border-b border-gray-200">Service</th>
                                <th scope="col" class="px-4 py-3 border-b border-gray-200 whitespace-nowrap">Schedule</th>
                                <th scope="col" class="px-4 py-3 border-b border-gray-200">Customer</th>
                                <th scope="col" class="px-4 py-3 border-b border-gray-200">Status</th>
                                <th scope="col" class="px-4 py-3 border-b border-gray-200 text-right">Open</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($appointments as $apt)
                            @php
                                $iconTone = match ($apt->status) {
                                    'completed' => 'bg-emerald-50 text-emerald-600 border-emerald-200',
                                    'confirmed' => 'bg-blue-50 text-blue-600 border-blue-200',
                                    'cancelled' => 'bg-rose-50 text-rose-600 border-rose-200',
                                    default => 'bg-amber-50 text-amber-600 border-amber-200',
                                };
                                $statusBadge = match ($apt->status) {
                                    'completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'confirmed' => 'bg-blue-50 text-blue-700 border-blue-200',
                                    'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-amber-50 text-amber-700 border-amber-200',
                                };
                                $statusDot = match ($apt->status) {
                                    'completed' => 'bg-emerald-500',
                                    'confirmed' => 'bg-blue-500',
                                    'cancelled' => 'bg-rose-500',
                                    default => 'bg-amber-500',
                                };
                                $rowUrl = "/{$rolePrefix}/appointments/{$apt->id}";
                            @endphp
                            <tr @click="selectItem({{ $apt->id }})"
                                @dblclick="window.location.href='{{ $rowUrl }}'"
                                :class="selectedId === {{ $apt->id }} ? 'bg-blue-50/70' : 'hover:bg-gray-50/80'"
                                class="cursor-pointer transition select-none">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <span class="w-8 h-8 rounded-lg border flex items-center justify-center shrink-0 {{ $iconTone }}">
                                            <i data-lucide="file-text" class="w-4 h-4" aria-hidden="true"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-1.5 py-0.5 rounded border border-gray-200">
                                                    {{ $apt->vehicle->plate_number ?? '—' }}
                                                </span>
                                                <span class="text-[11px] font-semibold text-gray-400">#{{ $apt->id }}</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 truncate max-w-[160px] mt-0.5" title="{{ $apt->vehicle->brand ?? '' }} {{ $apt->vehicle->model ?? '' }}">
                                                {{ $apt->vehicle->brand ?? '' }} {{ $apt->vehicle->model ?? '' }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 max-w-[200px]">
                                    <p class="text-xs font-semibold text-gray-900 truncate" title="{{ $apt->service_type }}">{{ $apt->service_type }}</p>
                                    @if($apt->jobCard)
                                    <span class="text-[10px] font-semibold text-blue-700 bg-blue-50 border border-blue-200 px-1.5 py-0.5 rounded mt-0.5 inline-block">
                                        Job #{{ $apt->jobCard->id }}
                                    </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <p class="text-xs font-bold text-gray-900">{{ \Carbon\Carbon::parse($apt->date)->format('d M Y') }}</p>
                                    <p class="text-[11px] text-gray-500">{{ $apt->time }}</p>
                                </td>
                                <td class="px-4 py-3 max-w-[190px]">
                                    @if($apt->is_walkin)
                                        <p class="text-xs font-semibold text-gray-900 truncate">{{ $apt->walkin_name ?? 'Walk-in Customer' }}</p>
                                        <span class="text-[10px] font-bold uppercase text-blue-700">Walk-in</span>
                                    @elseif(($apt->user->role ?? '') === 'corporate' && $apt->user?->company)
                                        <p class="text-xs font-bold text-gray-900 truncate">{{ $apt->user->company->name }}</p>
                                        <span class="text-[10px] text-amber-700 font-semibold">PIC: {{ $apt->user->name }}</span>
                                    @else
                                        <p class="text-xs font-semibold text-gray-900 truncate">{{ $apt->user->name ?? '—' }}</p>
                                        <span class="text-[10px] text-emerald-700 font-semibold">Individual</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $statusBadge }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $statusDot }}"></span>
                                        {{ ucfirst($apt->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ $rowUrl }}" @click.stop
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50 shadow-sm">
                                        <i data-lucide="eye" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i>
                                        <span>Open</span>
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- TILES / GRID VIEW --}}
                <div x-show="viewMode === 'grid'" style="display:none"
                    class="flex-1 overflow-auto max-h-[640px] p-4 grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-3 content-start">
                    @foreach($appointments as $apt)
                    @php
                        $rowUrl = "/{$rolePrefix}/appointments/{$apt->id}";
                        $tileBadge = match ($apt->status) {
                            'completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'confirmed' => 'bg-blue-50 text-blue-700 border-blue-200',
                            'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200',
                            default => 'bg-amber-50 text-amber-700 border-amber-200',
                        };
                    @endphp
                    <div @click="selectItem({{ $apt->id }})"
                        @dblclick="window.location.href='{{ $rowUrl }}'"
                        :class="selectedId === {{ $apt->id }} ? 'border-blue-500 ring-2 ring-blue-100 bg-blue-50/30' : 'border-gray-200 hover:border-gray-300 bg-white'"
                        class="rounded-xl border p-3.5 cursor-pointer transition shadow-sm flex flex-col justify-between gap-2.5">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-2 py-0.5 rounded border border-gray-200">
                                        {{ $apt->vehicle->plate_number ?? '—' }}
                                    </span>
                                    <span class="text-[11px] text-gray-400 font-semibold">#{{ $apt->id }}</span>
                                </div>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded border {{ $tileBadge }}">
                                    {{ ucfirst($apt->status) }}
                                </span>
                            </div>
                            <p class="text-xs font-bold text-gray-900 mt-2 truncate" title="{{ $apt->service_type }}">{{ $apt->service_type }}</p>
                            <p class="text-[11px] text-gray-500 truncate mt-0.5">
                                @if($apt->is_walkin)
                                    {{ $apt->walkin_name ?? 'Walk-in Customer' }}
                                @elseif(($apt->user->role ?? '') === 'corporate' && $apt->user?->company)
                                    {{ $apt->user->company->name }}
                                @else
                                    {{ $apt->user->name ?? '—' }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-gray-100 text-[11px] text-gray-500">
                            <span>{{ \Carbon\Carbon::parse($apt->date)->format('d M Y') }} · {{ $apt->time }}</span>
                            <a href="{{ $rowUrl }}" @click.stop class="font-semibold text-blue-600 hover:underline">Open &rarr;</a>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif

            {{-- Explorer Status Footer --}}
            <div class="px-4 py-2.5 border-t border-gray-200/80 bg-gray-50/70 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500">
                <div class="flex items-center gap-3">
                    <span>Showing {{ $appointments->firstItem() ?? 0 }}–{{ $appointments->lastItem() ?? 0 }} of {{ $appointments->total() }} items</span>
                    <template x-if="selected">
                        <span class="hidden sm:inline-flex items-center gap-1.5 text-gray-600 font-medium border-l border-gray-300 pl-3">
                            <span>Selected:</span>
                            <strong class="text-gray-900" x-text="'#' + selected.id + ' · ' + selected.plate"></strong>
                        </span>
                    </template>
                </div>
                @if($appointments->hasPages())
                <div>
                    {{ $appointments->links() }}
                </div>
                @endif
            </div>
        </div>

        {{-- RIGHT PANE: Preview / Quick-Action Inspector --}}
        <aside x-show="showInspector" x-transition
            aria-label="Appointment preview inspector"
            class="w-full lg:w-80 xl:w-96 shrink-0 border-t lg:border-t-0 lg:border-l border-gray-200/80 bg-slate-50/60 p-4 flex flex-col justify-between gap-4">
            <template x-if="selected">
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-2 pb-3 border-b border-gray-200/80">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-gray-400" x-text="'#' + selected.id"></span>
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold uppercase border"
                                    :class="selected.status === 'completed' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : (selected.status === 'confirmed' ? 'bg-blue-50 text-blue-700 border-blue-200' : (selected.status === 'cancelled' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200'))"
                                    x-text="selected.status"></span>
                            </div>
                            <h3 class="text-base font-extrabold text-gray-900 mt-1" x-text="selected.plate"></h3>
                            <p class="text-xs text-gray-500" x-text="selected.vehicle_label || 'Vehicle details'"></p>
                        </div>
                        <button type="button" @click="showInspector = false" class="text-gray-400 hover:text-gray-600 p-1" title="Close inspector">
                            <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                        </button>
                    </div>

                    <dl class="space-y-3 text-xs">
                        <div class="bg-white rounded-xl border border-gray-200/80 p-3">
                            <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Service Requested</dt>
                            <dd class="font-bold text-gray-900 mt-0.5" x-text="selected.service_type"></dd>
                            <dd class="text-gray-600 mt-1" x-show="selected.symptom" x-text="'Symptom: ' + selected.symptom"></dd>
                        </div>

                        <div class="bg-white rounded-xl border border-gray-200/80 p-3 grid grid-cols-2 gap-2">
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Date</dt>
                                <dd class="font-bold text-gray-900 mt-0.5" x-text="selected.date_formatted"></dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Time</dt>
                                <dd class="font-bold text-gray-900 mt-0.5" x-text="selected.time"></dd>
                            </div>
                        </div>

                        <div class="bg-white rounded-xl border border-gray-200/80 p-3">
                            <dt class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Customer / Source</dt>
                            <dd class="font-bold text-gray-900 mt-0.5" x-text="selected.customer_name"></dd>
                            <dd class="text-gray-500 mt-0.5" x-text="selected.customer_sub + ' · ' + selected.customer_contact"></dd>
                        </div>
                    </dl>

                    {{-- Direct Inspector Actions --}}
                    <div class="space-y-2 pt-2 border-t border-gray-200/80">
                        <a :href="selected.detail_url"
                            class="w-full inline-flex items-center justify-center gap-1.5 bg-slate-900 text-white hover:bg-slate-800 px-3.5 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                            <i data-lucide="eye" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span>Open Full Details</span>
                        </a>

                        <template x-if="selected.job_card_url">
                            <a :href="selected.job_card_url"
                                class="w-full inline-flex items-center justify-center gap-1.5 bg-blue-50 border border-blue-200 text-blue-700 hover:bg-blue-100 px-3.5 py-2 rounded-xl text-xs font-semibold transition">
                                <i data-lucide="clipboard-list" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span x-text="'View Job #' + selected.job_card_id"></span>
                            </a>
                        </template>

                        <template x-if="selected.status === 'confirmed' && !selected.job_card_url">
                            <a :href="selected.create_job_url"
                                class="w-full inline-flex items-center justify-center gap-1.5 bg-white border border-gray-200 text-slate-800 hover:bg-gray-50 px-3.5 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                                <i data-lucide="clipboard-plus" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span>Create Job Card</span>
                            </a>
                        </template>

                        <template x-if="selected.status === 'pending'">
                            <div class="grid grid-cols-2 gap-2">
                                <form method="POST" x-bind:action="selected.confirm_url"
                                    onsubmit="return confirmSubmit(event, {title: 'Confirm Appointment', message: 'Confirm this appointment and reserve shop bay?', confirmLabel: 'Confirm'});">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                        class="w-full inline-flex items-center justify-center gap-1 bg-blue-600 text-white hover:bg-blue-700 px-3 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                                        <i data-lucide="check-circle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        <span>Confirm</span>
                                    </button>
                                </form>
                                <form method="POST" x-bind:action="selected.cancel_url"
                                    onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                        class="w-full inline-flex items-center justify-center gap-1 bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 px-3 py-2 rounded-xl text-xs font-semibold transition">
                                        <i data-lucide="x-circle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        <span>Cancel</span>
                                    </button>
                                </form>
                            </div>
                        </template>

                        <template x-if="selected.status === 'confirmed'">
                            <div class="grid grid-cols-2 gap-2">
                                <form method="POST" x-bind:action="selected.complete_url"
                                    onsubmit="return confirmSubmit(event, {title: 'Complete Appointment', message: 'Mark this appointment as completed?', confirmLabel: 'Mark Completed'});">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                        class="w-full inline-flex items-center justify-center gap-1 bg-emerald-600 text-white hover:bg-emerald-700 px-3 py-2 rounded-xl text-xs font-semibold shadow-sm transition">
                                        <i data-lucide="check-circle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        <span>Complete</span>
                                    </button>
                                </form>
                                <form method="POST" x-bind:action="selected.cancel_url"
                                    onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                        class="w-full inline-flex items-center justify-center gap-1 bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 px-3 py-2 rounded-xl text-xs font-semibold transition">
                                        <i data-lucide="x-circle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        <span>Cancel</span>
                                    </button>
                                </form>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="!selected">
                <div class="flex-1 flex flex-col items-center justify-center text-center py-12 text-gray-400">
                    <i data-lucide="file-text" class="w-8 h-8 mb-2 opacity-50" aria-hidden="true"></i>
                    <p class="text-xs font-semibold text-gray-500">Select an appointment</p>
                    <p class="text-[11px] text-gray-400 mt-0.5">Click any row or tile to preview details and quick actions</p>
                </div>
            </template>
        </aside>
    </div>

    {{-- Admin Daily Capacity Modal --}}
    @if(auth()->user()->role === 'admin')
    <div x-show="showCapacityModal" x-transition.opacity
        @keydown.escape.window="if (showCapacityModal) showCapacityModal = false"
        role="dialog" aria-modal="true" aria-label="Daily booking capacity"
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-sm p-5" @click.outside="showCapacityModal = false">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                        <i data-lucide="gauge" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-sm font-bold text-gray-900">Daily Booking Capacity</h3>
                </div>
                <button type="button" @click="showCapacityModal = false" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>
            <p class="text-xs text-gray-500 mb-4">Set the maximum concurrent appointments allowed per working day.</p>
            <form method="POST" action="/admin/appointments/capacity" class="space-y-4">
                @csrf
                <div>
                    <label for="capacity-input" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Max Slots / Day *</label>
                    <input id="capacity-input" type="number" name="daily_appointment_capacity" value="{{ $capacity }}" min="1" max="200"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                        required>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showCapacityModal = false"
                        class="px-3.5 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit"
                        class="bg-slate-900 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-slate-800 shadow-sm">
                        Save Capacity
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
