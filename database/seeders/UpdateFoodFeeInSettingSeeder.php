<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class UpdateFoodFeeInSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Step 1: Update existing key
        DB::table('settings')
            ->where('key', 'food_fee')
            ->update(['key' => 'first_semester_food_fee']);

        // Step 2: Get all school_ids from settings table
        $schoolIds = DB::table('settings')
            ->distinct()
            ->pluck('school_id');

        // Step 3: Insert second semester food fee for each school
        foreach ($schoolIds as $schoolId) {
            $exists = DB::table('settings')
                ->where('school_id', $schoolId)
                ->where('key', 'second_semester_food_fee')
                ->exists();

            if (! $exists) {
                DB::table('settings')->insert([
                    'school_id' => $schoolId,
                    'key'       => 'second_semester_food_fee',
                    'value'     => 120000,
                    'created_at'=> now(),
                    'updated_at'=> now(),
                ]);
            }
        }
    }
}
