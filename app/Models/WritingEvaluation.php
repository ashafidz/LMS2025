<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WritingEvaluation extends Model
{
    use HasFactory;

    public const SOURCE_RULE = 'rule';

    public const SOURCE_AI = 'ai';

    public const SOURCE_INSTRUCTOR = 'instructor';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'answer_id',
        'source',
        'status',
        'provider',
        'model',
        'rubric_version',
        'prompt_version',
        'criteria',
        'task_score',
        'feedback',
        'corrections',
        'word_count',
        'tries',
        'error',
        'raw_response',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'task_score' => 'decimal:1',
            'corrections' => 'array',
            'word_count' => 'integer',
            'tries' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(AssessmentAnswer::class, 'answer_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
