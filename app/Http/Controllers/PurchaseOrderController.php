<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function index()
    {
        $this->autoGenerate();

        $orders = PurchaseOrder::with(['sparePart', 'supplier', 'creator'])->latest()->get();
        $suppliers = Supplier::orderBy('name')->get();
        $spareParts = SparePart::orderBy('name')->get();

        $activeOrders = $orders->whereIn('status', ['draft', 'ordered']);
        $completedOrders = $orders->whereIn('status', ['received', 'cancelled']);

        $stats = [
            'total' => $orders->count(),
            'active_count' => $activeOrders->count(),
            'received_count' => $orders->where('status', 'received')->count(),
            'total_spend' => (float) $orders->where('status', 'received')->sum(fn ($po) => $po->quantity * ($po->unit_cost ?? 0)),
        ];

        return view('purchase-orders.index', compact('orders', 'suppliers', 'spareParts', 'activeOrders', 'completedOrders', 'stats'));
    }

    private function autoGenerate(): void
    {
        $lowStockParts = SparePart::whereColumn('stock', '<=', 'min_stock')->get();

        foreach ($lowStockParts as $part) {
            $alreadyQueued = PurchaseOrder::where('spare_part_id', $part->id)
                ->whereIn('status', ['draft', 'ordered'])
                ->exists();

            if (! $alreadyQueued) {
                $suggestedQty = max($part->max_stock - $part->stock, $part->min_stock);

                $supplier = null;
                if (! empty($part->supplier_name)) {
                    $supplier = Supplier::where('name', $part->supplier_name)->first();
                }
                if (! $supplier) {
                    $supplier = Supplier::first();
                }

                PurchaseOrder::create([
                    'spare_part_id' => $part->id,
                    'supplier_id' => $supplier?->id,
                    'unit_cost' => $part->unit_price,
                    'quantity' => $suggestedQty,
                    'status' => 'draft',
                    'auto_generated' => true,
                    'created_by' => auth()->id(),
                ]);
            }
        }
    }

    public function batchOrder(Request $request)
    {
        $request->validate([
            'supplier_id' => 'nullable|exists:suppliers,id',
            'po_ids' => 'nullable|array',
            'po_ids.*' => 'exists:purchase_orders,id',
        ]);

        $query = PurchaseOrder::where('status', 'draft');
        if ($request->filled('po_ids')) {
            $query->whereIn('id', $request->po_ids);
        }
        $drafts = $query->with('sparePart')->get();

        if ($drafts->isEmpty()) {
            return back()->with('error', 'No draft purchase orders found to dispatch.');
        }

        $defaultSupplierId = $request->supplier_id ?: Supplier::first()?->id;
        $count = 0;

        foreach ($drafts as $po) {
            $supplierId = $po->supplier_id ?: $defaultSupplierId;
            $unitCost = $po->unit_cost ?: ($po->sparePart?->unit_price ?: 0);

            $po->update([
                'supplier_id' => $supplierId,
                'unit_cost' => $unitCost,
                'status' => 'ordered',
                'ordered_at' => now(),
            ]);
            $count++;
        }

        return back()->with('success', "Batch dispatch complete: {$count} purchase order(s) successfully marked as Ordered.");
    }

    public function store(Request $request)
    {
        $request->validate([
            'spare_part_id' => 'required|exists:spare_parts,id',
            'quantity' => 'required|integer|min:1',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'unit_cost' => 'nullable|numeric|min:0',
        ]);

        PurchaseOrder::create([
            'spare_part_id' => $request->spare_part_id,
            'quantity' => $request->quantity,
            'supplier_id' => $request->supplier_id,
            'unit_cost' => $request->unit_cost,
            'status' => 'draft',
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'Purchase order created.');
    }

    public function markOrdered(Request $request, PurchaseOrder $purchaseOrder)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'unit_cost' => 'nullable|numeric|min:0',
        ]);

        $purchaseOrder->update([
            'supplier_id' => $request->supplier_id,
            'unit_cost' => $request->unit_cost,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);

        return back()->with('success', 'Marked as ordered.');
    }

    public function markReceived(PurchaseOrder $purchaseOrder)
    {
        try {
            $result = DB::transaction(function () use ($purchaseOrder) {
                $lockedPo = PurchaseOrder::where('id', $purchaseOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedPo->status !== 'ordered') {
                    throw new \InvalidArgumentException('Only ordered purchase orders can be received.');
                }

                $lockedPo->update([
                    'status' => 'received',
                    'received_at' => now(),
                ]);

                $lockedPart = SparePart::where('id', $lockedPo->spare_part_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $stockBefore = (int) $lockedPart->stock;
                $qty = (int) $lockedPo->quantity;
                $lockedPart->increment('stock', $qty);
                $stockAfter = $stockBefore + $qty;

                $unitCost = (float) ($lockedPo->unit_cost ?? 0);
                if ($unitCost > 0) {
                    $lockedPart->update(['cost_price' => $unitCost]);
                }

                StockMovement::log(
                    $lockedPart,
                    'po_receive',
                    $qty,
                    $stockBefore,
                    $stockAfter,
                    $unitCost > 0 ? $unitCost : (float) ($lockedPart->cost_price ?? 0),
                    'purchase_order',
                    $lockedPo->id,
                    "Received via {$lockedPo->po_number}"
                );

                return ['po' => $lockedPo, 'part' => $lockedPart];
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Stock received — {$result['part']->name} +{$result['po']->quantity} units. Moved to Completed History (Invoice ready to print).");
    }

    public function cancel(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->update(['status' => 'cancelled']);

        return back()->with('success', 'Purchase order cancelled.');
    }

    public function invoice(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['sparePart', 'supplier', 'creator']);

        return view('purchase-orders.invoice', compact('purchaseOrder'));
    }

    public function downloadPdf(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['sparePart', 'supplier', 'creator']);
        $pdf = Pdf::loadView('purchase-orders.pdf', compact('purchaseOrder'))
            ->setPaper('a4', 'portrait');

        $filename = 'PurchaseOrder-'.$purchaseOrder->po_number.'.pdf';

        return $pdf->download($filename);
    }
}
