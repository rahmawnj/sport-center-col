<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const LEGACY_INDEX = 'booking_slots_sport_day_active_start_idx';

    private const CURRENT_INDEX = 'booking_slots_sport_day_active_start_v2_idx';

    public function up(): void
    {
        if (! Schema::hasColumn('booking_time_slots', 'day_type')) {
            return;
        }

        $needsDayMigration = ! Schema::hasColumn('booking_time_slots', 'day');

        Schema::table('booking_time_slots', function (Blueprint $table) use ($needsDayMigration): void {
            if ($needsDayMigration) {
                $table->enum('day', [
                    'monday', 'tuesday', 'wednesday', 'thursday',
                    'friday', 'saturday', 'sunday',
                ])->nullable()->after('sport_id');
            }

            if (! Schema::hasColumn('booking_time_slots', 'price')) {
                $table->decimal('price', 12, 2)->default(0)->after('end_time');
            }
        });

        // Only expand the legacy day_type rows when the day column was just added.
        // This also makes the migration safe to retry after a partial DDL failure.
        if ($needsDayMigration) {
            $dayMap = [
                'all' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
                'weekday' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                'weekend' => ['saturday', 'sunday'],
            ];

            foreach (DB::table('booking_time_slots')->orderBy('id')->get() as $slot) {
                $days = $dayMap[$slot->day_type] ?? ['monday'];

                DB::table('booking_time_slots')
                    ->where('id', $slot->id)
                    ->update(['day' => $days[0]]);

                foreach (array_slice($days, 1) as $day) {
                    DB::table('booking_time_slots')->insert([
                        'sport_id' => $slot->sport_id,
                        'day' => $day,
                        'start_time' => $slot->start_time,
                        'end_time' => $slot->end_time,
                        'price' => 0,
                        'is_active' => $slot->is_active,
                        'created_at' => $slot->created_at,
                        'updated_at' => $slot->updated_at,
                    ]);
                }
            }
        }

        // Create the replacement first. MySQL needs an index beginning with
        // sport_id to support the foreign key while the old index is removed.
        if (! $this->hasIndex(self::CURRENT_INDEX)) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->index(
                    ['sport_id', 'day', 'is_active', 'start_time'],
                    self::CURRENT_INDEX,
                );
            });
        }

        if ($this->hasIndex(self::LEGACY_INDEX)) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->dropIndex(self::LEGACY_INDEX);
            });
        }

        if (Schema::hasColumn('booking_time_slots', 'day_type')) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->dropColumn('day_type');
            });
        }
    }

    public function down(): void
    {
        // Fresh installs already use the new schema; this migration was a no-op there.
        if (
            ! Schema::hasColumn('booking_time_slots', 'day_type')
            && ! $this->hasIndex(self::CURRENT_INDEX)
        ) {
            return;
        }

        if (! Schema::hasColumn('booking_time_slots', 'day_type')) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->enum('day_type', ['all', 'weekday', 'weekend'])
                    ->default('all')
                    ->after('sport_id');
            });
        }

        if (Schema::hasColumn('booking_time_slots', 'day')) {
            DB::table('booking_time_slots')->update([
                'day_type' => DB::raw("CASE
                    WHEN day IN ('saturday', 'sunday') THEN 'weekend'
                    ELSE 'weekday'
                END"),
            ]);
        }

        // Add the legacy index before removing the replacement so the
        // sport_id foreign key always has a supporting index.
        if (! $this->hasIndex(self::LEGACY_INDEX)) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->index(
                    ['sport_id', 'day_type', 'is_active', 'start_time'],
                    self::LEGACY_INDEX,
                );
            });
        }

        if ($this->hasIndex(self::CURRENT_INDEX)) {
            Schema::table('booking_time_slots', function (Blueprint $table): void {
                $table->dropIndex(self::CURRENT_INDEX);
            });
        }

        $columnsToDrop = [];
        if (Schema::hasColumn('booking_time_slots', 'day')) {
            $columnsToDrop[] = 'day';
        }
        if (Schema::hasColumn('booking_time_slots', 'price')) {
            $columnsToDrop[] = 'price';
        }

        if ($columnsToDrop !== []) {
            Schema::table('booking_time_slots', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    private function hasIndex(string $indexName): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'booking_time_slots')
            ->where('index_name', $indexName)
            ->exists();
    }
};
