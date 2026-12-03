<?php

namespace App\Filament\Resources\WhatsappMessageResource\Pages;

use App\Filament\Resources\WhatsappMessageResource;
use App\Models\WhatsappAuditTrail;
use App\Models\WhatsappMessage;
use App\Services\Ai\WhatsappActionExecutor;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewWhatsappMessage extends ViewRecord
{
    protected static string $resource = WhatsappMessageResource::class;

    public function getTitle(): string
    {
        $sender = trim((string) $this->getRecord()->user?->name) ?: __('backend.wa_unknown_sender');

        return $sender.' — '.__('backend.wa_type_'.$this->getRecord()->type);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label(__('backend.wa_approve_action'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (WhatsappMessage $record): bool => $record->status === 'needs_review' && (bool) Auth::user()->role?->can_write_whatsapp_updates)
                ->requiresConfirmation()
                ->modalDescription(__('backend.wa_approve_confirm'))
                ->form([Textarea::make('notes')->label(__('backend.wa_review_notes'))])
                ->action(function (WhatsappMessage $record, array $data): void {
                    $before = ['status' => $record->status];
                    $record->update(['status' => 'approved', 'processed_at' => $record->processed_at ?? now()]);

                    WhatsappAuditTrail::create([
                        'whatsapp_message_id' => $record->id,
                        'user_id' => Auth::id(),
                        'action' => 'approved',
                        'notes' => $data['notes'] ?? null,
                        'before_state' => $before,
                        'after_state' => ['status' => 'approved'],
                    ]);

                    $this->runPendingAction($record);

                    Notification::make()->title(__('backend.wa_approved_notification'))->success()->send();
                }),

            Action::make('reject')
                ->label(__('backend.wa_reject_action'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (WhatsappMessage $record): bool => $record->status === 'needs_review' && (bool) Auth::user()->role?->can_write_whatsapp_updates)
                ->requiresConfirmation()
                ->modalDescription(__('backend.wa_reject_confirm'))
                ->form([Textarea::make('notes')->label(__('backend.wa_review_notes'))])
                ->action(function (WhatsappMessage $record, array $data): void {
                    $before = ['status' => $record->status];
                    $record->update(['status' => 'rejected', 'processed_at' => $record->processed_at ?? now()]);

                    WhatsappAuditTrail::create([
                        'whatsapp_message_id' => $record->id,
                        'user_id' => Auth::id(),
                        'action' => 'rejected',
                        'notes' => $data['notes'] ?? null,
                        'before_state' => $before,
                        'after_state' => ['status' => 'rejected'],
                    ]);

                    $record->actionLogs()->where('status', 'pending_approval')->update([
                        'status' => 'failed',
                        'result' => ['error' => 'rejected_by_reviewer'],
                        'executed_by' => Auth::id(),
                        'executed_at' => now(),
                    ]);

                    Notification::make()->title(__('backend.wa_rejected_notification'))->success()->send();
                }),
        ];
    }

    /**
     * A pending_approval action (from a sensitive tool call — see
     * WhatsappAssistantService::SENSITIVE_ACTIONS) only ever runs once a human
     * approves the message it belongs to.
     */
    private function runPendingAction(WhatsappMessage $record): void
    {
        $log = $record->actionLogs()->where('status', 'pending_approval')->first();

        if (! $log) {
            return;
        }

        $outcome = app(WhatsappActionExecutor::class)->execute($log->action_key, $record, $log->payload ?? []);

        $log->update([
            'status' => $outcome['ok'] ? 'success' : 'failed',
            'result' => $outcome['result'] ?? (isset($outcome['error']) ? ['error' => $outcome['error']] : null),
            'requires_approval' => false,
            'executed_by' => Auth::id(),
            'executed_at' => now(),
        ]);
    }
}
