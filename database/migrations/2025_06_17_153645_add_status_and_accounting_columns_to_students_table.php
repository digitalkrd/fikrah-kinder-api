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
           $table->after('uniform_size', function ($table){
                $table->boolean('has_clothing')->default(0);
                $table->boolean('has_student_identity')->default(0);
                $table->boolean('has_food')->default(0);
                $table->boolean('has_book')->default(0);
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
             $table->dropColumn([
                'status_id',
                'has_clothing',
                'has_student_identity',
                'has_food',
                'has_book',
            ]);
        });
    }
};
