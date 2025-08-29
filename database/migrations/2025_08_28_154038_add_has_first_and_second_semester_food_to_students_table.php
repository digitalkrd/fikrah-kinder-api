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
            $table->after('has_clothing', function($table){
                $table->boolean('has_frist_semester_food')->default(0);
                $table->boolean('has_second_semester_food')->default(0);
            });
           
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['has_frist_semester_food', 'has_second_semester_food']);
        });
    }
};
