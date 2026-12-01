<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\FacilityUnit;
use App\Models\FacilityWalkInPricingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FacilityWalkInController extends Controller
{
    public function storeUnit(Request $request, Facility $facility): RedirectResponse
    {
        abort_unless($facility->has_walk_in, 422, 'Fitur Walk-in belum diaktifkan.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('facility_units')->where('facility_id', $facility->id)],
            'code' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
        ]);
        $facility->units()->create($data);

        return back()->with('success', 'Unit Walk-in berhasil ditambahkan.');
    }

    public function updateUnit(Request $request, FacilityUnit $unit): RedirectResponse
    {
        abort_unless($unit->facility->has_walk_in, 422);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('facility_units')->where('facility_id', $unit->facility_id)->ignore($unit->id)],
            'code' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
        ]);
        $unit->update($data);

        return back()->with('success', 'Unit Walk-in berhasil diperbarui.');
    }

    public function destroyUnit(FacilityUnit $unit): RedirectResponse
    {
        abort_unless($unit->facility->has_walk_in, 422);
        abort_if($unit->usageSessions()->exists(), 422, 'Unit sudah memiliki riwayat penggunaan dan tidak dapat dihapus.');
        $unit->delete();

        return back()->with('success', 'Unit Walk-in berhasil dihapus.');
    }

    public function storePricingRule(Request $request, Facility $facility): RedirectResponse
    {
        abort_unless($facility->has_walk_in, 422, 'Fitur Walk-in belum diaktifkan.');
        $facility->walkInPricingRules()->create($this->pricingRules($request));

        return back()->with('success', 'Tarif Walk-in berhasil ditambahkan.');
    }

    public function updatePricingRule(Request $request, FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->update($this->pricingRules($request));

        return back()->with('success', 'Tarif Walk-in berhasil diperbarui.');
    }

    public function destroyPricingRule(FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->delete();

        return back()->with('success', 'Tarif Walk-in berhasil dihapus.');
    }

    private function pricingRules(Request $request): array
    {
        return $request->validate([
            'day_type' => ['required', Rule::in(['weekday', 'weekend', 'all'])],
            'date_start' => ['nullable', 'date'],
            'date_end' => ['nullable', 'date', 'after_or_equal:date_start'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_with:start_time', 'after:start_time'],
            'price' => ['required', 'numeric', 'min:0'],
            'priority' => ['nullable', 'integer'],
        ]);
    }
}