<?php

use App\Database\AcademicYearLocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table) {
            $table->boolean('is_locked')->default(false);
        });
        AcademicYearLocks::install();
    }

    public function down(): void
    {
        AcademicYearLocks::uninstall();
        Schema::table('academic_years', fn (Blueprint $table) => $table->dropColumn('is_locked'));
    }
};
