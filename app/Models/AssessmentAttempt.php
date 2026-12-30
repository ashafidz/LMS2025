<?php

namespace App\Models;

use App\Traits\HasHashedRouteKey;
use App\Traits\HasLocalDates;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentAttempt extends Model
{
    use HasFactory;
    use HasHashedRouteKey;
    use HasLocalDates;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const SUBMITTED_BY_STUDENT = 'student';

    public const SUBMITTED_BY_TIMER = 'timer';

    public const SUBMITTED_BY_SYSTEM = 'system';

    public const WRITING_NONE = 'none';

    public const WRITING_PENDING = 'pending';

    public const WRITING_AI_DONE = 'ai_done';

    public const WRITING_REVIEWED = 'reviewed';

    public const WRITING_FAILED = 'failed';

    protected $fillable = [
        'assessment_id',
        'student_id',
        'status',
        'started_at',
        'submitted_at',
        'submitted_by',
        'current_part_id',
        'part_deadlines',
        'locked_part_ids',
        'raw_scores',
        'estimated',
        'total_points',
        'max_points',
        'writing_status',
        'tab_violations',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'part_deadlines' => 'array',
            'locked_part_ids' => 'array',
            'raw_scores' => 'array',
            'estimated' => 'array',
            'total_points' => 'decimal:2',
            'max_points' => 'decimal:2',
            'tab_violations' => 'integer',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function currentPart(): BelongsTo
    {
        return $this->belongsTo(AssessmentPart::class, 'current_part_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AssessmentAnswer::class, 'attempt_id');
    }

    public function audioPlays(): HasMany
    {
        return $this->hasMany(AssessmentAudioPlay::class, 'attempt_id');
    }

    public function partAudioPlays(): HasMany
    {
        return $this->hasMany(AssessmentPartAudioPlay::class, 'attempt_id');
    }
}
