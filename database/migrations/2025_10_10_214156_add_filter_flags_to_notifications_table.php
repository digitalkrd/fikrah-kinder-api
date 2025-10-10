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
        Schema::table('notifications', function (Blueprint $table) {
            $table->after('academic_context_id', function($table){
                $table->json('filter_flags')->nullable(); 
                // example: {"school": true, "department": false, "subject": false, "class": false, "section": false, "school_class": false}
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn(['filter_flags']);
        });
    }
};
