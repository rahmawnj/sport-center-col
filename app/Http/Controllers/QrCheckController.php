<?php

namespace App\\Http\\Controllers;

use App\\Models\\MemberProfile;
use App\\Models\\Transaction;
use App\\Models\\UserMembership;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Inertia\\Inertia;
use Inertia\\Response;

class QrCheckController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/operations/QrCheck');
    }

    public function check(Request $request): Response|RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
        ]);

        $code = trim($validated['code']);
        $member = MemberProfile::query()->with('user:id,name,email')->where('member_code', $code)->first();

        if ($member) {
            $membership = UserMembership::query()
                ->with('package:id,name')
                ->where('user_id', $member->user_id)
                ->where('status', 'active')
                ->whereDate('start_date', '<=', today())
                ->whereDate('end_date', '>=', today())
                ->latest('end_date')
                ->first();

            return Inertia::render('admin/operations/QrCheck', [
                'searchedCode' => $code,
                'result' => [
                    'kind' => 'member',
                    'valid' => (bool) $membership,
                    'status' => $membership ? 'Membership aktif' : 'Tidak memiliki membership aktif',
                    'name' => $member->user?->name ?? '—',
                    'identifier' => $member->member_code,
                    'detail' => $membership?->package?->name ?? 'Tidak ada paket aktif',
                    'period' => $membership
                        ? $membership->start_date->format('d M Y').' - '.$membership->end_date->format('d M Y')
                        : null,
                ],
            ]);
        }

        $transaction = Transaction::query()
            ->with('sessionParticipants.schedule.sportClass')
            ->where('invoice_number', $code)
            ->first();

        if (! $transaction) {
            return Inertia::render('admin/operations/QrCheck', [
                'searchedCode' => $code,
                'result' => [
                    'kind' => 'unknown',
                    'valid' => false,
                    'status' => 'QR Code tidak ditemukan',
                    'name' => null,
                    'identifier' => $code,
                    'detail' => 'Kode bukan member code atau nomor invoice yang terdaftar.',
                    'period' => null,
                ],
            ]);
        }

        $paid = in_array($transaction->payment_status, ['fully_paid', 'paid'], true);
        $approved = $transaction->transactionable_type !== 'booking' || $transaction->booking_status === 'approved';
        $valid = $paid && $approved;

        return Inertia::render('admin/operations/QrCheck', [
            'searchedCode' => $code,
            'result' => [
                'kind' => $transaction->transactionable_type,
                'valid' => $valid,
                'status' => ! $paid ? 'Pembayaran belum lunas' : (! $approved ? 'Booking belum disetujui' : 'Transaksi valid'),
                'name' => $transaction->customer_name ?? 'Umum',
                'identifier' => $transaction->invoice_number,
                'detail' => match ($transaction->transactionable_type) {
                    'booking' => 'Booking',
                    'walk_in' => 'Walk-in',
                    'class' => 'Pendaftaran kelas',
                    'membership' => 'Membership',
                    'trainer_package' => 'Paket personal trainer',
                    default => 'Transaksi',
                },
                'period' => $transaction->created_at?->format('d M Y H:i'),
            ],
        ]);
    }
}
