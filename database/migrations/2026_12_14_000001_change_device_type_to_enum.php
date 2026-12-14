<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gym uses face recognition; the other seeded sports use QR codes.
        $gymSportIds = DB::table('sports')->where('slug', 'gym')->pluck('id');

        DB::table('devices')->whereIn('sport_id', $gymSportIds)->update(['type' => 'face']);
        DB::table('devices')->whereNotIn('sport_id', $gymSportIds)->update(['type' => 'qrcode']);

        Schema::table('devices', function (Blueprint $table) {
            $table->enum('type', ['qrcode', 'face'])->default('qrcode')->change();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('type')->nullable()->default(null)->change();
        });
    }
};
