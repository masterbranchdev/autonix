<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Webhook verificado, guardado antes de procesarse. */
class WebhookEvent extends Model
{
    public const PENDING = 'pending';

    public const PROCESSED = 'processed';

    public const FAILED = 'failed';

    /** El sweeper se rinde después de estos intentos. */
    public const MAX_ATTEMPTS = 6;

    protected $fillable = ['hash', 'payload', 'status', 'attempts', 'last_error', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
