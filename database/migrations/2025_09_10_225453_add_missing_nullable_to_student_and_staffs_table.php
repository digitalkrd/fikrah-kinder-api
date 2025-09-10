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
        Schema::table('students', function (Blueprint $table) {
            $table->string('record_page_number')->nullable()->change();
            $table->unsignedBigInteger('religion_id')->nullable()->change();
            $table->string('blood_group')->nullable()->change();
            $table->string('birth_place')->nullable()->change();
            $table->string('nationality')->nullable()->change();
            $table->date('birth_date')->nullable()->change();
            $table->string('birth_place')->nullable()->change();
        });

        Schema::table('staffs', function (Blueprint $table) {
            $table->string('marital_status')->nullable()->change();
            $table->string('blood_group')->nullable()->change();
            $table->string('nationality')->nullable()->change();
            $table->date('start_date')->nullable()->change();
            $table->date('birth_date')->nullable()->change();
            $table->string('address')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('record_page_number')->nullable(false)->change();
            $table->unsignedBigInteger('religion_id')->index()->nullable(false)->change();
            $table->string('blood_group')->nullable(false)->change();
            $table->string('birth_place')->nullable(false)->change();
            $table->string('nationality')->nullable(false)->change();
            $table->date('birth_date')->nullable(false)->change();
        });

        Schema::table('staffs', function (Blueprint $table) {
            $table->string('marital_status')->nullable(false)->change();
            $table->string('blood_group')->nullable(false)->change();
            $table->string('nationality')->nullable(false)->change();
            $table->date('start_date')->nullable(false)->change();
            $table->date('birth_date')->nullable(false)->change();
            $table->string('address')->nullable(false)->change();
        });
    }
};
