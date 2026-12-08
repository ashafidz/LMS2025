<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentAnswer extends Model
{
    use HasFactory;

    protected $fillable = [
        'attempt_id',
        'item_id',
        'response',
        'points_awarded',
        'max_points',
        'is_correct',
        'override_points',
        'override_by',
        'override_note',
    ];

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'points_awarded' => 'decimal:2',
            'max_points' => 'decimal:2',
            'is_correct' => 'boolean',
            'override_points' => 'decimal:2',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'attempt_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'item_id')->withTrashed();
    }

    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'override_by');
    }

    public function writingEvaluations(): HasMany
    {
        return $this->hasMany(WritingEvaluation::class, 'answer_id');
    }
}
