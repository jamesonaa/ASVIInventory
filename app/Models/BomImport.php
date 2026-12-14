<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BomImport extends Model
{
    protected $fillable = [
        'title', 'subtitle', 'project_id', 'original_name', 'stored_path', 'sheet_name',
        'header_row', 'headers', 'columns', 'preamble', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'columns' => 'array',
            'preamble' => 'array',
            'header_row' => 'integer',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class)->orderBy('position');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
