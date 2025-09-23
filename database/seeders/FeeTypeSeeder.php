<?php

namespace Database\Seeders;

use App\Models\FeeType;
use App\Enums\FeeTypeEnum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class FeeTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE fee_types RESTART IDENTITY CASCADE');

        foreach (FeeTypeEnum::cases() as $enum) {
            FeeType::create([
                'name' => FeeTypeEnum::labelByValue($enum->value),
                'school_id' => null,
                'added_by' => 1
            ]);
        }
    }
}
