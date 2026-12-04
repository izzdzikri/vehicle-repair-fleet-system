<?php

/**
 * Behaviour-equivalence verification script for MaintenancePredictionService (Phase 8.1).
 *
 * Compares live alert generation (`runAll`), demand forecasting + off-season savings
 * (`getDemandForecast` / `getOffSeasonSavingsAnalysis`), and `getVehicleTelemetry`
 * between a pre-Phase-7 git worktree (`before-dir`) and the current checkout (`after-dir`)
 * using two isolated databases seeded identically with frozen time and fixed PRNG seed.
 *
 * Usage:
 *   distrobox enter laravel -- php scripts/verify_prediction_equivalence.php \
 *     --before-dir=/tmp/teraju-before --after-dir=$(pwd) \
 *     --before-db=teraju_verify_before --after-db=teraju_verify_after
 */

declare(strict_types=1);

$opts = getopt('', [
    'worker',
    'root:',
    'db:',
    'date:',
    'out:',
    'before-dir:',
    'after-dir:',
    'before-db:',
    'after-db:',
]);

$frozenDate = $opts['date'] ?? '2026-12-02T10:00:00';

if (isset($opts['worker'])) {
    runWorker(
        $opts['root'] ?? dirname(__DIR__),
        $opts['db'] ?? throw new RuntimeException('--db is required in --worker mode'),
        $frozenDate,
        $opts['out'] ?? throw new RuntimeException('--out is required in --worker mode')
    );
    exit(0);
}

$beforeDir = $opts['before-dir'] ?? '/tmp/teraju-before';
$afterDir  = $opts['after-dir']  ?? dirname(__DIR__);
$beforeDb  = $opts['before-db']  ?? 'teraju_verify_before';
$afterDb   = $opts['after-db']   ?? 'teraju_verify_after';

if (! is_dir($beforeDir)) {
    fwrite(STDERR, "Before worktree directory not found: {$beforeDir}\n");
    exit(2);
}

$tmpBefore = tempnam(sys_get_temp_dir(), 'pred_before_');
$tmpAfter  = tempnam(sys_get_temp_dir(), 'pred_after_');

try {
    invokeWorker(__FILE__, $beforeDir, $beforeDb, $frozenDate, $tmpBefore);
    invokeWorker(__FILE__, $afterDir, $afterDb, $frozenDate, $tmpAfter);

    $before = json_decode((string) file_get_contents($tmpBefore), true, 512, JSON_THROW_ON_ERROR);
    $after  = json_decode((string) file_get_contents($tmpAfter), true, 512, JSON_THROW_ON_ERROR);

    echo "=== Database Seed Parity Check ({$beforeDb} vs {$afterDb}) ===\n";
    $seedMismatches = [];
    foreach ($before['seed_parity'] as $table => $info) {
        $other = $after['seed_parity'][$table] ?? null;
        $match = ($other !== null && $info['count'] === $other['count'] && $info['checksum'] === $other['checksum']);
        echo sprintf("  %-20s rows=%d/%d  %s\n", $table, $info['count'], $other['count'] ?? -1, $match ? 'MATCH' : 'MISMATCH');
        if (! $match) {
            $seedMismatches[] = $table;
        }
    }

    if ($seedMismatches !== []) {
        fwrite(STDERR, "\nABORT: Seed parity mismatch on tables: ".implode(', ', $seedMismatches)."\n");
        exit(1);
    }

    echo "\n=== MaintenancePredictionService Equivalence Check ===\n";
    echo sprintf("  runAll() touched alerts: before=%d, after=%d\n", $before['touched'], $after['touched']);

    $diffs = [];
    compareNested($before['alerts'], $after['alerts'], 'alerts', $diffs);
    compareNested($before['forecast'], $after['forecast'], 'forecast', $diffs);
    compareNested($before['savings'], $after['savings'], 'savings', $diffs);
    compareNested($before['telemetry'], $after['telemetry'], 'telemetry', $diffs);

    if ($diffs === []) {
        echo "  alerts count:            ".count($before['alerts'])."\n";
        echo "  forecast services due:   ".count($before['forecast']['services_due'])."\n";
        echo "  telemetry vehicles:      ".count($before['telemetry'])."\n";
        echo "\nRESULT: IDENTICAL (0 differences across alerts, demand forecast, savings, and telemetry)\n";
        exit(0);
    }

    echo "\nRESULT: DIFFERENT (".count($diffs)." difference(s) found)\n";
    foreach (array_slice($diffs, 0, 50) as $d) {
        echo "  - {$d['path']}\n";
        echo '      before: '.json_encode($d['before'], JSON_UNESCAPED_SLASHES)."\n";
        echo '      after:  '.json_encode($d['after'], JSON_UNESCAPED_SLASHES)."\n";
    }
    if (count($diffs) > 50) {
        echo '  ... and '.(count($diffs) - 50)." more differences.\n";
    }
    exit(1);
} finally {
    @unlink($tmpBefore);
    @unlink($tmpAfter);
}

