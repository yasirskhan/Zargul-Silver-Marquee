<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE hall_inventory_movement_events DROP CONSTRAINT IF EXISTS hall_inventory_movement_events_event_kind_check");
        DB::statement("ALTER TABLE hall_inventory_movement_events ADD CONSTRAINT hall_inventory_movement_events_event_kind_check CHECK (event_kind IN ('opening_owned','acquire_owned','dispatch_owned_loan','return_owned_good','return_owned_damaged','accept_borrowed','send_borrowed_back','confirm_borrowed_return','damage_borrowed','reclassify_owned_damage','restore_owned_usable','writeoff_owned_on_loan','writeoff_owned_damaged','writeoff_borrowed_transit','shortage_writeoff'))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE hall_inventory_movement_events DROP CONSTRAINT IF EXISTS hall_inventory_movement_events_event_kind_check");
        DB::statement("ALTER TABLE hall_inventory_movement_events ADD CONSTRAINT hall_inventory_movement_events_event_kind_check CHECK (event_kind IN ('opening_owned','acquire_owned','dispatch_owned_loan','return_owned_good','return_owned_damaged','accept_borrowed','send_borrowed_back','confirm_borrowed_return','damage_borrowed','reclassify_owned_damage','restore_owned_usable','writeoff_owned_on_loan','writeoff_owned_damaged','writeoff_borrowed_transit'))");
    }
};
