<?php

namespace App\Console\Commands;

use App\Enums\StatusEnum;
use App\Jobs\UpdateAcademicYearJob;
use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Console\Command;

class RolloverAcademicYear extends Command
{
    protected $signature = 'academic-year:rollover
        {academic_year_id : Exact ID of the new academic year}
        {--school=4 : School to process}
        {--user= : Staff user ID recorded as the operator}';

    protected $description = 'Manually queue a rollover for one specific school and active academic year';

    public function handle(): int
    {
        $schoolId = filter_var($this->option('school'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $yearId = filter_var($this->argument('academic_year_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $userId = filter_var($this->option('user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $schoolId || ! $yearId || ! $userId) {
            $this->error('Provide positive academic-year, school, and --user IDs.');

            return self::FAILURE;
        }

        $user = User::find($userId);
        if (! $user?->staff?->schools()->where('schools.id', $schoolId)->exists()) {
            $this->error('The staff user is not assigned to the requested school.');

            return self::FAILURE;
        }
        $year = AcademicYear::where('school_id', $schoolId)->find($yearId);
        if (! $year || $year->status_id != StatusEnum::ACTIVE->value) {
            $this->error('The requested year must belong to this school and be activated first.');

            return self::FAILURE;
        }
        if (! AcademicYear::where('school_id', $schoolId)->where('sort', $year->sort - 1)->exists()) {
            $this->error('No previous academic year exists with sort = new year sort - 1.');

            return self::FAILURE;
        }
        if (in_array(config('queue.default'), ['sync', 'null'])) {
            $this->error('Configure an asynchronous queue connection before dispatching the rollover.');

            return self::FAILURE;
        }

        UpdateAcademicYearJob::dispatch($user, $schoolId, $yearId)->onQueue('academic-year-rollover');
        $this->info("Queued school {$schoolId}, year {$yearId} ({$year->title}), sort {$year->sort}.");
        $this->line('Run: php artisan queue:work --queue=academic-year-rollover --tries=1');

        return self::SUCCESS;
    }
}
