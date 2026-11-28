<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations ADD COLUMN IF NOT EXISTS recovery_reference varchar(500) NULL");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations ADD COLUMN IF NOT EXISTS decision_reason varchar(500) NULL");
    }
    public function down(): void {
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations DROP COLUMN IF EXISTS recovery_reference");
        DB::statement("ALTER TABLE hall_inventory_shortage_investigations DROP COLUMN IF EXISTS decision_reason");
    }
};
