<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MaterialRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PARTIALLY_ISSUED = 'partially_issued';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const OPEN_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_PARTIALLY_ISSUED,
    ];

    public const FINISHED_STATUSES = [
        self::STATUS_ISSUED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    public static function generateNextNumber(): string
    {
        $datePart = now()->format('Ymd');

        do {
            $candidate = 'MR-'.$datePart.'-'.Str::upper(Str::random(6));
        } while (self::query()->where('request_number', $candidate)->exists());

        return $candidate;
    }

    protected $fillable = [
        'request_number',
        'project_id',
        'requested_by',
        'approved_by',
        'crew_lead_id',
        'rejected_by',
        'project_site',
        'status',
        'needed_date',
        'notes',
        'approved_at',
        'auto_approved',
        'rejected_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'needed_date' => 'date',
            'approved_at' => 'datetime',
            'auto_approved' => 'boolean',
            'rejected_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function crewLead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'crew_lead_id');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialRequestItem::class);
    }

    public function deliveryReceipts(): HasMany
    {
        return $this->hasMany(DeliveryReceipt::class);
    }
}
