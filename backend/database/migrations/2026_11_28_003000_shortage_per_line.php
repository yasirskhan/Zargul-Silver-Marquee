<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations ADD COLUMN IF NOT EXISTS ownership varchar(16) NOT NULL DEFAULT 'owned'");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations DROP CONSTRAINT IF EXISTS hall_inventory_shortage_investigations_company_id_stocktake_id_unique");
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS shortage_investigation_line_unique ON hall_inventory_shortage_investigations (company_id, stocktake_id, item_id, ownership)");
    }
    public function down(): void {
        $duplicates = DB::table('hall_inventory_shortage_investigations')
            ->select('company_id','stocktake_id')->groupBy('company_id','stocktake_id')
            ->havingRaw('count(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Cannot restore one-investigation-per-stocktake constraint without discarding per-line records. Resolve duplicate investigations explicitly before rollback.');
        }
        DB::statement("DROP INDEX IF EXISTS shortage_investigation_line_unique");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations DROP COLUMN IF EXISTS ownership");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations ADD CONSTRAINT hall_inventory_shortage_investigations_company_id_stocktake_id_unique UNIQUE (company_id, stocktake_id)");
    }
};
