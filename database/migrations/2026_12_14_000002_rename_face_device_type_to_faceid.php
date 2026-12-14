<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->enum('type', ['qrcode', 'face', 'faceid'])->default('qrcode')->change();
        });

        DB::table('devices')->where('type', 'face')->update(['type' => 'faceid']);

        Schema::table('devices', function (Blueprint $table) {
            $table->enum('type', ['qrcode', 'faceid'])->default('qrcode')->change();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->enum('type', ['qrcode', 'face', 'faceid'])->default('qrcode')->change();
        });

        DB::table('devices')->where('type', 'faceid')->update(['type' => 'face']);

        Schema::table('devices', function (Blueprint $table) {
            $table->enum('type', ['qrcode', 'face'])->default('qrcode')->change();
        });
    }
};
