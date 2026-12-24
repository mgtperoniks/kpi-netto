<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade md_heat_numbers_mirror in KPI Netto to match MasterDataKPI & KPI Bubut kitir schema.
     * Non-destructive: preserves all existing legacy records.
     */
    public function up(): void
    {
        if (! Schema::hasTable('md_heat_numbers_mirror')) {
            return;
        }

        // 1. Add traveler_number (nullable unique), heat_date (nullable), and timestamps
        Schema::table('md_heat_numbers_mirror', function (Blueprint $table) {
            if (! Schema::hasColumn('md_heat_numbers_mirror', 'traveler_number')) {
                $table->string('traveler_number', 60)->nullable()->unique()->after('id');
            }

            if (! Schema::hasColumn('md_heat_numbers_mirror', 'heat_date')) {
                $table->date('heat_date')->nullable()->after('kode_produksi');
            }

            if (! Schema::hasColumn('md_heat_numbers_mirror', 'created_at') && ! Schema::hasColumn('md_heat_numbers_mirror', 'updated_at')) {
                $table->timestamps();
            }
        });

        // 2. Drop legacy composite unique constraint (heat_number, item_code) to allow multi-kitir per heat+item
        try {
            if (Schema::hasIndex('md_heat_numbers_mirror', 'unique_heat_item')) {
                Schema::table('md_heat_numbers_mirror', function (Blueprint $table) {
                    $table->dropUnique('unique_heat_item');
                });
            }
        } catch (\Throwable $e) {
            // Constraint may already be absent on some environments
        }

        // 3. Make item_code nullable (for Fitting PFKTR records without Master Item code)
        if (Schema::hasColumn('md_heat_numbers_mirror', 'item_code')) {
            Schema::table('md_heat_numbers_mirror', function (Blueprint $table) {
                $table->string('item_code', 50)->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations safely without corrupting nullable item_code data.
     */
    public function down(): void
    {
        if (! Schema::hasTable('md_heat_numbers_mirror')) {
            return;
        }

        if (Schema::hasColumn('md_heat_numbers_mirror', 'item_code')) {
            $nullItemCount = DB::table('md_heat_numbers_mirror')
                ->whereNull('item_code')
                ->orWhere('item_code', '')
                ->count();

            if ($nullItemCount > 0) {
                throw new \RuntimeException(
                    "Rollback dibatalkan: terdapat {$nullItemCount} record pada md_heat_numbers_mirror dengan item_code NULL/kosong."
                );
            }

            Schema::table('md_heat_numbers_mirror', function (Blueprint $table) {
                $table->string('item_code', 50)->nullable(false)->change();
            });
        }

        Schema::table('md_heat_numbers_mirror', function (Blueprint $table) {
            if (Schema::hasColumn('md_heat_numbers_mirror', 'traveler_number')) {
                try {
                    $table->dropUnique(['traveler_number']);
                } catch (\Throwable $e) {
                }
                $table->dropColumn('traveler_number');
            }

            if (Schema::hasColumn('md_heat_numbers_mirror', 'heat_date')) {
                $table->dropColumn('heat_date');
            }

            if (Schema::hasColumn('md_heat_numbers_mirror', 'created_at') && Schema::hasColumn('md_heat_numbers_mirror', 'updated_at')) {
                $table->dropTimestamps();
            }
        });
    }
};
