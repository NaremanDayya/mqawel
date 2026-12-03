<?php

namespace App\Notifications;

use App\Models\WhatsappMessage;
use Illuminate\Notifications\Notification;

class WhatsappUpdateNotification extends Notification
{
    public function __construct(protected WhatsappMessage $message, protected string $note) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('backend.wa_notification_title', ['project' => $this->message->project?->name ?? '—']),
            'body' => $this->note,
            'whatsapp_message_id' => $this->message->id,
            'sender' => trim((string) $this->message->user?->name),
        ];
    }
}
