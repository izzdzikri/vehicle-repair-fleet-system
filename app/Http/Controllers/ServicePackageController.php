<?php

namespace App\Http\Controllers;

use App\Models\ServicePackage;
use App\Models\ServicePackageItem;
use App\Models\SparePart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServicePackageController extends Controller
{
    public function index()
    {
        $packages = ServicePackage::with('items.sparePart')
            ->orderByDesc('is_active')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $spareParts = SparePart::orderBy('category')->orderBy('name')->get();

        return view('pricing.service-packages', compact('packages', 'spareParts'));
    }

    public function store(Request $request)
    {
        [$data, $aggregatedItems] = $this->validatePackage($request);

        DB::transaction(function () use ($data, $aggregatedItems) {
            $package = ServicePackage::create([
                'name' => $data['name'],
                'category' => $data['category'],
                'description' => $data['description'] ?? null,
                'labour_description' => $data['labour_description'] ?? null,
                'labour_charge' => (float) ($data['labour_charge'] ?? 0),
                'is_active' => true,
            ]);

            foreach ($aggregatedItems as $sparePartId => $qty) {
                ServicePackageItem::create([
                    'service_package_id' => $package->id,
                    'spare_part_id' => $sparePartId,
                    'quantity' => $qty,
                ]);
            }
        });

        return back()->with('success', 'Service package created successfully.');
    }

    public function update(Request $request, ServicePackage $servicePackage)
    {
        [$data, $aggregatedItems] = $this->validatePackage($request);

        DB::transaction(function () use ($servicePackage, $data, $aggregatedItems) {
            $servicePackage->update([
                'name' => $data['name'],
                'category' => $data['category'],
                'description' => $data['description'] ?? null,
                'labour_description' => $data['labour_description'] ?? null,
                'labour_charge' => (float) ($data['labour_charge'] ?? 0),
            ]);

            $servicePackage->items()->delete();

            foreach ($aggregatedItems as $sparePartId => $qty) {
                ServicePackageItem::create([
                    'service_package_id' => $servicePackage->id,
                    'spare_part_id' => $sparePartId,
                    'quantity' => $qty,
                ]);
            }
        });

        return back()->with('success', 'Service package updated successfully.');
    }

    public function toggle(ServicePackage $servicePackage)
    {
        $servicePackage->update(['is_active' => ! $servicePackage->is_active]);

        $state = $servicePackage->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Service package '{$servicePackage->name}' {$state}.");
    }

    public function destroy(ServicePackage $servicePackage)
    {
        $name = $servicePackage->name;
        $servicePackage->delete();

        return back()->with('success', "Service package '{$name}' deleted.");
    }

    /**
     * Filter blank rows from dynamic UI items, validate, and sum duplicate spare_part_ids.
     *
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    private function validatePackage(Request $request): array
    {
        $filteredItems = collect($request->input('items', []))
            ->filter(fn ($row) => is_array($row) && ! empty($row['spare_part_id']))
            ->values()
            ->all();

        $request->merge(['items' => $filteredItems]);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'labour_description' => 'nullable|string|max:150',
            'labour_charge' => 'nullable|numeric|min:0',
            'items' => 'nullable|array',
            'items.*.spare_part_id' => 'required_with:items|exists:spare_parts,id',
            'items.*.quantity' => 'required_with:items|integer|min:1',
        ]);

        $aggregated = [];
        foreach ($data['items'] ?? [] as $row) {
            $partId = (int) $row['spare_part_id'];
            $aggregated[$partId] = ($aggregated[$partId] ?? 0) + (int) $row['quantity'];
        }

        return [$data, $aggregated];
    }
}
