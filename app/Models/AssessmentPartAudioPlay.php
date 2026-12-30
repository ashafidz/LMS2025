<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kali putar audio bersama pada level part dalam satu attempt ujian.
 */
class AssessmentPartAudioPlay extends Model
{
    use HasFactory;

    protected $fillable = [
        'attempt_id',
        'part_id',
        'started_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'attempt_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(AssessmentPart::class, 'part_id');
    }
}
