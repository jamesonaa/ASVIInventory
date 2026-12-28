<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An earlier version of a job order's BOQ, and why it was replaced. */
class JobOrderRevision extends Model
{
    protected $fillable = ['job_order_id', 'revision', 'reason', 'lines', 'user_id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'revision' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
