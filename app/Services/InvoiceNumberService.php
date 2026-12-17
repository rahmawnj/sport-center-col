<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceNumberService
{
    private const TYPE_CODES = [
        'booking' => 'BK',
        'walk_in' => 'WI',
        'class' => 'KL',
        'membership' => 'MB',
        'trainer_package' => 'TP',
        'entry' => 'WI',
        'App\\Models\\Package' => 'WI',
    ];

    public function generate(string $transactionType, ?Carbon $date = null): string
    {
        $code = self::TYPE_CODES[$transactionType]
            ?? (str_ends_with($transactionType, 'MemberTrainerPackage') ? 'TP' : null);

        if (! $code) {
            throw new InvalidArgumentException("Jenis transaksi tidak memiliki kode invoice: {$transactionType}");
        }

        $date ??= now();
        $dateKey = $date->format('Ymd');

        return DB::transaction(function () use ($code, $dateKey) {
            DB::table('invoice_sequences')->insertOrIgnore([
                'type_code' => $code,
                'invoice_date' => $dateKey,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('invoice_sequences')
                ->where('type_code', $code)
                ->where('invoice_date', $dateKey)
                ->lockForUpdate()
                ->first();

            $next = (int) $sequence->last_number + 1;

            DB::table('invoice_sequences')
                ->where('type_code', $code)
                ->where('invoice_date', $dateKey)
                ->update(['last_number' => $next, 'updated_at' => now()]);

            return sprintf('INV/%s%s%04d', $code, $dateKey, $next);
        }, 5);
    }
}
