<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE transactions MODIFY payment_method ENUM('cash', 'bank_transfer', 'qris') NOT NULL");

        Schema::table('transactions', function (Blueprint $table) {
            $table->text('qris_url')->nullable()->after('payment_method');
            $table->dateTime('qris_expiry_at')->nullable()->after('qris_url');
            $table->string('midtrans_transaction_id')->nullable()->after('qris_expiry_at');
            $table->string('midtrans_transaction_status')->nullable()->after('midtrans_transaction_id');
            $table->string('midtrans_environment', 20)->nullable()->after('midtrans_transaction_status');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn([
                'qris_url',
                'qris_expiry_at',
                'midtrans_transaction_id',
                'midtrans_transaction_status',
                'midtrans_environment',
            ]);
        });

        // Keep the QRIS enum value while rolling back this migration so existing
        // transactions are not truncated before older migrations drop the table.
        DB::statement("ALTER TABLE transactions MODIFY payment_method ENUM('cash', 'bank_transfer', 'qris') NOT NULL");
    }
};
