<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('page-title', 'Vehicle Repair System')</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Modern Web Guidance: Stable scrollbar gutter & focus-not-obscured offsets */
        html {
            scrollbar-gutter: stable;
            scroll-padding-top: 5rem;
            scroll-padding-bottom: 5rem;
        }
        main#main-content {
            scroll-padding-top: 1.5rem;
            scroll-padding-bottom: 5rem;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }

        /* Modern Web Guidance: Balanced headlines to prevent orphan words */
        h1, h2, h3, .card-title { text-wrap: balance; }

        /* Modern Web Guidance: Contain scroll chaining under modal dialogs & overlays */
        dialog:modal, [role="dialog"], .modal-overlay, .modal-container {
            overscroll-behavior: contain;
        }

        /* Modern Web Guidance: Show validation feedback only after user interaction/blur */
        input:user-invalid, select:user-invalid, textarea:user-invalid {
            border-color: #ef4444 !important;
            background-color: #fffafb !important;
        }
        input:user-valid:not(:placeholder-shown):not([type="checkbox"]):not([type="radio"]) {
            border-color: #10b981;
        }

        /* Modern slim scrollbar without legacy webkit hacks */
        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm 10mm;
            }
            aside, header, nav, .no-print, [no-print] { display: none !important; }
            html, body {
                background: #ffffff !important;
                color: #111827 !important;
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .flex.h-screen { display: block !important; height: auto !important; overflow: visible !important; }
            .flex-1.flex.flex-col { display: block !important; height: auto !important; overflow: visible !important; }
            main { padding: 0 !important; margin: 0 !important; overflow: visible !important; max-width: 100% !important; }
        }
    </style>
    @stack('head')
