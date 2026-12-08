<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE sports MODIFY unit_type ENUM('court', 'table', 'area', 'rink', 'room', 'bike') NOT NULL DEFAULT 'area'");
    }

    public function down(): void
    {
        DB::statement("UPDATE sports SET unit_type = 'room' WHERE unit_type = 'bike'");
        DB::statement("ALTER TABLE sports MODIFY unit_type ENUM('court', 'table', 'area', 'rink', 'room') NOT NULL DEFAULT 'area'");
    }
};
