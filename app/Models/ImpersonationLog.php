<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu sesi "Masuk sebagai" (impersonation). Semua waktu disimpan UTC.
 */
class ImpersonationLog extends Model
{
    public const REASON_MANUAL = 'manual';

    public const REASON_EXPIRED = 'expired';

    public const REASON_LOGOUT = 'logout';

    protected $fillable = [
        'impersonator_id',
        'impersonated_id',
        'started_at',
        'expires_at',
        'ended_at',
        'end_reason',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public function impersonated(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonated_id');
    }
}
