<?php

namespace App\Http\Controllers;

use App\Models\SparePart;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SparePartController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $category = trim((string) $request->input('category'));
        $status = trim((string) $request->input('status'));

        $query = SparePart::query();
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('part_number', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%");
            });
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($status === 'out') {
            $query->where('stock', '<=', 0);
        } elseif ($status === 'low') {
            $query->whereColumn('stock', '<=', 'min_stock');
        } elseif ($status === 'ok') {
            $query->whereColumn('stock', '>', 'min_stock');
        } elseif ($status === 'over') {
            $query->whereNotNull('max_stock')->whereColumn('stock', '>=', 'max_stock');
        }

        $totalParts = SparePart::count();
        $lowCount = SparePart::whereColumn('stock', '<=', 'min_stock')->count();
        $outOfStockCount = SparePart::where('stock', '<=', 0)->count();
        $stockValue = (float) SparePart::selectRaw('COALESCE(SUM(stock * unit_price), 0) as val')->value('val');
        $costValue = (float) SparePart::selectRaw('COALESCE(SUM(stock * cost_price), 0) as val')->value('val');
        $categories = SparePart::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $parts = $query->orderBy('category')->orderBy('name')->paginate(20)->withQueryString();

        return view('inventory.index', compact(
            'parts',
            'search',
            'category',
            'status',
            'categories',
            'totalParts',
            'lowCount',
            'outOfStockCount',
            'stockValue',
            'costValue',
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'brand' => 'nullable|string|max:60',
            'part_number' => 'required|string|max:50|unique:spare_parts,part_number',
            'category' => 'required|string|max:50',
            'unit_price' => 'required|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'min_stock' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request) {
            $part = SparePart::create([
                'name' => $request->name,
                'brand' => $request->brand,
                'part_number' => $request->part_number,
                'category' => $request->category,
                'unit_price' => $request->unit_price,
                'cost_price' => $request->input('cost_price') ?? 0,
                'stock' => $request->stock,
                'min_stock' => $request->min_stock,
            ]);

            if ((int) $part->stock > 0) {
                StockMovement::log(
                    $part,
                    'initial',
                    (int) $part->stock,
                    0,
                    (int) $part->stock,
                    (float) ($part->cost_price ?? 0),
                    null,
                    null,
                    'Initial stock on part creation'
                );
            }
        });

        return back()->with('success', 'Part added successfully.');
    }

    public function update(Request $request, SparePart $sparePart)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'brand' => 'nullable|string|max:60',
            'part_number' => 'required|string|max:50|unique:spare_parts,part_number,'.$sparePart->id,
            'category' => 'required|string|max:50',
            'unit_price' => 'required|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'min_stock' => 'required|integer|min:1',
            'adjustment_reason' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $sparePart) {
            $lockedPart = SparePart::where('id', $sparePart->id)->lockForUpdate()->firstOrFail();
            $oldStock = (int) $lockedPart->stock;
            $newStock = (int) $request->stock;

            $lockedPart->update([
                'name' => $request->name,
                'brand' => $request->brand,
                'part_number' => $request->part_number,
                'category' => $request->category,
                'unit_price' => $request->unit_price,
                'cost_price' => $request->filled('cost_price') ? $request->cost_price : ($lockedPart->cost_price ?? 0),
                'stock' => $newStock,
                'min_stock' => $request->min_stock,
            ]);

            if ($newStock !== $oldStock) {
                StockMovement::log(
                    $lockedPart,
                    'stocktake',
                    $newStock - $oldStock,
                    $oldStock,
                    $newStock,
                    (float) ($lockedPart->cost_price ?? 0),
                    null,
                    null,
                    trim((string) $request->input('adjustment_reason')) ?: 'Stock updated via part edit'
                );
            }
        });

        return back()->with('success', 'Part updated successfully.');
    }

    public function adjustStock(Request $request, SparePart $sparePart)
    {
        $actionType = $request->input('action_type');
        $validated = $request->validate([
            'action_type' => 'required|in:add,deduct,set',
            'quantity' => $actionType === 'set' ? 'required|integer|min:0' : 'required|integer|min:1',
            'reason' => 'required|string|max:255',
        ]);

        try {
            $summary = DB::transaction(function () use ($sparePart, $validated) {
                $lockedPart = SparePart::where('id', $sparePart->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $before = (int) $lockedPart->stock;
                $qty = (int) $validated['quantity'];

                if ($validated['action_type'] === 'add') {
                    $after = $before + $qty;
                    $type = 'manual_add';
                } elseif ($validated['action_type'] === 'deduct') {
                    if ($before < $qty) {
                        throw new \InvalidArgumentException("Cannot deduct {$qty} units — only {$before} in stock.");
                    }
                    $after = $before - $qty;
                    $type = 'manual_deduct';
                } else {
                    $after = $qty;
                    $type = 'stocktake';
                }

                $delta = $after - $before;
                if ($delta === 0) {
                    return null;
                }

                $lockedPart->update(['stock' => $after]);

                StockMovement::log(
                    $lockedPart,
                    $type,
                    $delta,
                    $before,
                    $after,
                    (float) ($lockedPart->cost_price ?? 0),
                    null,
                    null,
                    trim($validated['reason'])
                );

                return [
                    'name' => $lockedPart->name,
                    'before' => $before,
                    'after' => $after,
                ];
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($summary === null) {
            return back()->with('success', 'No stock change recorded (quantity unchanged).');
        }

        return back()->with('success', "Stock adjusted for {$summary['name']}: {$summary['before']} -> {$summary['after']}.");
    }

    public function movements(Request $request)
    {
        abort_unless(in_array(auth()->user()->role, ['admin', 'staff', 'coordinator'], true), 403);

        $sparePartId = $request->input('spare_part_id');
        $type = trim((string) $request->input('type'));
        $search = trim((string) $request->input('search'));
        $from = trim((string) $request->input('from'));
        $to = trim((string) $request->input('to'));

        $query = StockMovement::with(['sparePart', 'performer'])->latest('id');

        if (! empty($sparePartId)) {
            $query->where('spare_part_id', $sparePartId);
        }

        if ($type !== '') {
            $query->where('type', $type);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('sparePart', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('part_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($from !== '') {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to !== '') {
            $query->whereDate('created_at', '<=', $to);
        }

        $totalIn = (int) (clone $query)->where('quantity_change', '>', 0)->sum('quantity_change');
        $totalOut = (int) abs((clone $query)->where('quantity_change', '<', 0)->sum('quantity_change'));
        $movementsCount = (clone $query)->count();

        $movements = $query->paginate(25)->withQueryString();
        $parts = SparePart::orderBy('name')->get(['id', 'name', 'part_number']);
        $types = StockMovement::TYPE_LABELS;

        return view('inventory.movements', compact(
            'movements',
            'parts',
            'types',
            'sparePartId',
            'type',
            'search',
            'from',
            'to',
            'totalIn',
            'totalOut',
            'movementsCount',
        ));
    }

    public function destroy(SparePart $sparePart)
    {
        // Safety check — don't delete if used in any job card
        if ($sparePart->jobCardParts()->count() > 0) {
            return back()->with('error', 'Cannot delete — this part is used in existing job cards.');
        }
        $sparePart->delete();

        return back()->with('success', 'Part deleted.');
    }
}
