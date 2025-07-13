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
        Schema::table('subjects', function (Blueprint $table) {
            $table->after('credit', function ($table) {
                $table->integer('on_campus')->nullable();
                $table->integer('off_campus')->nullable();
                $table->integer('theory')->nullable();
                $table->integer('practical')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn([
                'on_campus',
                'off_campus',
                'theory',
                'practical',
            ]);
        });
    }
};
