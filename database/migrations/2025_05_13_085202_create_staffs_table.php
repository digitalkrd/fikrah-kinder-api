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

        Schema::create('staffs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('department_id')->index();
            $table->string('full_name');
            $table->string('gender');
            $table->date('start_date');
            $table->date('birth_date');
            $table->string('address');
            $table->string('marital_status');
            $table->smallInteger('status_id')->index();
            $table->decimal('salary', 10, 2);
            $table->string('type')->index();
            $table->string('employment_type')->nullable();
            $table->string('certificate')->nullable();
            $table->string('specialty')->nullable();
            $table->string('nationality');
            $table->string('blood_group');
            $table->unsignedBigInteger('added_by')->index();
            $table->datetime('created_at')->useCurrent();
            $table->datetime('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staffs');
    }
};
