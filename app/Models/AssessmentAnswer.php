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

    /**
     * Poin efektif yang berlaku: override instructor menimpa nilai otomatis.
     */
    public function effectivePoints(): ?float
    {
        if ($this->override_points !== null) {
            return (float) $this->override_points;
        }

        return $this->points_awarded === null ? null : (float) $this->points_awarded;
    }

    /**
     * Status benar/salah efektif: bila override_points diisi, dianggap benar saat >= max_points (dan max_points > 0).
     */
    public function effectiveIsCorrect(): ?bool
    {
        if ($this->override_points !== null) {
            $max = (float) $this->max_points;

            return $max > 0 && (float) $this->override_points >= $max;
        }

        return $this->is_correct;
    }
}
