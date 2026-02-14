<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE settings RESTART IDENTITY CASCADE');

        Setting::insert([
            ['key' => 'clothing_fee', 'value' => 200000],
            ['key' => 'first_semester_food_fee', 'value' => 150000],
            ['key' => 'second_semester_food_fee', 'value' => 120000],
            ['key' => 'book_fee', 'value' => 100000],
            ['key' => 'student_identity_fee', 'value' => 10000],
            ['key' => 'government_discount_percentage', 'value' => 15],
            ['key' => 'zindany_syase_discount_percentage', 'value' => 25],
            ['key' => 'shahidana_discount_percentage', 'value' => 20],
            ['key' => 'social_security_percentage', 'value' => 5],
            ['key' => 'diploma_per_hour_price', 'value' => 50000],
            ['key' => 'bachelor_per_hour_price', 'value' => 70000],
            ['key' => 'master_per_hour_price', 'value' => 100000],
            ['key' => 'phd_per_hour_price', 'value' => 150000],
            ['key' => 'leave_request_balance', 'value' => 7],
            ['key' => 'is_student_feedback_enabled', 'value' => 0],
        ]);
    }
}
