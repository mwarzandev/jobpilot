<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resume extends Model
{
    protected $fillable = ['user_id', 'file_name', 'file_path', 'parsed', 'is_active'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['parsed' => 'array', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
