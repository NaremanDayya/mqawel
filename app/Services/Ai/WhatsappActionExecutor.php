<?php

namespace App\Services\Ai;

use App\Models\File;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Notifications\WhatsappUpdateNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Executes the 5 operational actions the WhatsApp assistant may take (SOW section 9,
 * capped at 5). Each of these maps to an existing Mqawel+ capability rather than new
 * business logic — see WhatsappActionLog::ACTIONS for the catalog.
 *
 * Sensitive actions (financial, or changing a project's formal status) are never
 * executed here — the caller (WhatsappIntegrationController) only invokes this for
 * actions it has already decided are safe to auto-run; sensitive ones are logged
 * pending_approval and executed later, on human approval, via execute().
 */
class WhatsappActionExecutor
{
    /**
     * @param  array<string, mixed>  $params
     * @param  array{content: string, extension: string}|null  $externalImage  A photo that arrived from the platform
     *                                                                         (downloaded from its signed link) instead of
     *                                                                         being stored with a local WhatsApp message.
     * @return array{ok: bool, error?: string, result?: array<string, mixed>}
     */
    public function execute(string $actionKey, WhatsappMessage $message, array $params, ?array $externalImage = null): array
    {
        return match ($actionKey) {
            'update_progress' => $this->updateProgress($message, $params),
            'update_status' => $this->updateStatus($message, $params),
            'log_expense' => $this->logExpense($message, $params),
            'notify_project_manager' => $this->notifyProjectManager($message, $params),
            'attach_file' => $this->attachFile($message, $externalImage),
            default => ['ok' => false, 'error' => 'unknown_action'],
        };
    }

    private function updateProgress(WhatsappMessage $message, array $params): array
    {
        $project = $this->requireProject($message);

        if (! $project) {
            return ['ok' => false, 'error' => 'no_project'];
        }

        $percentage = (int) ($params['percentage'] ?? -1);

        if ($percentage < 0 || $percentage > 100) {
            return ['ok' => false, 'error' => 'invalid_percentage'];
        }

        $before = $project->completion_percentage;
        $project->update(['completion_percentage' => $percentage]);

        return ['ok' => true, 'result' => ['project_id' => $project->id, 'before' => $before, 'after' => $percentage]];
    }

    private function updateStatus(WhatsappMessage $message, array $params): array
    {
        $project = $this->requireProject($message);

        if (! $project) {
            return ['ok' => false, 'error' => 'no_project'];
        }

        $status = (string) ($params['status'] ?? '');

        if (! in_array($status, ['pending', 'processing', 'completed', 'cancelled'], true)) {
            return ['ok' => false, 'error' => 'invalid_status'];
        }

        $before = $project->status;
        $project->update(['status' => $status]);

        return ['ok' => true, 'result' => ['project_id' => $project->id, 'before' => $before, 'after' => $status]];
    }

    private function logExpense(WhatsappMessage $message, array $params): array
    {
        $project = $this->requireProject($message);

        if (! $project) {
            return ['ok' => false, 'error' => 'no_project'];
        }

        $amount = (float) ($params['amount'] ?? 0);
        $title = trim((string) ($params['title'] ?? ''));

        if ($amount <= 0 || $title === '') {
            return ['ok' => false, 'error' => 'invalid_expense'];
        }

        $expense = ProjectExpense::create([
            'company_id' => $message->company_id,
            'project_id' => $project->id,
            'title' => $title,
            'description' => __('backend.wa_expense_source_note'),
            'amount' => $amount,
            'currency' => $params['currency'] ?? null,
            'date' => $message->received_at?->toDateString() ?? now()->toDateString(),
            'created_by' => $message->user_id,
        ]);

        return ['ok' => true, 'result' => ['expense_id' => $expense->id, 'amount' => $amount]];
    }

    private function notifyProjectManager(WhatsappMessage $message, array $params): array
    {
        $project = $this->requireProject($message);
        $note = trim((string) ($params['note'] ?? '')) ?: __('backend.wa_notification_default_note');

        $recipients = collect();

        if ($project?->created_by) {
            $recipients->push(User::find($project->created_by));
        }

        if ($recipients->isEmpty() && $message->company_id) {
            $recipients = User::where('company_id', $message->company_id)->where('is_admin', true)->get();
        }

        $recipients = $recipients->filter();

        if ($recipients->isEmpty()) {
            return ['ok' => false, 'error' => 'no_recipient'];
        }

        foreach ($recipients as $recipient) {
            $recipient->notify(new WhatsappUpdateNotification($message, $note));
        }

        return ['ok' => true, 'result' => ['notified_user_ids' => $recipients->pluck('id')->all()]];
    }

    /**
     * @param  array{content: string, extension: string}|null  $externalImage
     */
    private function attachFile(WhatsappMessage $message, ?array $externalImage = null): array
    {
        $project = $this->requireProject($message);
        $media = $externalImage ? null : $message->media()->where('type', 'image')->first();

        if (! $project || (! $media && ! $externalImage)) {
            return ['ok' => false, 'error' => $project ? 'no_image' : 'no_project'];
        }

        if ($externalImage) {
            $contents = $externalImage['content'];
            $extension = $externalImage['extension'];
        } else {
            $sourceDisk = Storage::disk(\App\Models\WhatsappMessageMedia::DISK);

            if (! $sourceDisk->exists($media->path)) {
                return ['ok' => false, 'error' => 'file_missing'];
            }

            $contents = $sourceDisk->get($media->path);
            $extension = pathinfo($media->path, PATHINFO_EXTENSION) ?: 'jpg';
        }

        $publicPath = 'form-attachments/whatsapp-'.($message->id ?? 'platform').'-'.Str::uuid().'.'.$extension;
        Storage::disk('public')->put($publicPath, $contents);

        $file = File::create([
            'company_id' => $message->company_id,
            'parent_table' => 'projects',
            'parent_id' => $project->id,
            'name' => __('backend.wa_attached_file_name', ['date' => $message->received_at?->format('Y-m-d') ?? now()->format('Y-m-d')]),
            'file' => $publicPath,
            'category' => 'general',
            'is_active' => true,
            'created_by' => $message->user_id,
        ]);

        return ['ok' => true, 'result' => ['file_id' => $file->id]];
    }

    private function requireProject(WhatsappMessage $message): ?Project
    {
        return $message->project_id ? Project::find($message->project_id) : null;
    }
}
