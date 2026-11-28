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
        DB::statement("DROP INDEX IF EXISTS shortage_investigation_line_unique");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations DROP COLUMN IF EXISTS ownership");
    }
};
