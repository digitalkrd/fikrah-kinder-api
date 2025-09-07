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
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('academic_context_id')->nullable()->index();
            $table->string('category')->nullable();
            $table->unsignedBigInteger('status_id')->nullable()->index();
            $table->datetime('start_date');
            $table->datetime('end_date')->nullable();
            $table->string('type'); //hour, day
            $table->decimal('total_hour')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('staff_id')->nullable()->index();
            $table->unsignedBigInteger('added_by')->index();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
