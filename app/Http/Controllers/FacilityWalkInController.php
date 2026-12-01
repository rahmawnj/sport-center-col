<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\FacilityWalkInPricingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FacilityWalkInController extends Controller
{
    public function storePricingRule(Request $request, Facility $facility): RedirectResponse
    {
        abort_unless($facility->has_walk_in, 422, 'Fitur Walk-in belum diaktifkan.');
        $data = $this->pricingRules($request, $facility);
        $facility->walkInPricingRules()->create($data);

        return back()->with('success', 'Tarif Walk-in berhasil ditambahkan.');
    }

    public function updatePricingRule(Request $request, FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->update($this->pricingRules($request, $rule->facility));

        return back()->with('success', 'Tarif Walk-in berhasil diperbarui.');
    }

    public function destroyPricingRule(FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->delete();

        return back()->with('success', 'Tarif Walk-in berhasil dihapus.');
    }

    private function pricingRules(Request $request, Facility $facility): array
    {
        return $request->validate([
            'court_id' => [
                'nullable',
                'integer',
                Rule::exists('courts', 'id')->where('facility_id', $facility->id),
            ],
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