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

        $data = $this->validatedPricing($request);
        abort_if(
            $facility->walkInPricingRules()->where('day_of_week', $data['day_of_week'])->exists(),
            422,
            'Tarif untuk hari tersebut sudah tersedia. Gunakan tombol edit untuk mengubahnya.',
        );

        $facility->walkInPricingRules()->create($data);

        return back()->with('success', 'Tarif Walk-in berhasil ditambahkan.');
    }

    public function updatePricingRule(Request $request, FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);

        $data = $this->validatedPricing($request);
        abort_if(
            $rule->facility->walkInPricingRules()
                ->where('day_of_week', $data['day_of_week'])
                ->where('id', '!=', $rule->id)
                ->exists(),
            422,
            'Tarif untuk hari tersebut sudah tersedia.',
        );

        $rule->update($data);

        return back()->with('success', 'Tarif Walk-in berhasil diperbarui.');
    }

    public function destroyPricingRule(FacilityWalkInPricingRule $rule): RedirectResponse
    {
        abort_unless($rule->facility->has_walk_in, 422);
        $rule->delete();

        return back()->with('success', 'Tarif Walk-in berhasil dihapus.');
    }

    private function validatedPricing(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'day_of_week' => [
                'required',
                Rule::in(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']),
            ],
            'regular_start_time' => ['required', 'date_format:H:i'],
            'regular_end_time' => ['required', 'date_format:H:i', 'after:regular_start_time'],
            'regular_price' => ['required', 'numeric', 'min:0'],
            'promo_start_time' => ['nullable', 'required_with:promo_end_time,promo_price', 'date_format:H:i'],
            'promo_end_time' => ['nullable', 'required_with:promo_start_time,promo_price', 'date_format:H:i', 'after:promo_start_time'],
            'promo_price' => ['nullable', 'required_with:promo_start_time,promo_end_time', 'numeric', 'min:0'],
        ]);

        $validator->after(function ($validator) use ($request) {
            $promoStart = $request->input('promo_start_time');
            $promoEnd = $request->input('promo_end_time');
            $regularStart = $request->input('regular_start_time');
            $regularEnd = $request->input('regular_end_time');

            if ($promoStart && $promoEnd && $regularStart && $regularEnd
                && $promoStart < $regularEnd && $regularStart < $promoEnd) {
                $validator->errors()->add(
                    'promo_start_time',
                    'Jam promo tidak boleh bertumpuk dengan jam regular price.',
                );
            }
        });

        return $validator->validate();
    }
}
