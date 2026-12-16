<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sports', function (Blueprint $table) {
            $table->enum('booking_mode', ['exclusive', 'shared'])
                ->default('exclusive')
                ->after('unit_type');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->enum('booking_mode', ['exclusive', 'shared'])
                ->default('exclusive')
                ->after('capacity');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn('booking_mode');
        });

        Schema::table('sports', function (Blueprint $table) {
            $table->dropColumn('booking_mode');
        });
    }
};
