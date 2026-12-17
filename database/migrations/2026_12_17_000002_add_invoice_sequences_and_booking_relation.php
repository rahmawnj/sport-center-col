<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type_code', 2);
            $table->string('invoice_date', 8);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['type_code', 'invoice_date']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('booking_id')->nullable()->after('invoice_number')
                ->constrained('transaction_bookings')->nullOnDelete();
        });

        // Keep old booking invoices working while moving lookups to a real relation.
        DB::table('transactions')
            ->where('transactionable_type', 'booking')
            ->where('invoice_number', 'like', 'BK-%')
            ->orderBy('id')
            ->get(['id', 'invoice_number'])
            ->each(function ($transaction) {
                if (preg_match('/^BK-(\d+)$/', (string) $transaction->invoice_number, $matches)
                    && DB::table('transaction_bookings')->where('id', (int) $matches[1])->exists()) {
                    DB::table('transactions')
                        ->where('id', $transaction->id)
                        ->update(['booking_id' => (int) $matches[1]]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_id');
        });

        Schema::dropIfExists('invoice_sequences');
    }
};
