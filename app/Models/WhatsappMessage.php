<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'wa_message_id',
        'whatsapp_contact_id',
        'user_id',
        'company_id',
        'project_id',
        'type',
        'original_text',
        'transcript_text',
        'translated_text',
        'language_detected',
        'classification',
        'extracted_fields',
        'confidence_score',
        'status',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'extracted_fields' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public const CLASSIFICATIONS = [
        'update' => 'تحديث',
        'warning' => 'تحذير',
        'action_required' => 'إجراء مطلوب',
        'inquiry' => 'استفسار',
        'complaint' => 'شكوى',
        'note' => 'ملاحظة',
        'report' => 'بلاغ',
    ];

    public const STATUSES = [
        'received' => 'مستلمة',
        'processing' => 'قيد المعالجة',
        'needs_review' => 'بانتظار المراجعة',
        'approved' => 'معتمدة',
        'edited' => 'معدّلة',
        'rejected' => 'مرفوضة',
        'completed' => 'مكتملة',
        'failed' => 'فشلت',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsappContact::class, 'whatsapp_contact_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(WhatsappMessageMedia::class);
    }

    public function confidenceFactors(): HasMany
    {
        return $this->hasMany(WhatsappConfidenceFactor::class);
    }

    public function actionLogs(): HasMany
    {
        return $this->hasMany(WhatsappActionLog::class);
    }

    public function auditTrail(): HasMany
    {
        return $this->hasMany(WhatsappAuditTrail::class);
    }
}
