<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'guest_email')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('guest_email')->nullable()->after('guest_name');
            });
        }

        if (! Schema::hasColumn('transactions', 'guest_phone')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('guest_phone', 50)->nullable()->after('guest_email');
            });
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('transactionable_type', ['membership', 'booking', 'trainer_package', 'class', 'entry', 'walk_in'])
                ->default('booking')
                ->change();
        });
    }

    public function down(): void
    {
        DB::table('transactions')
            ->where('transactionable_type', 'walk_in')
            ->update(['transactionable_type' => 'booking']);

        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('transactionable_type', ['membership', 'booking', 'trainer_package', 'class', 'entry'])
                ->default('booking')
                ->change();
        });

        if (Schema::hasColumn('transactions', 'guest_phone')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropColumn('guest_phone');
            });
        }

        if (Schema::hasColumn('transactions', 'guest_email')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropColumn('guest_email');
            });
        }
    }
};
