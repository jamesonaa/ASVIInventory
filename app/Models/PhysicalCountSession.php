<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhysicalCountSession extends Model
{
    use HasFactory;

    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_PARTIALLY_REVIEWED = 'partially_reviewed';
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'session_number',
        'count_date',
        'category_id',
        'conducted_by',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'count_date' => 'date',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function conductor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by');
    }

    public function counts(): HasMany
    {
        return $this->hasMany(PhysicalCount::class);
    }

    public static function generateNextNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "PC-{$year}-";

        $latest = self::query()
            ->where('session_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('session_number')
            ->value('session_number');

        $next = 1;
        if ($latest && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $latest, $matches)) {
            $next = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
