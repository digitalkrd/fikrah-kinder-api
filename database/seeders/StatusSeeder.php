<?php

namespace Database\Seeders;

use App\Models\Status;
use App\Enums\StatusEnum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class StatusSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE statuses RESTART IDENTITY CASCADE');

        foreach (StatusEnum::cases() as $status) {
            Status::create([
                'name' => strtolower($status->name),
            ]);
        }
    }
}
