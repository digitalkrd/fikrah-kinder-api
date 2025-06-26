<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class LanguageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE languages RESTART IDENTITY CASCADE');

        Language::insert([
            ['name' => 'en'],
            ['name' => 'ar'],
            ['name' => 'ckb'],
        ]);
    }
}