function invokeWorker(string $script, string $root, string $db, string $date, string $out): void
{
    $cmd = sprintf(
        '%s %s --worker --root=%s --db=%s --date=%s --out=%s',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($script),
        escapeshellarg($root),
        escapeshellarg($db),
        escapeshellarg($date),
        escapeshellarg($out)
    );

    passthru($cmd, $code);
    if ($code !== 0) {
        throw new RuntimeException("Worker failed for {$root} ({$db}) with exit code {$code}");
    }
}

function runWorker(string $root, string $db, string $frozenDate, string $outFile): void
{
    putenv("DB_DATABASE={$db}");
    $_ENV['DB_DATABASE'] = $db;
    $_SERVER['DB_DATABASE'] = $db;

    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    // Ensure DB connection strictly targets $db and not .env default.
    config(['database.connections.mysql.database' => $db]);
    Illuminate\Support\Facades\DB::purge('mysql');
    Illuminate\Support\Facades\DB::reconnect('mysql');

    Carbon\Carbon::setTestNow(Carbon\Carbon::parse($frozenDate));
    mt_srand(20261205);
    srand(20261205);
    if (function_exists('fake')) {
        fake()->seed(20261205);
    }

    Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
    mt_srand(20261205);
    srand(20261205);
    if (function_exists('fake')) {
        fake()->seed(20261205);
    }
    Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
    Illuminate\Support\Facades\Cache::flush();

    // Record deterministic seed parity BEFORE runAll() mutates maintenance_alerts
    $parityTables = [
        'vehicles' => ['id', 'user_id', 'plate_number', 'brand', 'model', 'year', 'mileage', 'fuel_type'],
        'trip_logs' => ['id', 'vehicle_id', 'trip_date', 'distance_km', 'terrain_type'],
        'job_cards' => ['id', 'appointment_id', 'vehicle_id', 'staff_id', 'job_type_id', 'current_stage', 'total_cost'],
        'service_history' => ['id', 'vehicle_id', 'job_card_id', 'service_date', 'cost'],
        'job_types' => ['id', 'name', 'category', 'base_price', 'interval_km', 'interval_months'],
        'spare_parts' => ['id', 'part_number', 'name', 'category', 'stock', 'min_stock', 'unit_price'],
    ];
    $seedParity = [];
    foreach ($parityTables as $table => $cols) {
        $rows = Illuminate\Support\Facades\DB::table($table)->orderBy('id')->get($cols)->map(fn ($r) => (array) $r)->all();
        $seedParity[$table] = [
            'count' => count($rows),
            'checksum' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)),
        ];
    }

    /** @var App\Services\MaintenancePredictionService $svc */
    $svc = $app->make(App\Services\MaintenancePredictionService::class);
    $touched = $svc->runAll();

    $alerts = App\Models\MaintenanceAlert::query()
        ->orderBy('vehicle_id')
        ->orderBy('job_type_id')
        ->orderBy('source')
        ->orderBy('id')
        ->get(['vehicle_id', 'job_type_id', 'source', 'alert_type', 'predicted_due_date', 'urgency', 'confidence_score', 'recommendation', 'is_read'])
        ->map(fn ($a) => [
            'vehicle_id' => $a->vehicle_id,
            'job_type_id' => $a->job_type_id,
            'source' => $a->source,
            'alert_type' => $a->alert_type,
            'predicted_due_date' => $a->predicted_due_date ? $a->predicted_due_date->toDateString() : null,
            'urgency' => $a->urgency,
            'confidence_score' => $a->confidence_score !== null ? (float) $a->confidence_score : null,
            'recommendation' => $a->recommendation,
            'is_read' => (bool) $a->is_read,
        ])
        ->values()
        ->all();

    $rawForecast = $svc->getDemandForecast(60);
    $rawSavings  = $svc->getOffSeasonSavingsAnalysis($rawForecast);

    $forecast = [
        'horizon_counts' => $rawForecast['horizon_counts'],
        'total_shortfall_cost' => round((float) $rawForecast['total_shortfall_cost'], 2),
        'services_due' => collect($rawForecast['services_due'])->map(fn ($s) => [
            'vehicle_id' => $s['vehicle']->id,
            'job_type_id' => $s['job_type']->id,
            'due_date' => $s['due_date']->toDateString(),
            'days_left' => (int) $s['days_left'],
            'est_cost' => round((float) $s['est_cost'], 2),
        ])->sortBy(fn ($s) => $s['vehicle_id'].'_'.$s['job_type_id'])->values()->all(),
        'parts_demand' => collect($rawForecast['parts_demand'])->map(fn ($p) => [
            'part_id' => $p['part']->id,
            'required_qty' => (int) $p['required_qty'],
            'service_count' => (int) $p['service_count'],
            'shortfall' => (int) $p['shortfall'],
            'shortfall_cost' => round((float) $p['shortfall_cost'], 2),
        ])->sortBy('part_id')->values()->all(),
        'shortfalls' => collect($rawForecast['shortfalls'])->map(fn ($sf) => [
            'part_id' => $sf['part']->id,
            'required' => (int) $sf['required'],
            'available' => (int) $sf['available'],
            'shortage' => (int) $sf['shortage'],
            'total_cost' => round((float) $sf['total_cost'], 2),
        ])->sortBy('part_id')->values()->all(),
        'company_spend' => collect($rawForecast['company_spend'])->values()->all(),
    ];

    $sampleVehicles = App\Models\Vehicle::has('serviceHistory')->orderBy('id')->take(10)->get();
    $telemetry = [];
    foreach ($sampleVehicles as $v) {
        $t = $svc->getVehicleTelemetry($v);
        $telemetry[$v->id] = [
            'health_score' => $t['health_score'],
            'daily_km' => (float) $t['usage_stats']['daily_km'],
            'method' => $t['usage_stats']['method'] ?? null,
            'confidence' => $t['usage_stats']['confidence'] ?? null,
            'items' => collect($t['items'])->map(fn ($it) => [
                'job_type_id' => $it['job_type']->id,
                'predicted_due_date' => $it['predicted_due_date'] ? $it['predicted_due_date']->toDateString() : null,
                'days_until_due' => $it['days_until_due'],
                'urgency' => $it['urgency'],
                'km_percent' => $it['km_percent'],
                'time_percent' => $it['time_percent'],
                'overall_percent' => $it['overall_percent'],
            ])->values()->all(),
        ];
    }

    file_put_contents($outFile, json_encode([
        'seed_parity' => $seedParity,
        'touched' => $touched,
        'alerts' => $alerts,
        'forecast' => $forecast,
        'savings' => normalizeValue($rawSavings),
        'telemetry' => $telemetry,
    ], JSON_THROW_ON_ERROR));
}

