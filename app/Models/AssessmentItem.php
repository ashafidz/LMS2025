<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AssessmentItem extends Model
{
    use HasFactory, SoftDeletes;

    public const MECHANISM_FILL = 'fill';

    public const MECHANISM_CHOICE = 'choice';

    public const MECHANISM_MULTI_PICK = 'multi_pick';

    public const MECHANISM_MATCH = 'match';

    public const MECHANISM_LETTERS = 'letters';

    public const MECHANISM_ORDER = 'order';

    public const MECHANISM_WRITING = 'writing';

    public const MECHANISMS = [
        self::MECHANISM_FILL,
        self::MECHANISM_CHOICE,
        self::MECHANISM_MULTI_PICK,
        self::MECHANISM_MATCH,
        self::MECHANISM_LETTERS,
        self::MECHANISM_ORDER,
        self::MECHANISM_WRITING,
    ];

    protected $fillable = [
        'bundle_id',
        'position',
        'mechanism',
        'prompt',
        'options',
        'answer',
        'points',
        'explanation',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'answer' => 'array',
            'points' => 'decimal:2',
        ];
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(AssessmentBundle::class, 'bundle_id');
    }
}
