<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE facility_walk_in_pricing_rules MODIFY pricing_type ENUM('regular', 'promo', 'duration_promo') NOT NULL");

        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->time('start_time')->nullable()->change();
            $table->time('end_time')->nullable()->change();
            $table->decimal('price', 15, 2)->nullable()->change();
            $table->unsignedInteger('max_duration_minutes')->nullable()->after('min_duration_minutes');
            $table->enum('discount_type', ['percentage', 'fixed'])->nullable()->after('max_duration_minutes');
            $table->decimal('discount_value', 15, 2)->nullable()->after('discount_type');
            $table->boolean('is_active')->default(true)->after('discount_value');
        });
    }

    public function down(): void
    {
        if (DB::table('facility_walk_in_pricing_rules')->where('pricing_type', 'duration_promo')->exists()) {
            throw new RuntimeException('Hapus aturan Duration Promo terlebih dahulu sebelum rollback migration ini.');
        }

        Schema::table('facility_walk_in_pricing_rules', function (Blueprint $table) {
            $table->dropColumn(['max_duration_minutes', 'discount_type', 'discount_value', 'is_active']);
            $table->time('start_time')->nullable(false)->change();
            $table->time('end_time')->nullable(false)->change();
            $table->decimal('price', 15, 2)->nullable(false)->change();
        });

        DB::statement("ALTER TABLE facility_walk_in_pricing_rules MODIFY pricing_type ENUM('regular', 'promo') NOT NULL");
    }
};
