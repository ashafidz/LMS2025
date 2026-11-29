<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kali putar audio bundle dalam satu attempt (audio hanya boleh diputar sekali).
 */
class AssessmentAudioPlay extends Model
{
    use HasFactory;

    protected $fillable = [
        'attempt_id',
        'bundle_id',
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

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(AssessmentBundle::class, 'bundle_id')->withTrashed();
    }
}
