<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\SchoolService;
use Illuminate\Console\Command;

class SeedSettingData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:seed-setting-data {school_id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Seed setting data for a specific school';

    /**
     * Execute the console command.
     */
    public function handle(SchoolService $schoolService)
    {
        $schoolId = (int) $this->argument('school_id');
        $school = School::findOrFail($schoolId);

        $schoolService->copyDefaultSettings($school);

        $this->info("setting inserted successfully for school # $school->id");
    }
}
