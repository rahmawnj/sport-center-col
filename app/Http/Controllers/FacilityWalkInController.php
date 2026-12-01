<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use App\Models\FacilityWalkInPricingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class FacilityWalkInController extends Controller
{
    public function storePricingRule(Request $request, Facility $facility): RedirectResponse
    {
        abort_unless($facility->has_walk_in, 422, 'Fitur Walk-in belum diaktifkan.');
        $facility->walkInPricingRules()->create($this->validatedPricing($request, $facility));

        return back()->with('success', 'Tarif Walk-in berhasil ditambahkan.');
    }

    public function updatePricingRule(Request $request, FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->update($this->validatedPricing($request, $rule->facility, $rule));

        return back()->with('success', 'Tarif Walk-in berhasil diperbarui.');
    }

    public function destroyPricingRule(FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->delete();

        return back()->with('success', 'Tarif Walk-in berhasil dihapus.');
    }

    private function validatedPricing(Request $request, Facility $facility, ?FacilityWalkInPricingRule $currentRule = null): array
    {
        $validator = Validator::make($request->all(), [
            'day_of_week' => ['required', Rule::in(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])],
            'pricing_type' => ['required', Rule::in(['regular', 'promo'])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'price' => ['required', 'numeric', 'min:0'],
            'min_duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        ]);

        $validator->after(function ($validator) use ($request, $facility, $currentRule) {
            $start = $request->input('start_time');
            $end = $request->input('end_time');
            $day = $request->input('day_of_week');
            $type = $request->input('pricing_type');

            if (! $start || ! $end || ! $day || ! $type) {
                return;
            }

            // Regular and Promo may overlap. Overlap within the same type is ambiguous.
            $overlap = $facility->walkInPricingRules()
                ->where('day_of_week', $day)
                ->where('pricing_type', $type)
                ->when($currentRule, fn ($query) => $query->where('id', '!=', $currentRule->id))
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->exists();

            if ($overlap) {
                $validator->errors()->add('start_time', 'Rentang jam bertumpuk dengan tarif sejenis lain pada hari yang sama.');
            }
        });

        return $validator->validate();
    }
}
