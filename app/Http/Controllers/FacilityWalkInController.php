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

        return back()->with('success', 'Aturan harga Walk-in berhasil ditambahkan.');
    }

    public function updatePricingRule(Request $request, FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->update($this->validatedPricing($request, $rule->facility, $rule));

        return back()->with('success', 'Aturan harga Walk-in berhasil diperbarui.');
    }

    public function destroyPricingRule(FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->delete();

        return back()->with('success', 'Aturan harga Walk-in berhasil dihapus.');
    }

    private function validatedPricing(Request $request, Facility $facility, ?FacilityWalkInPricingRule $currentRule = null): array
    {
        $isDurationPromo = $request->input('pricing_type') === 'duration_promo';

        $validator = Validator::make($request->all(), [
            'day_of_week' => ['required', Rule::in(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])],
            'pricing_type' => ['required', Rule::in(['regular', 'promo', 'duration_promo'])],
            'start_time' => [Rule::requiredIf(! $isDurationPromo), 'nullable', 'date_format:H:i'],
            'end_time' => [Rule::requiredIf(! $isDurationPromo), 'nullable', 'date_format:H:i', 'after:start_time'],
            'price' => [Rule::requiredIf(! $isDurationPromo), 'nullable', 'numeric', 'min:0'],
            'min_duration_minutes' => [Rule::requiredIf(! $isDurationPromo), 'nullable', 'integer', 'min:1', 'max:10080'],
            'duration_threshold_minutes' => [Rule::requiredIf($isDurationPromo), 'nullable', 'integer', 'min:1', 'max:10080'],
            'max_duration_minutes' => ['nullable', 'integer', 'gt:duration_threshold_minutes', 'max:10080'],
            'discount_type' => [Rule::requiredIf($isDurationPromo), 'nullable', Rule::in(['percentage', 'fixed'])],
            'discount_value' => [Rule::requiredIf($isDurationPromo), 'nullable', 'numeric', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($request, $facility, $currentRule, $isDurationPromo) {
            $day = $request->input('day_of_week');

            if ($isDurationPromo) {
                if ($request->input('discount_type') === 'percentage' && (float) $request->input('discount_value') > 100) {
                    $validator->errors()->add('discount_value', 'Diskon persentase tidak boleh lebih dari 100%.');
                }

                $threshold = (int) $request->input('duration_threshold_minutes');
                $max = $request->input('max_duration_minutes') !== null && $request->input('max_duration_minutes') !== ''
                    ? (int) $request->input('max_duration_minutes')
                    : null;

                if ($day && $threshold > 0 && $request->boolean('is_active', true)) {
                    $overlap = $facility->walkInPricingRules()
                        ->where('day_of_week', $day)
                        ->where('pricing_type', 'duration_promo')
                        ->where('is_active', true)
                        ->when($currentRule, fn ($query) => $query->where('id', '!=', $currentRule->id))
                        ->when($max !== null, fn ($query) => $query->where(function ($range) use ($max) {
                            $range->whereNull('max_duration_minutes')
                                ->orWhere('duration_threshold_minutes', '<=', $max);
                        }))
                        ->where(function ($query) use ($threshold) {
                            $query->whereNull('max_duration_minutes')
                                ->orWhere('max_duration_minutes', '>=', $threshold);
                        })
                        ->exists();

                    if ($overlap) {
                        $validator->errors()->add('duration_threshold_minutes', 'Rentang durasi bertumpuk dengan promo durasi aktif lain pada hari yang sama.');
                    }
                }

                return;
            }

            $start = $request->input('start_time');
            $end = $request->input('end_time');
            $type = $request->input('pricing_type');

            if (! $start || ! $end || ! $day || ! $type) {
                return;
            }

            $overlap = $facility->walkInPricingRules()
                ->where('day_of_week', $day)
                ->where('pricing_type', $type)
                ->where('is_active', true)
                ->when($currentRule, fn ($query) => $query->where('id', '!=', $currentRule->id))
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->exists();

            if ($overlap) {
                $validator->errors()->add('start_time', 'Rentang jam bertumpuk dengan tarif sejenis lain pada hari yang sama.');
            }
        });

        $data = $validator->validate();

        if ($isDurationPromo) {
            $data['start_time'] = null;
            $data['end_time'] = null;
            $data['price'] = null;
            $data['min_duration_minutes'] = null;
        } else {
            $data['duration_threshold_minutes'] = null;
            $data['max_duration_minutes'] = null;
            $data['discount_type'] = null;
            $data['discount_value'] = null;
            $data['is_active'] = true;
        }

        return $data;
    }
}
