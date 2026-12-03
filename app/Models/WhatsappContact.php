<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'phone_number',
        'user_id',
        'company_id',
        'shared_user_ids',
        'is_linked',
        'first_seen_at',
    ];

    protected $casts = [
        'is_linked' => 'boolean',
        'first_seen_at' => 'datetime',
        'shared_user_ids' => 'array',
    ];

    public function isShared(): bool
    {
        return count($this->shared_user_ids ?? []) > 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }
}
