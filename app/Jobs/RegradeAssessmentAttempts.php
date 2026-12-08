<?php

namespace App\Jobs;

use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Services\Assessment\AttemptScoreRecalculator;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Job sinkron untuk menilai ulang semua attempt assessment saat instructor menambah kunci isian baru.
 * Memproses attempt per 200 baris (chunkById) melalui AttemptScoreRecalculator.
 */
class RegradeAssessmentAttempts
{
    use Dispatchable;

    public function __construct(
        public int $assessmentId,
        public int $itemId,
    ) {}

    public function handle(): int
    {
        $assessment = Assessment::withTrashed()->find($this->assessmentId);
        $item = AssessmentItem::withTrashed()->find($this->itemId);

        if ($assessment === null || $item === null) {
            return 0;
        }

        return AttemptScoreRecalculator::regradeFillItemForAssessment($assessment, $item);
    }
}
