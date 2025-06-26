<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class ChangeNotificationKurdishKeySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement("
            UPDATE notifications
            SET
                title = jsonb_set(title::jsonb - 'kr', '{ckb}', title::jsonb->'kr', true)::json,
                body  = jsonb_set(body::jsonb - 'kr', '{ckb}', body::jsonb->'kr', true)::json
            WHERE
                title::jsonb ?? 'kr' OR body::jsonb ?? 'kr';
        ");
    }
}
