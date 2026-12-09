<?php

namespace App\Models;

use App\Traits\HasHashedRouteKey;
use App\Traits\HasLocalDates;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lesson Assessment (IELTS/TOEFL/TOEIC). Lessonable seperti Quiz.
 */
class Assessment extends Model
{
    use HasFactory, SoftDeletes;
    use HasHashedRouteKey;
    use HasLocalDates;

    public const KIND_PRACTICE = 'practice';

    public const KIND_EXAM = 'exam';

    public const KIND_PLACEMENT = 'placement';

    public const KINDS = [self::KIND_PRACTICE, self::KIND_EXAM, self::KIND_PLACEMENT];

    public const KIND_LABELS = [self::KIND_PRACTICE => 'Latihan', self::KIND_EXAM => 'Ujian', self::KIND_PLACEMENT => 'Tes Awal'];

    public const WRITING_IMMEDIATE = 'immediate';

    public const WRITING_AFTER_REVIEW = 'after_review';

    public const WRITING_VISIBILITIES = [self::WRITING_IMMEDIATE, self::WRITING_AFTER_REVIEW];

    public const PLACEMENT_MIN_MINUTES = 20;

    public const PLACEMENT_MAX_MINUTES = 30;

    protected $fillable = [
        'title',
        'description',
        'profile_key',
        'kind',
        'writing_visibility',
        'max_attempts',
        'available_from',
        'available_to',
        'reveal_answers',
        'tab_detection',
        'conversion',
    ];

    protected function casts(): array
    {
        return [
            'max_attempts' => 'integer',
            'available_from' => 'datetime',
            'available_to' => 'datetime',
            'reveal_answers' => 'boolean',
            'tab_detection' => 'boolean',
            'conversion' => 'array',
        ];
    }

    /**
     * Bawaan tampil hasil Writing per jenis: exam menunggu koreksi, practice/placement langsung.
     */
    public static function defaultWritingVisibility(string $kind): string
    {
        return $kind === self::KIND_EXAM ? self::WRITING_AFTER_REVIEW : self::WRITING_IMMEDIATE;
    }

    public function lesson(): MorphOne
    {
        return $this->morphOne(Lesson::class, 'lessonable');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(AssessmentPart::class)->orderBy('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function isPlacement(): bool
    {
        return $this->kind === self::KIND_PLACEMENT;
    }

    /**
     * Peringatan non-blokir bila Tes Awal memiliki total menit part di luar 20-30 menit.
     */
    public function placementDurationWarning(): ?string
    {
        if (! $this->isPlacement()) {
            return null;
        }

        $total = $this->relationLoaded('parts')
            ? (int) $this->parts->sum(fn (AssessmentPart $p) => (int) ($p->time_limit_minutes ?? 0))
            : (int) $this->parts()->sum('time_limit_minutes');

        if ($total >= self::PLACEMENT_MIN_MINUTES && $total <= self::PLACEMENT_MAX_MINUTES) {
            return null;
        }

        return "Total durasi Tes Awal saat ini {$total} menit (disarankan "
            .self::PLACEMENT_MIN_MINUTES.'-'.self::PLACEMENT_MAX_MINUTES
            .' menit). Perubahan tetap disimpan; Anda dapat menyesuaikan menit tiap part di Kelola Soal.';
    }
}