</head>
<body class="bg-gray-100 min-h-screen" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">

    {{-- Accessibility: Skip to Main Content Link --}}
    <a href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2.5 focus:bg-slate-900 focus:text-white focus:rounded-xl focus:font-semibold focus:shadow-xl focus:ring-2 focus:ring-blue-400">
        Skip to main content
    </a>

    {{-- Mobile overlay --}}
    <div x-show="sidebarOpen"
        x-transition.opacity
        @click="sidebarOpen = false"
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-40 lg:hidden"
        style="display:none">
    </div>

    <div class="flex h-screen overflow-hidden">

        {{-- Sidebar --}}
        <aside id="app-sidebar" aria-label="Primary sidebar"
               class="fixed lg:static inset-y-0 left-0 z-50 w-64 bg-gray-900 text-white flex flex-col
                      transform transition-transform duration-300 ease-in-out
                      lg:translate-x-0"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'">

            {{-- Sidebar header --}}
            <div class="px-5 py-4 border-b border-gray-800 flex items-center justify-between">
                <a href="/" class="flex items-center gap-3 hover:opacity-90 transition">
                    <img src="/images/logo-rounded.png" alt="Teraju Setia Logo"
                        class="w-9 h-9 rounded-xl object-cover shadow-md shrink-0 border border-slate-700/80">
                    <div class="min-w-0">
                        <span class="block text-white text-sm font-extrabold tracking-tight leading-tight truncate">Teraju Setia</span>
                        <span class="block text-[11px] text-blue-400 font-semibold tracking-wide uppercase leading-tight">Vehicle System</span>
                    </div>
                </a>
                {{-- Close button mobile --}}
                <button type="button" @click="sidebarOpen = false" aria-label="Close navigation menu"
                    class="lg:hidden text-gray-400 hover:text-white p-1 rounded-lg hover:bg-gray-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"
                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            {{-- Nav links --}}
            <nav aria-label="Primary navigation" class="flex-1 px-3 py-4 space-y-0.5 overflow-y-auto">
                @php
                    $link = function($href, $icon, $label, $patterns, $badge = null, $exclude = []) {
                        $patterns = (array) $patterns;
                        $active   = request()->is(...$patterns);
                        if ($active && !empty($exclude) && request()->is(...(array) $exclude)) {
                            $active = false;
                        }
                        $base   = 'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium hover:bg-gray-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 focus-visible:ring-offset-2 focus-visible:ring-offset-gray-900 transition ';
                        $base  .= $active ? 'bg-gray-800 text-white font-semibold' : 'text-gray-300';
                        $aria   = $active ? ' aria-current="page"' : '';
                        $html   = '<a href="'.$href.'" class="'.$base.'"'.$aria.'>';
                        $html  .= '<i data-lucide="'.$icon.'" class="w-4 h-4 shrink-0" aria-hidden="true"></i>';
                        $html  .= '<span class="flex-1 truncate">'.$label.'</span>';
                        if ($badge) {
                            $html .= '<span class="bg-red-500 text-white text-xs font-bold px-2 py-0.5 rounded-full shrink-0">'.$badge.'</span>';
                        }
                        $html .= '</a>';
                        return $html;
                    };
                    $section = function($label) {
                        return '<p class="px-3 pt-4 pb-1 text-xs font-bold text-gray-400 uppercase tracking-wider first:pt-0">'.$label.'</p>';
                    };
                @endphp

                @if(auth()->user()->role === 'admin')
                    @php
                        $sidebarCounts = \Illuminate\Support\Facades\Cache::remember('sidebar_counts_admin', 30, function () {
                            $today = \Carbon\Carbon::today()->toDateString();
                            $in30Days = \Carbon\Carbon::today()->addDays(30)->toDateString();
                            return (array) \Illuminate\Support\Facades\DB::selectOne("
                                SELECT
                                    (SELECT COUNT(*) FROM appointments WHERE status = 'pending') as pending_appts,
                                    (SELECT COUNT(*) FROM spare_parts WHERE stock <= min_stock) as low_stock,
                                    (SELECT COUNT(*) FROM account_requests WHERE status = 'pending') as pending_requests,
                                    (SELECT COUNT(*) FROM purchase_orders WHERE status = 'draft') as draft_pos,
                                    (SELECT COUNT(*) FROM leave_requests WHERE status = 'pending') as pending_leave,
                                    (SELECT COUNT(*) FROM maintenance_alerts WHERE urgency = 'high' AND is_read = 0) as urgent_alerts,
                                    (SELECT COUNT(*) FROM company_documents WHERE expiry_date IS NOT NULL AND expiry_date >= ? AND expiry_date <= ? AND deleted_at IS NULL) as expiring_docs
                            ", [$today, $in30Days]);
                        });
                    @endphp

                    {!! $section('Overview') !!}
                    {!! $link('/admin/dashboard',       'layout-dashboard', 'Dashboard',         'admin/dashboard') !!}

                    {!! $section('Front Desk') !!}
                    {!! $link('/admin/appointments',    'calendar',         'Appointments',      'admin/appointments*', $sidebarCounts['pending_appts'] ?: null, 'admin/appointments/queue') !!}
                    {!! $link('/admin/appointments/queue', 'clock',         'Today\'s Queue',    'admin/appointments/queue') !!}
                    {!! $link('/admin/vehicles',        'car',              'Vehicles',          'admin/vehicles*') !!}
                    {!! $link('/admin/trip-logs',       'map-pin',          'Trip Logs',         'admin/trip-logs*') !!}

                    {!! $section('Workshop') !!}
                    {!! $link('/admin/job-cards',       'clipboard-list',   'Job Cards',         'admin/job-cards*', null, ['admin/job-cards/schedule','admin/job-cards/board']) !!}
                    {!! $link('/admin/job-cards/board', 'layout-grid',      'Job Board',         'admin/job-cards/board') !!}
                    {!! $link('/admin/job-cards/schedule', 'list-ordered',  'Job Schedule',      'admin/job-cards/schedule') !!}
                    {!! $link('/admin/maintenance',     'bell',             'Maintenance Alerts','admin/maintenance', $sidebarCounts['urgent_alerts'] ?: null, 'admin/maintenance-alerts*') !!}

                    {!! $section('Inventory') !!}
                    {!! $link('/admin/spare-parts',     'package',          'Inventory',         'admin/spare-parts*', $sidebarCounts['low_stock'] ?: null) !!}
                    {!! $link('/admin/suppliers',       'truck',            'Suppliers',         'admin/suppliers*') !!}
                    {!! $link('/admin/purchase-orders', 'shopping-cart',    'Purchase Orders',   'admin/purchase-orders*', $sidebarCounts['draft_pos'] ?: null) !!}

                    {!! $section('Finance') !!}
                    {!! $link('/admin/invoices',        'receipt',          'Invoices',          'admin/invoices*') !!}

                    {!! $section('People') !!}
                    {!! $link('/admin/users',           'users',            'Users',             'admin/users*') !!}
                    {!! $link('/admin/staff-management/roster', 'user-cog', 'Staff Management', 'admin/staff-management*', $sidebarCounts['pending_leave'] ?: null) !!}
                    {!! $link('/admin/companies',       'building-2',       'Companies',         'admin/companies*') !!}
                    {!! $link('/admin/documents',       'file-text',        'Document Hub',      'admin/documents*', $sidebarCounts['expiring_docs'] ?: null) !!}
                    {!! $link('/admin/account-requests','user-x',           'Account Requests',  'admin/account-requests*', $sidebarCounts['pending_requests'] ?: null) !!}

                    {!! $section('System') !!}
                    {!! $link('/pricing/job-types',             'list-checks',      'Job Types',                 'pricing/job-types*') !!}
                    {!! $link('/pricing/service-packages',      'layers',           'Service Packages',          'pricing/service-packages*') !!}
                    {!! $link('/admin/predictions/proofread',   'trending-down',    'Demand & Predictions',      'admin/predictions/proofread*') !!}
                    {!! $link('/admin/reports',                 'bar-chart-2',      'Reports',                   'admin/reports') !!}
                    {!! $link('/admin/activity-log',            'history',          'Activity Log',              'admin/activity-log*') !!}

                    @php
                        $isRdActive = request()->is(
                            'admin/researcher-panel*',
                            'admin/maintenance-alerts/researcher-panel*',
                            'admin/researcher-simulator*',
                            'admin/researcher-colab*',
                            'admin/maintenance-alerts/predictive-analytics*'
                        );
                    @endphp
                    <div class="mt-4 pt-3 border-t border-gray-800/80" x-data="{ open: {{ $isRdActive ? 'true' : 'false' }} }">
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                            class="w-full flex items-center justify-between px-3 py-2 text-[11px] font-semibold uppercase tracking-wider text-gray-400 hover:text-gray-200 rounded-lg transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400">
                            <span class="flex items-center gap-2">
                                <i data-lucide="flask-conical" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i>
                                <span>R&amp;D / AI Lab</span>
                            </span>
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-gray-500 transition-transform duration-150"
                                :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
                        </button>
                        <div x-show="open" x-transition class="mt-1 space-y-0.5" @if(!$isRdActive) style="display:none" @endif>
                            {!! $link('/admin/researcher-panel', 'microscope', 'Researcher Panel', ['admin/researcher-panel*', 'admin/maintenance-alerts/researcher-panel*']) !!}
                            {!! $link('/admin/researcher-simulator', 'sliders-horizontal', 'Interactive Simulator', ['admin/researcher-simulator*']) !!}
                            {!! $link('/admin/researcher-colab', 'terminal', 'ML Colab Lab', ['admin/researcher-colab*']) !!}
                            {!! $link('/admin/maintenance-alerts/predictive-analytics', 'cpu', 'ML Data & Training', 'admin/maintenance-alerts/predictive-analytics*') !!}
                        </div>
                    </div>

                @elseif(auth()->user()->role === 'staff')
                    {!! $section('Overview') !!}
                    {!! $link('/staff/dashboard',       'layout-dashboard', 'Dashboard',         'staff/dashboard') !!}

                    {!! $section('Front Desk') !!}
                    {!! $link('/staff/appointments/queue', 'clock',         'Today\'s Queue',    'staff/appointments/queue') !!}

                    {!! $section('Workshop') !!}
                    {!! $link('/staff/job-cards/board',    'layout-grid',   'Job Board',         'staff/job-cards/board') !!}
                    {!! $link('/staff/job-cards/schedule', 'list-ordered',  'Job Schedule',      'staff/job-cards/schedule') !!}
                    {!! $link('/staff/inventory',       'package',          'Inventory',         'staff/inventory') !!}
                    @if(auth()->user()->hasPermission('pricing.manage'))
                    {!! $link('/pricing/job-types',     'list-checks',      'Job Types',         'pricing/job-types*') !!}
                    {!! $link('/pricing/service-packages', 'layers',        'Service Packages',  'pricing/service-packages*') !!}
                    @endif

                    {!! $section('Finance') !!}
                    {!! $link('/staff/invoices',        'receipt',          'Invoices',          'staff/invoices*') !!}
                    @if(auth()->user()->hasPermission('invoice.manage'))
                    {!! $link('/staff-management/salary', 'wallet',         'Salary Payments',   'staff-management/salary') !!}
                    @endif
                    @if(auth()->user()->hasPermission('documents.view'))
                    {!! $link('/admin/documents',       'file-text',        'Document Hub',      'admin/documents*') !!}
                    @endif

                    {!! $section('My Account') !!}
                    {!! $link('/staff/staff-management/attendance', 'clock-4', 'My Attendance',  'staff/staff-management/attendance') !!}
                    {!! $link('/staff/staff-management/leave',      'calendar-off', 'Leave',     'staff/staff-management/leave') !!}
                    {!! $link('/staff/staff-management/salary',     'wallet',       'My Salary',  'staff/staff-management/salary') !!}

                @elseif(auth()->user()->role === 'coordinator')
                    @php
                        $coordStats = \Illuminate\Support\Facades\Cache::remember('sidebar_counts_coordinator', 30, function () {
                            return [
                                'stale'     => \App\Models\JobCard::where('current_stage','!=','completed')->where('updated_at','<', now()->subHours(3))->count(),
                                'low_stock' => \App\Models\SparePart::whereColumn('stock','<=','min_stock')->count(),
                                'appts'     => \App\Models\Appointment::whereDate('date', today())->where('status','confirmed')->count(),
                            ];
                        });
                    @endphp
                    {!! $section('Overview') !!}
                    {!! $link('/coordinator/dashboard', 'layout-dashboard', 'Dashboard',         'coordinator/dashboard') !!}

                    {!! $section('Front Desk') !!}
                    {!! $link('/coordinator/appointments',       'calendar',        'Appointments',   'coordinator/appointments*', null, 'coordinator/appointments/queue') !!}
                    {!! $link('/coordinator/appointments/queue', 'clock',           'Today\'s Queue', 'coordinator/appointments/queue', $coordStats['appts'] ?: null) !!}

                    {!! $section('Repair Progress') !!}
                    {!! $link('/coordinator/job-cards',          'clipboard-check', 'Job Cards',      'coordinator/job-cards*', $coordStats['stale'] ?: null, ['coordinator/job-cards/schedule', 'coordinator/job-cards/board']) !!}
                    {!! $link('/coordinator/job-cards/board',    'layout-grid',     'Job Board',      'coordinator/job-cards/board') !!}
                    {!! $link('/coordinator/job-cards/schedule', 'list-ordered',    'Job Schedule',   'coordinator/job-cards/schedule') !!}

                    {!! $section('Inventory') !!}
                    {!! $link('/coordinator/inventory',          'package',         'Inventory',      'coordinator/inventory*', $coordStats['low_stock'] ?: null) !!}

                    {!! $section('Finance') !!}
                    {!! $link('/coordinator/invoices',           'receipt',         'Invoices',       'coordinator/invoices*') !!}

                    {!! $section('My Account') !!}
                    {!! $link('/coordinator/staff-management/attendance', 'clock-4', 'My Attendance',  'coordinator/staff-management/attendance') !!}
                    {!! $link('/coordinator/staff-management/leave',      'calendar-off', 'Leave',     'coordinator/staff-management/leave') !!}
                    {!! $link('/coordinator/staff-management/salary',     'wallet',       'My Salary',  'coordinator/staff-management/salary') !!}

                @elseif(auth()->user()->role === 'corporate')
                    {!! $section('Overview') !!}
                    {!! $link('/client/dashboard',      'layout-dashboard', 'Dashboard',         'client/dashboard') !!}

                    {!! $section('Fleet') !!}
                    {!! $link('/client/appointments',   'calendar',         'Appointments',      'client/appointments*') !!}
                    {!! $link('/client/vehicles',       'car',              'My Fleet',          'client/vehicles*') !!}
                    {!! $link('/client/trip-logs',      'map-pin',          'Trip Logs',         'client/trip-logs*') !!}
                    {!! $link('/client/maintenance',    'bell',             'Maintenance Alerts','client/maintenance*') !!}
                    {!! $link('/client/fleet-check',    'cpu',              'Bulk Fleet Check',  'client/fleet-check*') !!}
                    {!! $link('/client/fleet-health-report', 'activity',     'Fleet Health Report','client/fleet-health-report*') !!}

                    {!! $section('Finance') !!}
                    {!! $link('/client/invoices',       'receipt',          'Invoices',          'client/invoices*') !!}
                    {!! $link('/client/statement',      'file-text',        'Fleet Statement',   'client/statement*') !!}

                    {!! $section('Company') !!}
                    {!! $link('/client/company',        'building-2',       'Company',           'client/company*') !!}

                @elseif(auth()->user()->role === 'individual')
                    @php
                        $myAlertBadge = \Illuminate\Support\Facades\Cache::remember('sidebar_alerts_user_'.auth()->id(), 30, function () {
                            return \App\Models\MaintenanceAlert::whereIn(
                                'vehicle_id',
                                \App\Models\Vehicle::where('user_id', auth()->id())->pluck('id')
                            )->where('is_read', false)->count();
                        });
                    @endphp

                    {!! $section('Overview') !!}
                    {!! $link('/customer/dashboard',    'layout-dashboard', 'Dashboard',         'customer/dashboard') !!}

                    {!! $section('My Vehicles') !!}
                    {!! $link('/customer/appointments', 'calendar',         'Appointments',      'customer/appointments*') !!}
                    {!! $link('/customer/vehicles',     'car',              'My Vehicles',       'customer/vehicles*') !!}
                    {!! $link('/customer/trip-logs',    'map-pin',          'Trip Logs',         'customer/trip-logs*') !!}
                    {!! $link('/customer/maintenance',  'bell',             'Maintenance Alerts','customer/maintenance*', $myAlertBadge ?: null) !!}

                    {!! $section('Finance') !!}
                    {!! $link('/customer/invoices',     'receipt',          'Invoices',          'customer/invoices*') !!}
                @endif
            </nav>

            {{-- User info --}}
            <div class="px-4 py-3 border-t border-gray-700">
                <div class="flex items-center gap-3">
                    <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->name }}"
                        class="w-8 h-8 rounded-full object-cover border border-gray-600 shrink-0">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-white truncate">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-gray-400 capitalize">
                            {{ auth()->user()->role }}{{ auth()->user()->staff_role_label ? ' · '.auth()->user()->staff_role_label : '' }}
                        </p>
                    </div>
                    <form method="POST" action="/logout">
                        @csrf
                        <button type="submit" title="Logout" aria-label="Logout"
                            class="text-gray-400 hover:text-white shrink-0 rounded-lg p-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                                <polyline points="16 17 21 12 16 7"/>
                                <line x1="21" y1="12" x2="9" y2="12"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main content --}}
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">

            @php
                $crumbs = \App\Support\BreadcrumbBuilder::build(request(), auth()->user());
            @endphp

            {{-- Top bar --}}
            <header class="bg-white border-b px-4 py-3 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    {{-- Hamburger --}}
                    <button type="button" @click="sidebarOpen = true"
                        aria-label="Open navigation menu"
                        :aria-expanded="sidebarOpen.toString()"
                        aria-controls="app-sidebar"
                        class="lg:hidden text-gray-500 hover:text-gray-700 p-1 shrink-0 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="3" y1="6" x2="21" y2="6"/>
                            <line x1="3" y1="12" x2="21" y2="12"/>
                            <line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>

                    {{-- Universal back button (hidden on each role's own dashboard, since that's "home") --}}
                    @unless(request()->is('*/dashboard'))
                    <button type="button" onclick="history.back()" title="Go back" aria-label="Go back"
                        class="text-gray-400 hover:text-gray-700 p-1 shrink-0 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 12H5M12 19l-7-7 7-7"/>
                        </svg>
                    </button>
                    @endunless

                    <div class="min-w-0">
                        @if(count($crumbs) > 1)
                        <nav aria-label="Breadcrumb" class="hidden sm:inline-flex items-center gap-0.5 max-w-full overflow-x-auto rounded-md bg-slate-50 border border-slate-200/90 px-1.5 py-0.5 text-[11px] leading-tight mb-1">
                            @foreach($crumbs as $i => $crumb)
                                @if($i > 0)
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                    class="w-3 h-3 text-slate-300 shrink-0" aria-hidden="true">
                                    <polyline points="9 18 15 12 9 6"/>
                                </svg>
                                @endif
                                @if($i === count($crumbs) - 1)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-white text-slate-900 font-semibold border border-slate-200/80 truncate whitespace-nowrap" aria-current="page">{{ $crumb['label'] }}</span>
                                @elseif($crumb['href'] !== null)
                                    <a href="{{ $crumb['href'] }}"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-slate-600 font-medium hover:bg-white hover:text-blue-600 transition shrink-0 whitespace-nowrap">
                                        @if($crumb['kind'] === 'root')
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                            class="w-3 h-3 text-slate-400 shrink-0" aria-hidden="true">
                                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                            <polyline points="9 22 9 12 15 12 15 22"/>
                                        </svg>
                                        @endif
                                        <span>{{ $crumb['label'] }}</span>
                                    </a>
                                @else
                                    <span class="inline-flex items-center gap-1 px-1 py-0.5 text-slate-500 font-medium shrink-0 whitespace-nowrap">
                                        @if($crumb['kind'] === 'folder')
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                            class="w-3 h-3 text-slate-400/80 shrink-0" aria-hidden="true">
                                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                                        </svg>
                                        @endif
                                        <span>{{ $crumb['label'] }}</span>
                                    </span>
                                @endif
                            @endforeach
                        </nav>
                        @endif
                        <h1 class="text-xl font-bold text-gray-900 tracking-tight truncate">@yield('page-title', 'Dashboard')</h1>
                        <p class="text-xs text-gray-500 font-medium hidden sm:block mt-0.5">{{ now()->format('l, d F Y') }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">

                    {{-- Global Quick Plate / Job / Invoice Search --}}
                    <div class="relative" x-data="quickSearchComponent()"
                        @click.outside="open = false; mobileOpen = false"
                        @keydown.escape.window="open = false; mobileOpen = false"
                        @keydown.window="handleShortcut($event)">

                        {{-- Desktop search input --}}
                        <div class="hidden md:block relative w-64 xl:w-80">
                            <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                            <input x-ref="desktopInput"
                                type="search"
                                x-model="query"
                                @input="onInput()"
                                @focus="if (query.trim().length >= 2) open = true"
                                placeholder="Search plate, job #, invoice..."
                                aria-label="Quick search by plate, job card, or invoice"
                                class="w-full pl-9 pr-14 py-1.5 text-xs bg-gray-50 border border-gray-200 rounded-xl text-gray-800 placeholder-gray-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500 transition">
                            <span x-show="!loading && query.length === 0"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-mono font-semibold text-gray-500 bg-white border border-gray-200 rounded px-1.5 py-0.5 pointer-events-none">
                                /
                            </span>
                            <span x-show="loading" style="display:none"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-semibold text-blue-600">
                                ...
                            </span>
                        </div>

                        {{-- Mobile search trigger button --}}
                        <button type="button"
                            @click="mobileOpen = !mobileOpen; if (mobileOpen) { $nextTick(() => $refs.mobileInput?.focus()); }"
                            aria-label="Open quick search"
                            :aria-expanded="mobileOpen.toString()"
                            class="md:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            title="Quick Search">
                            <i data-lucide="search" class="w-5 h-5" aria-hidden="true"></i>
                        </button>

                        {{-- Mobile search drawer --}}
                        <div x-show="mobileOpen" x-transition style="display:none"
                            class="md:hidden fixed inset-x-3 top-16 bg-white rounded-xl shadow-xl border border-gray-200 p-3 z-40">
                            <div class="relative">
                                <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>
                                <input x-ref="mobileInput"
                                    type="search"
                                    x-model="query"
                                    @input="onInput()"
                                    placeholder="Search plate, job #, invoice..."
                                    aria-label="Quick search by plate, job card, or invoice"
                                    class="w-full pl-9 pr-3 py-2 text-xs bg-gray-50 border border-gray-200 rounded-lg text-gray-800 placeholder-gray-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                            </div>
                        </div>

                        {{-- Shared results dropdown --}}
                        <div x-show="(open || mobileOpen) && query.trim().length >= 2"
                            x-transition
                            role="region"
                            aria-label="Quick search results"
                            style="display:none"
                            class="fixed md:absolute inset-x-3 md:inset-x-auto md:right-0 top-28 md:top-auto md:mt-2 md:w-96 max-h-[70vh] overflow-y-auto bg-white rounded-xl shadow-2xl border border-gray-200 py-2 z-40 text-left">
                            <div x-show="loading" class="px-4 py-3 text-xs text-gray-500">Searching workshop records...</div>
                            <div x-show="!loading && !hasResults()" class="px-4 py-4 text-xs text-gray-500 text-center">
                                No matching vehicles, jobs, appointments, or invoices found for "<span class="font-semibold text-gray-800" x-text="query.trim()"></span>".
                            </div>

                            <template x-for="group in resultGroups()" :key="group.key">
                                <div x-show="group.items.length > 0" class="border-b border-gray-100 last:border-b-0 py-1">
                                    <p class="px-4 py-1 text-[10px] font-bold uppercase tracking-wider text-gray-500" x-text="group.label"></p>
                                    <template x-for="item in group.items" :key="group.key + '-' + item.id">
                                        <a :href="item.url"
                                            class="flex items-center justify-between gap-3 px-4 py-2 hover:bg-gray-50 focus-visible:bg-blue-50 focus-visible:outline-none transition">
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-gray-900 truncate" x-text="item.title"></p>
                                                <p class="text-[11px] text-gray-500 truncate" x-text="item.subtitle"></p>
                                            </div>
                                            <span class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full border"
                                                :class="{
                                                    'bg-emerald-50 text-emerald-700 border-emerald-200': item.badge_tone === 'emerald',
                                                    'bg-amber-50 text-amber-800 border-amber-200': item.badge_tone === 'amber',
                                                    'bg-rose-50 text-rose-700 border-rose-200': item.badge_tone === 'rose',
                                                    'bg-blue-50 text-blue-700 border-blue-200': item.badge_tone === 'blue'
                                                }"
                                                x-text="item.badge"></span>
                                        </a>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Notifications bell (admin — surfaces the same counts that badge the sidebar) --}}
                    @if(auth()->user()->role === 'admin')
                    @php
                        $adminNotifications = \App\Models\Notification::where('user_id', auth()->id())->latest()->take(6)->get();
                        $adminUnreadNotifications = $adminNotifications->where('is_read', false)->count();
                        $totalAlerts = collect($sidebarCounts ?? [])->sum() + $adminUnreadNotifications;
                    @endphp
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false">
                        <button type="button" @click="open = !open"
                            aria-label="Notifications"
                            :aria-expanded="open.toString()"
                            aria-haspopup="true"
                            class="relative p-2 rounded-lg text-gray-500 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" title="Notifications">
                            <i data-lucide="bell" class="w-5 h-5" aria-hidden="true"></i>
                            @if($totalAlerts > 0)
                            <span class="absolute -top-0.5 -right-0.5 bg-red-500 text-white text-[10px] leading-none rounded-full w-4 h-4 flex items-center justify-center font-semibold">
                                {{ $totalAlerts > 9 ? '9+' : $totalAlerts }}
                            </span>
                            @endif
                        </button>
                        <div x-show="open" x-transition
                            class="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] bg-white rounded-lg shadow-lg border py-2 z-30"
                            style="display:none">
                            <p class="px-4 py-1.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Needs Attention</p>
                            @if(!empty($sidebarCounts['pending_appts']))
                            <a href="/admin/appointments?status=pending" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Pending appointments</span>
                                <span class="bg-yellow-100 text-yellow-700 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['pending_appts'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['low_stock']))
                            <a href="/admin/spare-parts" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Low stock parts</span>
                                <span class="bg-red-100 text-red-600 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['low_stock'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['pending_requests']))
                            <a href="/admin/account-requests" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Account requests</span>
                                <span class="bg-purple-100 text-purple-600 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['pending_requests'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['draft_pos']))
                            <a href="/admin/purchase-orders" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Draft purchase orders</span>
                                <span class="bg-orange-100 text-orange-600 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['draft_pos'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['pending_leave']))
                            <a href="/admin/staff-management/leave" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Leave requests</span>
                                <span class="bg-blue-100 text-blue-600 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['pending_leave'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['urgent_alerts']))
                            <a href="/admin/maintenance" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Urgent maintenance</span>
                                <span class="bg-red-100 text-red-600 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['urgent_alerts'] }}</span>
                            </a>
                            @endif
                            @if(!empty($sidebarCounts['expiring_docs']))
                            <a href="/admin/documents?expiry_status=expiring_soon" class="flex justify-between items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <span>Expiring documents</span>
                                <span class="bg-amber-100 text-amber-700 text-xs px-2 py-0.5 rounded-full">{{ $sidebarCounts['expiring_docs'] }}</span>
                            </a>
                            @endif
                            @if($totalAlerts === 0)
                            <p class="px-4 py-3 text-sm text-gray-500">You're all caught up.</p>
                            @endif

                            @if($adminNotifications->isNotEmpty())
                            <div class="border-t border-gray-100 my-1 pt-1">
                                <div class="flex justify-between items-center px-4 py-1.5">
                                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Notifications</p>
                                    @if($adminUnreadNotifications > 0)
                                    <form method="POST" action="/notifications/read-all">
                                        @csrf
                                        <button type="submit" class="text-xs text-blue-600 hover:underline">Mark all read</button>
                                    </form>
                                    @endif
                                </div>
                                @foreach($adminNotifications as $n)
                                <a href="/notifications/{{ $n->id }}/go" class="block px-4 py-2 hover:bg-gray-50 {{ !$n->is_read ? 'bg-blue-50/50' : '' }}">
                                    <div class="flex items-start gap-2">
                                        <span class="w-1.5 h-1.5 rounded-full {{ !$n->is_read ? 'bg-blue-500' : '' }} mt-1.5 shrink-0"></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-medium text-gray-800 truncate">{{ $n->title }}</p>
                                            <p class="text-[11px] text-gray-500 mt-0.5 line-clamp-1">{{ $n->message }}</p>
                                            <p class="text-[10px] text-gray-500 mt-0.5">{{ $n->created_at->diffForHumans() }}</p>
                                        </div>
                                    </div>
                                </a>
                                @endforeach
                            </div>
                            @endif
                        </div>
                    </div>

                    {{-- Notifications bell — staff / corporate / individual --}}
                    @elseif(in_array(auth()->user()->role, ['staff','corporate','individual']))
                    @php
                        $myNotifications = \App\Models\Notification::where('user_id', auth()->id())->latest()->take(8)->get();
                        $myUnreadCount   = \App\Models\Notification::where('user_id', auth()->id())->where('is_read', false)->count();
                    @endphp
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false">
                        <button type="button" @click="open = !open"
                            aria-label="Notifications"
                            :aria-expanded="open.toString()"
                            aria-haspopup="true"
                            class="relative p-2 rounded-lg text-gray-500 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" title="Notifications">
                            <i data-lucide="bell" class="w-5 h-5" aria-hidden="true"></i>
                            @if($myUnreadCount > 0)
                            <span class="absolute -top-0.5 -right-0.5 bg-red-500 text-white text-[10px] leading-none rounded-full w-4 h-4 flex items-center justify-center font-semibold">
                                {{ $myUnreadCount > 9 ? '9+' : $myUnreadCount }}
                            </span>
                            @endif
                        </button>
                        <div x-show="open" x-transition
                            class="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] bg-white rounded-lg shadow-lg border py-2 z-30"
                            style="display:none">
                            <div class="flex justify-between items-center px-4 py-1.5">
                                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Notifications</p>
                                @if($myUnreadCount > 0)
                                <form method="POST" action="/notifications/read-all">
                                    @csrf
                                    <button type="submit" class="text-xs text-blue-600 hover:underline">Mark all read</button>
                                </form>
                                @endif
                            </div>
                            @forelse($myNotifications as $n)
                            <a href="/notifications/{{ $n->id }}/go" class="block px-4 py-2.5 hover:bg-gray-50 {{ !$n->is_read ? 'bg-blue-50/50' : '' }}">
                                <div class="flex items-start gap-2">
                                    <span class="w-1.5 h-1.5 rounded-full {{ !$n->is_read ? 'bg-blue-500' : '' }} mt-1.5 shrink-0"></span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-gray-800 truncate">{{ $n->title }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5 line-clamp-2">{{ $n->message }}</p>
                                        <p class="text-[11px] text-gray-500 mt-1">{{ $n->created_at->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </a>
                            @empty
                            <p class="px-4 py-3 text-sm text-gray-500">No notifications yet.</p>
                            @endforelse
                        </div>
                    </div>
                    @endif

                    {{-- Profile dropdown --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false">
                        <button type="button" @click="open = !open"
                            aria-label="User account menu"
                            :aria-expanded="open.toString()"
                            aria-haspopup="true"
                            class="flex items-center gap-2 hover:bg-gray-100 rounded-lg px-2 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                            <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->name }}"
                                class="w-8 h-8 rounded-full object-cover border-2 border-blue-400">
                            <span class="text-sm font-medium text-gray-700 hidden sm:block truncate max-w-32">
                                {{ auth()->user()->name }}
                            </span>
                            <i data-lucide="chevron-down" class="w-4 h-4 text-gray-400 hidden sm:block" aria-hidden="true"></i>
                        </button>
                        <div x-show="open" x-transition
                            class="absolute right-0 mt-2 w-56 max-w-[calc(100vw-2rem)] bg-white rounded-lg shadow-lg border py-2 z-30"
                            style="display:none">
                            <div class="px-4 py-2 border-b">
                                <p class="text-sm font-semibold text-gray-800 truncate">{{ auth()->user()->name }}</p>
                                <p class="text-xs text-gray-500 truncate">{{ auth()->user()->email }}</p>
                            </div>
                            <a href="/profile" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i data-lucide="user" class="w-4 h-4 text-gray-400" aria-hidden="true"></i> My Profile
                            </a>
                            <form method="POST" action="/logout">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <i data-lucide="log-out" class="w-4 h-4" aria-hidden="true"></i> Logout
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Flash messages --}}
            @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)"
                role="status" aria-live="polite"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 -translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="mx-4 mt-4 p-3.5 bg-emerald-50 text-emerald-800 rounded-xl text-sm border border-emerald-200 no-print flex items-center justify-between shadow-sm">
                <div class="flex items-center gap-2.5 min-w-0">
                    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0" aria-hidden="true"></i>
                    <span class="break-words font-medium">{{ session('success') }}</span>
                </div>
                <button type="button" @click="show = false" aria-label="Dismiss notification"
                    class="text-emerald-500 hover:text-emerald-800 p-1 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 transition shrink-0 ml-2" title="Dismiss">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>
            @endif
            @if(session('error'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)"
                role="alert" aria-live="assertive"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 -translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="mx-4 mt-4 p-3.5 bg-rose-50 text-rose-800 rounded-xl text-sm border border-rose-200 no-print flex items-center justify-between shadow-sm">
                <div class="flex items-center gap-2.5 min-w-0">
                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 shrink-0" aria-hidden="true"></i>
                    <span class="break-words font-medium">{{ session('error') }}</span>
                </div>
                <button type="button" @click="show = false" aria-label="Dismiss error"
                    class="text-rose-500 hover:text-rose-800 p-1 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 transition shrink-0 ml-2" title="Dismiss">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>
            @endif

            @if($errors->any() && !View::hasSection('hide-global-errors'))
            <div x-data="{ show: true }" x-show="show" x-init="$nextTick(() => $el.focus())"
                id="validation-error-summary"
                role="alert"
                aria-live="assertive"
                aria-labelledby="validation-error-heading"
                tabindex="-1"
                class="mx-4 mt-4 p-4 bg-rose-50 text-rose-900 rounded-xl text-sm border border-rose-200 no-print shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" aria-hidden="true"></i>
                        <div class="min-w-0">
                            <p id="validation-error-heading" class="font-bold text-rose-900">Please fix the following {{ $errors->count() === 1 ? 'error' : 'errors' }}:</p>
                            <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-rose-800">
                                @foreach($errors->all() as $err)
                                    <li class="break-words">{{ $err }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <button type="button" @click="show = false" aria-label="Dismiss validation errors"
                        class="text-rose-500 hover:text-rose-800 p-1 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 transition shrink-0" title="Dismiss">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            @endif

            {{-- Page content --}}
            <main id="main-content" class="flex-1 overflow-y-auto p-4 pb-24 lg:p-6 lg:pb-10 focus:outline-none" tabindex="-1">
                @yield('content')
            </main>
        </div>
    </div>

    {{-- Chatbot widget --}}
    @include('partials.chatbot')

    {{-- Global toast notification — replaces native alert() popups --}}
    <div x-data
        x-show="$store.toast.open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        :role="$store.toast.type === 'error' ? 'alert' : 'status'"
        :aria-live="$store.toast.type === 'error' ? 'assertive' : 'polite'"
        class="fixed top-4 right-4 z-[70] max-w-sm w-[calc(100vw-2rem)] rounded-xl border px-4 py-3 shadow-lg flex items-start justify-between gap-3 text-xs font-medium no-print"
        :class="{
            'bg-rose-50 text-rose-900 border-rose-200': $store.toast.type === 'error',
            'bg-emerald-50 text-emerald-900 border-emerald-200': $store.toast.type === 'success',
            'bg-blue-50 text-blue-900 border-blue-200': $store.toast.type === 'info'
        }"
        style="display:none">
        <span class="break-words leading-relaxed" x-text="$store.toast.message"></span>
        <button type="button" @click="$store.toast.close()" aria-label="Dismiss notification"
            class="shrink-0 p-1 rounded-md opacity-70 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
            <i data-lucide="x" class="w-3.5 h-3.5" aria-hidden="true"></i>
        </button>
    </div>

    {{-- Global confirm dialog — replaces native confirm() popups with a
         styled modal. Trigger from any form via:
         onsubmit="return confirmSubmit(event, {title:'...', message:'...', confirmLabel:'Delete'})" --}}
    <div x-data
        x-show="$store.confirmDialog.open"
        @keydown.escape.window="if ($store.confirmDialog.open) $store.confirmDialog.close()"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-dialog-title"
        aria-describedby="confirm-dialog-message"
        x-transition.opacity
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] flex items-center justify-center p-4 no-print"
        style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-sm p-6" @click.outside="$store.confirmDialog.close()">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                    <i data-lucide="alert-triangle" class="w-5 h-5 text-red-600" aria-hidden="true"></i>
                </div>
                <h3 id="confirm-dialog-title" class="text-base font-semibold text-gray-800" x-text="$store.confirmDialog.title"></h3>
            </div>
            <p id="confirm-dialog-message" class="text-sm text-gray-500 mb-5" x-text="$store.confirmDialog.message"></p>
            <div class="flex gap-3 justify-end">
                <button type="button" id="confirm-dialog-cancel" x-ref="confirmCancelBtn" @click="$store.confirmDialog.close()"
                    class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition">
                    Cancel
                </button>
                <button type="button" @click="$store.confirmDialog.confirm()"
                    class="px-4 py-2 bg-rose-600 text-white rounded-xl text-xs font-bold hover:bg-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition shadow-sm"
                    x-text="$store.confirmDialog.confirmLabel">
                </button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.store('toast', {
                open: false,
                message: '',
                type: 'error',
                timer: null,
                show(message, type = 'error', duration = 6000) {
                    if (this.timer) clearTimeout(this.timer);
                    this.message = message;
                    this.type = type;
                    this.open = true;
                    if (duration > 0) {
                        this.timer = setTimeout(() => this.close(), duration);
                    }
                },
                close() {
                    this.open = false;
                    if (this.timer) {
                        clearTimeout(this.timer);
                        this.timer = null;
                    }
                },
            });

            Alpine.store('confirmDialog', {
                open: false,
                title: 'Are you sure?',
                message: 'This action cannot be undone.',
                confirmLabel: 'Confirm',
                pendingForm: null,
                onConfirm: null,
                previousFocus: null,
                request(form, options = {}) {
                    this.previousFocus = document.activeElement;
                    this.pendingForm  = form;
                    this.onConfirm    = options.onConfirm || null;
                    this.title        = options.title || 'Are you sure?';
                    this.message      = options.message || 'This action cannot be undone.';
                    this.confirmLabel = options.confirmLabel || 'Confirm';
                    this.open = true;
                    requestAnimationFrame(() => {
                        const cancelBtn = document.getElementById('confirm-dialog-cancel');
                        if (cancelBtn) cancelBtn.focus();
                    });
                },
                confirm() {
                    const cb = this.onConfirm;
                    const form = this.pendingForm;
                    this.close();
                    if (form) {
                        form.submit();
                    } else if (typeof cb === 'function') {
                        cb();
                    }
                },
                close() {
                    this.open = false;
                    this.pendingForm = null;
                    this.onConfirm = null;
                    if (this.previousFocus && typeof this.previousFocus.focus === 'function') {
                        this.previousFocus.focus();
                    }
                    this.previousFocus = null;
                },
            });
        });

        function confirmSubmit(event, options = {}) {
            event.preventDefault();
            window.Alpine.store('confirmDialog').request(event.target, options);
            return false;
        }

        function confirmAction(options, onConfirm) {
            window.Alpine.store('confirmDialog').request(null, Object.assign({}, options, { onConfirm }));
        }

        function notifyToast(message, type = 'error', duration = 6000) {
            if (window.Alpine && window.Alpine.store('toast')) {
                window.Alpine.store('toast').show(message, type, duration);
            }
        }

        function quickSearchComponent() {
            return {
                query: '',
                open: false,
                mobileOpen: false,
                loading: false,
                debounceTimer: null,
                results: { vehicles: [], job_cards: [], appointments: [], invoices: [] },

                handleShortcut(e) {
                    const tag = document.activeElement?.tagName;
                    const inInput = ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || document.activeElement?.isContentEditable;
                    if ((e.key === '/' && !inInput && !e.ctrlKey && !e.metaKey && !e.altKey) ||
                        ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
                        e.preventDefault();
                        if (window.innerWidth < 768) {
                            this.mobileOpen = true;
                            this.$nextTick(() => this.$refs.mobileInput?.focus());
                        } else {
                            this.$refs.desktopInput?.focus();
                            if (this.query.trim().length >= 2) this.open = true;
                        }
                    }
                },

                onInput() {
                    if (this.debounceTimer) clearTimeout(this.debounceTimer);
                    const q = this.query.trim();
                    if (q.length < 2) {
                        this.loading = false;
                        this.open = false;
                        this.results = { vehicles: [], job_cards: [], appointments: [], invoices: [] };
                        return;
                    }
                    this.open = true;
                    this.loading = true;
                    this.debounceTimer = setTimeout(() => this.fetchResults(q), 250);
                },

                async fetchResults(q) {
                    try {
                        const res = await fetch('/quick-search?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json' },
                        });
                        if (!res.ok) throw new Error('Search failed');
                        const data = await res.json();
                        if (this.query.trim() === q) {
                            this.results = {
                                vehicles: data.vehicles || [],
                                job_cards: data.job_cards || [],
                                appointments: data.appointments || [],
                                invoices: data.invoices || [],
                            };
                        }
                    } catch (e) {
                        this.results = { vehicles: [], job_cards: [], appointments: [], invoices: [] };
                    } finally {
                        this.loading = false;
                    }
                },

                resultGroups() {
                    return [
                        { key: 'vehicles', label: 'Vehicles', items: this.results.vehicles },
                        { key: 'job_cards', label: 'Job Cards', items: this.results.job_cards },
                        { key: 'appointments', label: 'Appointments', items: this.results.appointments },
                        { key: 'invoices', label: 'Invoices', items: this.results.invoices },
                    ];
                },

                hasResults() {
                    return this.results.vehicles.length > 0
                        || this.results.job_cards.length > 0
                        || this.results.appointments.length > 0
                        || this.results.invoices.length > 0;
                },
            };
        }
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (window.lucide) lucide.createIcons();
        });
    </script>
    @stack('scripts')
</body>
</html>