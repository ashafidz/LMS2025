<?php

namespace App\Models;

use App\Traits\HasHashedRouteKey;
use App\Traits\HasLocalDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuestionTopic extends Model
{
    use HasFactory, SoftDeletes;
    use HasHashedRouteKey;
    use HasLocalDates;

    /** Bank Soal Kuis */
    public const BANK_QUIZ = 'quiz';

    /** Bank Soal Assessment */
    public const BANK_ASSESSMENT = 'assessment';

    protected $fillable = [
        'instructor_id',
        'name',
        'description',
        'available_for_all_courses', // Tambahkan ini
        'bank',
    ];

    protected $casts = [
        'instructor_id' => 'integer',
        'available_for_all_courses' => 'boolean', // Tambahkan ini
    ];

    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function scopeQuizBank(Builder $query): Builder
    {
        return $query->where('bank', self::BANK_QUIZ);
    }

    public function scopeAssessmentBank(Builder $query): Builder
    {
        return $query->where('bank', self::BANK_ASSESSMENT);
    }

    public function isQuizBank(): bool
    {
        // Baris baru yang belum di-refresh belum membawa default kolom; null berarti quiz
        return ($this->bank ?? self::BANK_QUIZ) === self::BANK_QUIZ;
    }

    public function isAssessmentBank(): bool
    {
        return $this->bank === self::BANK_ASSESSMENT;
    }

    public function bundles()
    {
        return $this->hasMany(AssessmentBundle::class, 'topic_id');
    }

    public function questions()
    {
        return $this->hasMany(Question::class, 'topic_id');
    }

    /**
     * Mendapatkan semua kursus yang terhubung dengan topik ini.
     */
    public function courses()
    {
        return $this->belongsToMany(Course::class, 'course_question_topic');
    }
}
