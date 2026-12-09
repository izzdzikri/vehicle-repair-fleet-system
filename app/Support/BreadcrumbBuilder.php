<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BreadcrumbBuilder
{
    private const SUB_LABELS = [
        'queue' => "Today's Queue",
        'walkin' => 'Walk-in',
        'board' => 'Job Board',
        'schedule' => 'Job Schedule',
        'create' => 'Create',
        'edit' => 'Edit',
        'estimate' => 'Estimate',
        'invoice' => 'Invoice',
        'roster' => 'Roster',
        'attendance' => 'Attendance',
        'leave' => 'Leave Requests',
        'performance' => 'Performance',
        'salary' => 'Salary Payments',
        'preview' => 'Preview',
        'proofread' => 'Proofread',
        'datasets' => 'Datasets',
        'experiments' => 'Experiments',
        'predictions' => 'Predictions',
        'audit-detail' => 'Audit Detail',
    ];

    /**
     * Build a File Explorer-style breadcrumb trail anchored to the user's workspace source.
     *
     * @return array<int, array{label: string, href: ?string, kind: 'root'|'folder'|'item'}>
     */
    public static function build(Request $request, ?User $user = null): array
    {
        $segments = $request->segments();
        $rootMeta = self::resolveRoot($user, $segments[0] ?? null);
        $crumbs = [self::root($rootMeta['label'], $rootMeta['dashboard'])];

        if ($segments === []) {
            return $crumbs;
        }

        $path = implode('/', $segments);

        // Shared cross-role endpoints
        if ($path === 'inventory/movements') {
            $role = $user?->role ?? $rootMeta['role'];
            if ($role === 'staff') {
                $crumbs[] = self::folder('Workshop');
                $crumbs[] = self::item('Inventory', '/staff/inventory');
            } elseif ($role === 'coordinator') {
                $crumbs[] = self::folder('Inventory');
                $crumbs[] = self::item('Spare Parts', '/coordinator/inventory');
            } else {
                $crumbs[] = self::folder('Inventory');
                $crumbs[] = self::item('Spare Parts', '/admin/spare-parts');
            }
            $crumbs[] = self::item('Stock Ledger');

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'pricing' && ($segments[1] ?? '') === 'job-types') {
            $role = $user?->role ?? $rootMeta['role'];
            $crumbs[] = self::folder($role === 'admin' ? 'System' : 'Workshop');
            $crumbs[] = self::item('Job Types', '/pricing/job-types');

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'pricing' && ($segments[1] ?? '') === 'service-packages') {
            $role = $user?->role ?? $rootMeta['role'];
            $crumbs[] = self::folder($role === 'admin' ? 'System' : 'Workshop');
            $crumbs[] = self::item('Service Packages', '/pricing/service-packages');

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'staff-management' && ($segments[1] ?? '') === 'salary') {
            $role = $user?->role ?? $rootMeta['role'];
            if ($role === 'admin') {
                $crumbs[] = self::folder('People');
                $crumbs[] = self::item('Staff Management', '/admin/staff-management/roster');
            } else {
                $crumbs[] = self::folder('Finance');
            }
            $crumbs[] = self::item('Salary Payments');

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'admin' && ($segments[1] ?? '') === 'documents') {
            $role = $user?->role ?? $rootMeta['role'];
            $crumbs[] = self::folder($role === 'admin' ? 'People' : 'Finance');
            $crumbs[] = self::item('Document Hub', '/admin/documents');
            self::appendTail($crumbs, array_slice($segments, 2), '/admin/documents', true);

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'profile') {
            $crumbs[] = self::folder('Account');
            $crumbs[] = self::item('Profile');

            return self::finalize($crumbs);
        }

        if ($segments[0] === 'notifications') {
            $crumbs[] = self::item('Notifications');

            return self::finalize($crumbs);
        }

        // Role-prefixed routes
        $knownPrefixes = ['admin', 'staff', 'coordinator', 'client', 'customer'];
        $prefix = in_array($segments[0], $knownPrefixes, true) ? $segments[0] : $rootMeta['prefix'];
        $rest = in_array($segments[0], $knownPrefixes, true) ? array_slice($segments, 1) : $segments;
        $module = $rest[0] ?? 'dashboard';
        $tail = array_slice($rest, 1);

        if ($module === 'dashboard') {
            $crumbs[] = self::item('Dashboard');

            return self::finalize($crumbs);
        }

        match ($prefix) {
            'admin' => self::buildAdmin($crumbs, $module, $tail),
            'staff' => self::buildStaff($crumbs, $module, $tail),
            'coordinator' => self::buildCoordinator($crumbs, $module, $tail),
            'client' => self::buildClient($crumbs, $module, $tail),
            'customer' => self::buildCustomer($crumbs, $module, $tail),
            default => self::appendTail($crumbs, $rest, ''),
        };

        return self::finalize($crumbs);
    }

    private static function buildAdmin(array &$crumbs, string $module, array $tail): void
    {
        match ($module) {
            'appointments' => self::pushModule($crumbs, 'Front Desk', 'Appointments', '/admin/appointments', $tail, true),
            'vehicles' => self::pushModule($crumbs, 'Front Desk', 'Vehicles', '/admin/vehicles', $tail, true),
            'trip-logs' => self::pushModule($crumbs, 'Front Desk', 'Trip Logs', '/admin/trip-logs', $tail),
            'job-cards' => self::pushModule($crumbs, 'Workshop', 'Job Cards', '/admin/job-cards', $tail, true),
            'maintenance' => self::pushModule($crumbs, 'Workshop', 'Maintenance Alerts', '/admin/maintenance', $tail),
            'spare-parts' => self::pushModule($crumbs, 'Inventory', 'Spare Parts', '/admin/spare-parts', $tail),
            'suppliers' => self::pushModule($crumbs, 'Inventory', 'Suppliers', '/admin/suppliers', $tail),
            'purchase-orders' => self::pushModule($crumbs, 'Inventory', 'Purchase Orders', '/admin/purchase-orders', $tail, true),
            'invoices' => self::pushModule($crumbs, 'Finance', 'Invoices', '/admin/invoices', $tail, true),
            'users' => self::pushModule($crumbs, 'People', 'Users', '/admin/users', $tail, true),
            'staff-management' => self::pushModule($crumbs, 'People', 'Staff Management', '/admin/staff-management/roster', $tail),
            'companies' => self::pushModule($crumbs, 'People', 'Companies', '/admin/companies', $tail, true),
            'account-requests' => self::pushModule($crumbs, 'People', 'Account Requests', '/admin/account-requests', $tail),
            'predictions' => self::pushFolderLeaf($crumbs, 'System', 'Demand & Predictions'),
            'reports' => self::pushModule($crumbs, 'System', 'Reports', '/admin/reports', $tail),
            'activity-log' => self::pushModule($crumbs, 'System', 'Activity Log', '/admin/activity-log', $tail),
            'gemini' => self::pushFolderLeaf($crumbs, 'System', 'Gemini Status'),
            'researcher-panel' => self::pushModule($crumbs, 'R&D / AI Lab', 'Researcher Panel', '/admin/researcher-panel', $tail),
            'researcher-simulator' => self::pushModule($crumbs, 'R&D / AI Lab', 'Interactive Simulator', '/admin/researcher-simulator', $tail),
            'researcher-colab' => self::pushModule($crumbs, 'R&D / AI Lab', 'ML Colab Lab', '/admin/researcher-colab', $tail),
            'maintenance-alerts' => self::buildAdminMaintenanceAlerts($crumbs, $tail),
            default => self::appendTail($crumbs, array_merge([$module], $tail), '/admin'),
        };
    }

    private static function buildAdminMaintenanceAlerts(array &$crumbs, array $tail): void
    {
        $crumbs[] = self::folder('R&D / AI Lab');
        $sub = $tail[0] ?? '';
        $subTail = array_slice($tail, 1);

        if ($sub === 'predictive-analytics') {
            $crumbs[] = self::item('ML Data & Training', '/admin/maintenance-alerts/predictive-analytics');
            self::appendTail($crumbs, $subTail, '/admin/maintenance-alerts/predictive-analytics');
        } elseif ($sub === 'researcher-panel') {
            $crumbs[] = self::item('Researcher Panel', '/admin/researcher-panel');
            self::appendTail($crumbs, $subTail, '/admin/researcher-panel');
        } else {
            self::appendTail($crumbs, $tail, '/admin/maintenance-alerts');
        }
    }

    private static function buildStaff(array &$crumbs, string $module, array $tail): void
    {
        if ($module === 'appointments') {
            $crumbs[] = self::folder('Front Desk');
            $crumbs[] = self::item(($tail[0] ?? '') === 'queue' ? "Today's Queue" : self::humanize($tail[0] ?? 'Appointments'));

            return;
        }

        if ($module === 'job-cards') {
            $crumbs[] = self::folder('Workshop');
            $first = $tail[0] ?? '';
            if ($first === 'board') {
                $crumbs[] = self::item('Job Board', '/staff/job-cards/board');
            } elseif ($first === 'schedule') {
                $crumbs[] = self::item('Job Schedule', '/staff/job-cards/schedule');
            } elseif (ctype_digit($first)) {
                $crumbs[] = self::item('Job Board', '/staff/job-cards/board');
                self::appendTail($crumbs, $tail, '/staff/job-cards', true);
            } else {
                self::appendTail($crumbs, $tail, '/staff/job-cards');
            }

            return;
        }

        if ($module === 'inventory') {
            self::pushModule($crumbs, 'Workshop', 'Inventory', '/staff/inventory', $tail);

            return;
        }

        if ($module === 'invoices') {
            self::pushModule($crumbs, 'Finance', 'Invoices', '/staff/invoices', $tail, true);

            return;
        }

        if ($module === 'staff-management') {
            $crumbs[] = self::folder('My Account');
            $tab = $tail[0] ?? '';
            $label = match ($tab) {
                'attendance' => 'My Attendance',
                'leave' => 'Leave',
                'salary' => 'My Salary',
                default => self::humanize($tab ?: 'Account'),
            };
            $crumbs[] = self::item($label);

            return;
        }

        self::appendTail($crumbs, array_merge([$module], $tail), '/staff');
    }

    private static function buildCoordinator(array &$crumbs, string $module, array $tail): void
    {
        match ($module) {
            'appointments' => self::pushModule($crumbs, 'Front Desk', 'Appointments', '/coordinator/appointments', $tail, true),
            'job-cards' => self::pushModule($crumbs, 'Repair Progress', 'Job Cards', '/coordinator/job-cards', $tail, true),
            'inventory' => self::pushModule($crumbs, 'Inventory', 'Spare Parts', '/coordinator/inventory', $tail),
            'invoices' => self::pushModule($crumbs, 'Finance', 'Invoices', '/coordinator/invoices', $tail, true),
            'staff-management' => self::buildSelfAccount($crumbs, $tail[0] ?? ''),
            default => self::appendTail($crumbs, array_merge([$module], $tail), '/coordinator'),
        };
    }

    private static function buildClient(array &$crumbs, string $module, array $tail): void
    {
        if ($module === 'job-cards') {
            $crumbs[] = self::folder('Fleet');
            $id = $tail[0] ?? '';
            if (ctype_digit($id)) {
                $crumbs[] = self::item('Job Card #'.$id);
                self::appendTail($crumbs, array_slice($tail, 1), '');
            } else {
                self::appendTail($crumbs, $tail, '');
            }

            return;
        }

        match ($module) {
            'appointments' => self::pushModule($crumbs, 'Fleet', 'Appointments', '/client/appointments', $tail, true),
            'vehicles' => self::pushModule($crumbs, 'Fleet', 'My Fleet', '/client/vehicles', $tail, true),
            'trip-logs' => self::pushModule($crumbs, 'Fleet', 'Trip Logs', '/client/trip-logs', $tail),
            'maintenance' => self::pushModule($crumbs, 'Fleet', 'Maintenance Alerts', '/client/maintenance', $tail),
            'fleet-check' => self::pushFolderLeaf($crumbs, 'Fleet', 'Bulk Fleet Check'),
            'fleet-health-report' => self::pushFolderLeaf($crumbs, 'Fleet', 'Fleet Health Report'),
            'invoices' => self::pushModule($crumbs, 'Finance', 'Invoices', '/client/invoices', $tail, true),
            'statement' => self::pushFolderLeaf($crumbs, 'Finance', 'Fleet Statement'),
            'company' => $crumbs[] = self::item('Company'),
            default => self::appendTail($crumbs, array_merge([$module], $tail), ''),
        };
    }

    private static function buildCustomer(array &$crumbs, string $module, array $tail): void
    {
        if ($module === 'job-cards') {
            $crumbs[] = self::folder('My Vehicles');
            $id = $tail[0] ?? '';
            if (ctype_digit($id)) {
                $crumbs[] = self::item('Job Card #'.$id);
                self::appendTail($crumbs, array_slice($tail, 1), '');
            } else {
                self::appendTail($crumbs, $tail, '');
            }

            return;
        }

        if ($module === 'vehicles') {
            $crumbs[] = self::item('My Vehicles', '/customer/vehicles');
            self::appendTail($crumbs, $tail, '/customer/vehicles', true);

            return;
        }

        match ($module) {
            'appointments' => self::pushModule($crumbs, 'My Vehicles', 'Appointments', '/customer/appointments', $tail, true),
            'trip-logs' => self::pushModule($crumbs, 'My Vehicles', 'Trip Logs', '/customer/trip-logs', $tail),
            'maintenance' => self::pushModule($crumbs, 'My Vehicles', 'Maintenance Alerts', '/customer/maintenance', $tail),
            'invoices' => self::pushModule($crumbs, 'Finance', 'Invoices', '/customer/invoices', $tail, true),
            default => self::appendTail($crumbs, array_merge([$module], $tail), ''),
        };
    }

    private static function buildSelfAccount(array &$crumbs, string $tab): void
    {
        $crumbs[] = self::folder('My Account');
        $label = match ($tab) {
            'attendance' => 'My Attendance',
            'leave' => 'Leave',
            'salary' => 'My Salary',
            default => self::humanize($tab ?: 'Account'),
        };
        $crumbs[] = self::item($label);
    }

    private static function pushFolderLeaf(array &$crumbs, string $folder, string $leaf): void
    {
        $crumbs[] = self::folder($folder);
        $crumbs[] = self::item($leaf);
    }

    private static function pushModule(
        array &$crumbs,
        string $folder,
        string $itemLabel,
        string $itemHref,
        array $tail = [],
        bool $linkFirstNumeric = false,
    ): void {
        $crumbs[] = self::folder($folder);
        $crumbs[] = self::item($itemLabel, $itemHref);
        self::appendTail($crumbs, $tail, $itemHref, $linkFirstNumeric);
    }

    private static function appendTail(array &$crumbs, array $tail, string $baseHref, bool $linkFirstNumeric = false): void
    {
        foreach ($tail as $idx => $seg) {
            if (ctype_digit($seg)) {
                $href = ($idx === 0 && $linkFirstNumeric && $baseHref !== '') ? $baseHref.'/'.$seg : null;
                $crumbs[] = self::item('#'.$seg, $href);
            } else {
                $crumbs[] = self::item(self::humanize($seg));
            }
        }
    }

    private static function humanize(string $segment): string
    {
        return self::SUB_LABELS[$segment] ?? Str::title(str_replace(['-', '_'], ' ', $segment));
    }

    /**
     * @return array{role: string, prefix: string, label: string, dashboard: string}
     */
    private static function resolveRoot(?User $user, ?string $firstSegment): array
    {
        $role = $user?->role;

        if (! $role) {
            $role = match ($firstSegment) {
                'staff' => 'staff',
                'coordinator' => 'coordinator',
                'client' => 'corporate',
                'customer' => 'individual',
                default => 'admin',
            };
        }

        return match ($role) {
            'staff' => ['role' => 'staff', 'prefix' => 'staff', 'label' => 'Staff', 'dashboard' => '/staff/dashboard'],
            'coordinator' => ['role' => 'coordinator', 'prefix' => 'coordinator', 'label' => 'Coordinator', 'dashboard' => '/coordinator/dashboard'],
            'corporate' => ['role' => 'corporate', 'prefix' => 'client', 'label' => 'Client', 'dashboard' => '/client/dashboard'],
            'individual' => ['role' => 'individual', 'prefix' => 'customer', 'label' => 'Customer', 'dashboard' => '/customer/dashboard'],
            default => ['role' => 'admin', 'prefix' => 'admin', 'label' => 'Admin', 'dashboard' => '/admin/dashboard'],
        };
    }

    private static function root(string $label, string $href): array
    {
        return ['label' => $label, 'href' => $href, 'kind' => 'root'];
    }

    private static function folder(string $label): array
    {
        return ['label' => $label, 'href' => null, 'kind' => 'folder'];
    }

    private static function item(string $label, ?string $href = null): array
    {
        return ['label' => $label, 'href' => $href, 'kind' => 'item'];
    }

    private static function finalize(array $crumbs): array
    {
        $last = count($crumbs) - 1;
        if ($last >= 0) {
            $crumbs[$last]['href'] = null;
        }

        return $crumbs;
    }
}
