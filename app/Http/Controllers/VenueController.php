<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\Sport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class VenueController extends Controller
{
    public function store(Request $request, Sport $sport): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $data['amenities'] = $this->normalizeAmenities($request->input('amenities'));
        $data['price_adjustment'] = $data['price_adjustment'] ?? 0;
        $data['image'] = $request->file('image')?->store('units', 'public');

        $sport->units()->create($data);

        return back()->with('success', 'Tipe unit berhasil dibuat.');
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $data['amenities'] = $this->normalizeAmenities($request->input('amenities'));
        $data['price_adjustment'] = $data['price_adjustment'] ?? 0;

        if ($request->hasFile('image')) {
            if ($unit->image) {
                Storage::disk('public')->delete($unit->image);
            }

            $data['image'] = $request->file('image')->store('units', 'public');
        } else {
            unset($data['image']);
        }

        $unit->update($data);

        return back()->with('success', 'Tipe unit berhasil diperbarui.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        abort_if(
            $unit->bookings()->exists(),
            422,
            'Tipe unit tidak dapat dihapus karena sudah memiliki booking.',
        );

        if ($unit->image) {
            Storage::disk('public')->delete($unit->image);
        }

        $unit->delete();

        return back()->with('success', 'Tipe unit berhasil dihapus.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['required', 'integer', 'min:1', 'max:65535'],
            'image' => ['nullable', 'image', 'max:5120'],
            'price_adjustment' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(['available', 'maintenance', 'inactive'])],
        ];
    }

    /**
     * @return array<int, string>|null
     */
    private function normalizeAmenities(mixed $value): ?array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);
        $items = array_values(array_unique(array_filter(
            array_map(fn ($item) => trim((string) $item), $items),
            fn ($item) => $item !== '',
        )));

        return $items ?: null;
    }
}
