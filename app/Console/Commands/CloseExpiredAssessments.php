<?php

namespace App\Console\Commands;

use App\Models\AssessmentAttempt;
use App\Services\Assessment\AttemptService;
use Illuminate\Console\Command;

class CloseExpiredAssessments extends Command
{
    protected $signature = 'assessments:close-expired';

    protected $description = 'Kirim attempt Assessment yang waktunya habis (part terakhir lewat deadline)';

    public function handle(): int
    {
        $closed = 0;

        // chunkById: loop mengubah status yang dipakai di WHERE (lihat tasks/lessons.md).
        AssessmentAttempt::query()
            ->where('status', AssessmentAttempt::STATUS_IN_PROGRESS)
            ->whereNotNull('part_deadlines')
            ->whereHas('assessment')
            ->with('assessment.parts')
            ->chunkById(100, function ($attempts) use (&$closed) {
                foreach ($attempts as $attempt) {
                    if (! AttemptService::isExpired($attempt)) {
                        continue;
                    }

                    [, $graded] = AttemptService::submit($attempt, AssessmentAttempt::SUBMITTED_BY_TIMER);
                    $closed += $graded ? 1 : 0;
                }
            });

        $this->info("Attempt ditutup: {$closed}");

        return self::SUCCESS;
    }
}
