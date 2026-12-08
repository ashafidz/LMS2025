<?php

namespace App\Models;

use App\Traits\HasHashedRouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Satu stimulus (audio, bacaan, gambar, atau tanpa) dengan item-itemnya, di Bank Soal Assessment.
 */
class AssessmentBundle extends Model
{
    use HasFactory, SoftDeletes;
    use HasHashedRouteKey;

    public const STIMULUS_NONE = 'none';

    public const STIMULUS_AUDIO = 'audio';

    public const STIMULUS_PASSAGE = 'passage';

    public const STIMULUS_IMAGE = 'image';

    public const STIMULUS_AUDIO_IMAGE = 'audio_image';

    public const STIMULUS_PASSAGE_IMAGE = 'passage_image';

    public const STIMULUS_TYPES = [
        self::STIMULUS_NONE,
        self::STIMULUS_AUDIO,
        self::STIMULUS_PASSAGE,
        self::STIMULUS_IMAGE,
        self::STIMULUS_AUDIO_IMAGE,
        self::STIMULUS_PASSAGE_IMAGE,
    ];

    protected $fillable = [
        'topic_id',
        'catalog_key',
        'exam',
        'section',
        'title',
        'instructions',
        'stimulus_type',
        'passage',
        'audio_path',
        'audio_duration_sec',
        'image_path',
        'pool',
        'layout',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'audio_duration_sec' => 'integer',
            'pool' => 'array',
            'layout' => 'array',
            'settings' => 'array',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(QuestionTopic::class, 'topic_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(AssessmentItem::class, 'bundle_id')->orderBy('position');
    }

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(AssessmentPart::class, 'assessment_part_bundles', 'bundle_id', 'part_id')
            ->withPivot('position')
            ->withTimestamps();
    }

    /**
     * Part yang dipakai assessment aktif: assessment belum dihapus dan lesson-nya ada di kursus yang belum dihapus.
     */
    public function activeParts(): BelongsToMany
    {
        return $this->parts()->whereHas('assessment.lesson.module.course');
    }

    /**
     * Bundle terkunci (tidak boleh diubah atau dihapus) selama dipakai assessment aktif.
     */
    public function isLocked(): bool
    {
        if ($this->relationLoaded('activeParts')) {
            return $this->activeParts->isNotEmpty();
        }

        return $this->activeParts()->exists();
    }
}
