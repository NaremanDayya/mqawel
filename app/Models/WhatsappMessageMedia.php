<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class WhatsappMessageMedia extends Model
{
    use HasFactory;

    public const DISK = 'whatsapp';

    protected $fillable = [
        'whatsapp_message_id',
        'type',
        'path',
        'mime_type',
        'size',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }

    /**
     * Files live on a private disk and are only reachable through the authorised
     * whatsapp.media route, never through a public URL.
     */
    public function isStored(): bool
    {
        return Storage::disk(self::DISK)->exists($this->path);
    }

    public function url(): string
    {
        return route('whatsapp.media', $this);
    }
}
