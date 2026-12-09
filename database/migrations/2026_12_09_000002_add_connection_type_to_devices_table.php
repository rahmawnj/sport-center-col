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
            $table->enum('connection_type', ['api', 'mqtt'])
                ->default('api')
                ->after('mqtt_topic');
        });

        // Preserve the intended communication method for devices that already
        // have an MQTT topic configured.
        DB::table('devices')
            ->whereNotNull('mqtt_topic')
            ->where('mqtt_topic', '<>', '')
            ->update(['connection_type' => 'mqtt']);
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('connection_type');
        });
    }
};
