<?php

namespace Database\Seeders;

use App\Models\MembershipPackage;
use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MembershipPackageSeeder extends Seeder
{
    /**
     * Build the membership catalog from existing bookable packages marked
     * as "membership". This seeder does not modify schema or migrations.
     */
    public function run(): void
    {
        if (! Schema::hasTable('membership_packages') || ! Schema::hasColumn('membership_packages', 'session_quota')) {
            $this->command?->warn('Membership packages were skipped because the expected table/column is missing.');

            return;
        }

        DB::transaction(function (): void {
            $packages = Package::query()
                ->with('sport')
                ->where('type', 'membership')
                ->whereNotNull('duration_days')
                ->whereHas('sport', fn ($query) => $query->where('slug', 'gym'))
                ->orderBy('duration_days')
                ->get();

            $activeNames = $packages->pluck('name')->all();

            $packages->each(function (Package $package): void {
                    preg_match('/(\d+)\s*sesi/i', $package->name, $matches);
                    $sessionQuota = isset($matches[1]) ? (int) $matches[1] : null;
                    $sportName = $package->sport?->name;

                    $description = trim(implode(' - ', array_filter([
                        $sportName,
                        $sessionQuota
                            ? "Kuota {$sessionQuota} sesi selama {$package->duration_days} hari"
                            : "Akses membership selama {$package->duration_days} hari",
                    ])));

                    MembershipPackage::withTrashed()->updateOrCreate(
                        ['name' => $package->name],
                        [
                            'price' => $package->price,
                            'duration_days' => $package->duration_days,
                            'session_quota' => $sessionQuota,
                            'description' => $description,
                            'deleted_at' => null,
                        ]
                    );
                });

            // Sembunyikan katalog membership lama non-Gym dan paket lama Gym
            // yang sudah tidak dipakai. Soft delete menjaga histori legacy.
            MembershipPackage::withTrashed()
                ->whereNotIn('name', $activeNames)
                ->update(['deleted_at' => now()]);
        });
    }
}
