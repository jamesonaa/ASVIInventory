<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One run of the Google Sheet -> MySQL ledger sync.
 */
class SheetSyncRun extends Model
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const TRIGGER_SCHEDULE = 'schedule';
    public const TRIGGER_MANUAL = 'manual';
    public const TRIGGER_CLI = 'cli';

    /** Started by someone opening a stock page when the data was older than a couple of minutes. */
    public const TRIGGER_AUTO = 'auto';

    protected $fillable = [
        'trigger',
        'status',
        'started_at',
        'finished_at',
        'counts',
        'errors',
        'mismatches',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'counts' => 'array',
            'errors' => 'array',
            'mismatches' => 'array',
        ];
    }

    public static function latestSuccessful(): ?self
    {
        return self::query()
            ->where('status', self::STATUS_SUCCESS)
            ->latest('started_at')
            ->first();
    }
}
