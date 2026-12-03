<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappActionLog extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_actions_log';

    protected $fillable = [
        'whatsapp_message_id',
        'action_key',
        'action_name',
        'payload',
        'result',
        'status',
        'requires_approval',
        'executed_by',
        'executed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'result' => 'array',
        'requires_approval' => 'boolean',
        'executed_at' => 'datetime',
    ];

    /**
     * The 5 operational actions the WhatsApp assistant may execute,
     * each mapped to an existing Mqawel+ capability (Section 9 of the SOW caps this at 5).
     */
    public const ACTIONS = [
        'update_progress' => 'تحديث نسبة إنجاز المشروع',
        'update_status' => 'تحديث حالة المشروع',
        'log_expense' => 'تسجيل مصروف على المشروع',
        'notify_project_manager' => 'إشعار مسؤول المشروع',
        'attach_file' => 'إرفاق ملف بالمشروع',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
