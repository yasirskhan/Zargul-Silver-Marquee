<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hall_inventory_shortage_investigations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('hall_id');
            $table->uuid('item_id');
            $table->uuid('stocktake_id');
            $table->uuid('variance_review_id');
            $table->integer('book_quantity');
            $table->integer('counted_quantity');
            $table->integer('shortage_quantity');
            $table->bigInteger('book_revision');
            $table->string('disposition', 20);
            $table->string('status', 20)->default('pending');
            $table->text('evidence');
            $table->unsignedBigInteger('proposed_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->uuid('movement_id')->nullable();
            $table->timestampsTz();
            $table->unique(['company_id', 'stocktake_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hall_inventory_shortage_investigations');
    }
};
