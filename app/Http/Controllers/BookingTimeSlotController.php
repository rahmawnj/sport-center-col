<?php

namespace App\Http\Controllers;

use App\Models\BookingTimeSlot;
use App\Models\Sport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BookingTimeSlotController extends Controller
{
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function store(Request $request, Sport $sport): RedirectResponse
    {
        $data = $request->validate([
            'day' => ['required', 'in:'.implode(',', self::DAYS)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);

        $data['sport_id'] = $sport->id;
        $this->ensureNoConflict($data);
        BookingTimeSlot::create($data);

        return back()->with('success', 'Jam dan harga booking berhasil ditambahkan.');
    }

    public function update(Request $request, Sport $sport, BookingTimeSlot $bookingTimeSlot): RedirectResponse
    {
        abort_unless($bookingTimeSlot->sport_id === $sport->id, 404);

        $data = $request->validate([
            'day' => ['required', 'in:'.implode(',', self::DAYS)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);

        $data['sport_id'] = $sport->id;
        $this->ensureNoConflict($data, $bookingTimeSlot->id);
        $bookingTimeSlot->update($data);

        return back()->with('success', 'Jam dan harga booking berhasil diperbarui.');
    }

    public function destroy(Sport $sport, BookingTimeSlot $bookingTimeSlot): RedirectResponse
    {
        abort_unless($bookingTimeSlot->sport_id === $sport->id, 404);
        $bookingTimeSlot->delete();

        return back()->with('success', 'Rentang jam booking berhasil dihapus.');
    }

    private function ensureNoConflict(array $data, ?int $ignoreId = null): void
    {
        if (! $data['is_active']) {
            return;
        }

        $turnaround = max(0, (int) Sport::query()->whereKey($data['sport_id'])->value('turnaround_minutes'));
        $start = $this->toMinutes($data['start_time']);
        $end = $this->toMinutes($data['end_time']);

        $conflict = BookingTimeSlot::query()
            ->where('sport_id', $data['sport_id'])
            ->where('day', $data['day'])
            ->where('is_active', true)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->get(['start_time', 'end_time'])
            ->contains(function (BookingTimeSlot $slot) use ($start, $end, $turnaround) {
                $otherStart = $this->toMinutes((string) $slot->start_time);
                $otherEnd = $this->toMinutes((string) $slot->end_time);

                return $start < ($otherEnd + $turnaround)
                    && ($end + $turnaround) > $otherStart;
            });

        if ($conflict) {
            throw ValidationException::withMessages([
                'start_time' => "Rentang jam pada hari tersebut bertabrakan atau terlalu mepet. Beri jeda minimal {$turnaround} menit sesuai pengaturan fasilitas.",
            ]);
        }
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hours * 60) + (int) $minutes;
    }
}
