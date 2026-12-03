<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappConfidenceFactor extends Model
{
    use HasFactory;

    protected $fillable = [
        'whatsapp_message_id',
        'factor_name',
        'factor_score',
        'weight',
        'notes',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }
}