function normalizeValue(mixed $val): mixed
{
    if ($val instanceof Carbon\CarbonInterface) {
        return $val->toDateString();
    }
    if ($val instanceof App\Models\SparePart) {
        return $val->only([
            'id', 'name', 'brand', 'part_number', 'category',
            'stock', 'min_stock', 'unit_price', 'supplier_name', 'supplier_contact',
        ]);
    }
    if ($val instanceof Illuminate\Database\Eloquent\Model) {
        return normalizeValue($val->getAttributes());
    }
    if ($val instanceof Illuminate\Support\Collection) {
        return normalizeValue($val->all());
    }
    if (is_array($val)) {
        return array_map('normalizeValue', $val);
    }
    if (is_object($val)) {
        return normalizeValue((array) $val);
    }

    return $val;
}

function compareNested(mixed $before, mixed $after, string $path, array &$diffs): void
{
    if ($before === $after) {
        return;
    }

    if (is_array($before) && is_array($after)) {
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        foreach ($keys as $k) {
            if (! array_key_exists($k, $before)) {
                $diffs[] = ['path' => "{$path}.{$k}", 'before' => '__MISSING__', 'after' => $after[$k]];
                continue;
            }
            if (! array_key_exists($k, $after)) {
                $diffs[] = ['path' => "{$path}.{$k}", 'before' => $before[$k], 'after' => '__MISSING__'];
                continue;
            }
            compareNested($before[$k], $after[$k], "{$path}.{$k}", $diffs);
        }

        return;
    }

    $diffs[] = ['path' => $path, 'before' => $before, 'after' => $after];
}
