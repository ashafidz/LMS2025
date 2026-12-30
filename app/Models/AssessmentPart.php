<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AssessmentPart extends Model
{
    use HasFactory;

    protected $fillable = [
        'assessment_id',
        'section',
        'title',
        'position',
        'time_limit_minutes',
        'audio_path',
        'audio_duration_sec',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'time_limit_minutes' => 'integer',
            'audio_duration_sec' => 'integer',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(AssessmentBundle::class, 'assessment_part_bundles', 'part_id', 'bundle_id')
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }
}
