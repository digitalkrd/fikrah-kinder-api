<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
     public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('item_name');
            $table->string('item_type')->nullable()->index();
            $table->string('category')->nullable()->index();
            $table->string('location')->nullable();
            $table->unsignedBigInteger('status_id')->nullable()->index();
            $table->integer('available_quantity')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->date('purchase_date')->nullable();
            $table->unsignedBigInteger('staff_id')->nullable()->index();
            $table->unsignedBigInteger('school_id')->index();
            $table->unsignedBigInteger('department_id')->nullable()->index();
            $table->unsignedBigInteger('added_by')->index();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
