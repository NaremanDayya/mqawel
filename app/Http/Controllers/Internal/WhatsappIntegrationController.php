<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsappConfidenceFactor;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Models\WhatsappMessageMedia;
use App\Services\Ai\AiRequestException;
use App\Services\Ai\WhatsappAssistantService;
use App\Services\PhoneNumberMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Internal service-to-service API consumed by the WhatsApp FastAPI microservice.
 * Authenticated via the `internal.token` middleware (X-Internal-Token header), not user sessions/Sanctum.
 *
 * This controller owns the contract between the two services.
 */
class WhatsappIntegrationController extends Controller
{
    /**
     * Resolve a WhatsApp phone number to its linked user/company/projects.
     *
     * Request:  { "phone_number": "966501112233" }
     *
     * Response: {
     *   "data": {
     *     "contact_id": 12,
     *     "is_linked": true,
     *     "is_shared": false,
     *     "user": {"id": 5, "name": "...", "company_id": 3} | null,
     *     "company": {"id": 3, "name": "..."} | null,
     *     "projects": [{"id": 1, "name": "...", "number": "..."}],
     *     "shared_users": [{"id": 5, "name": "...", "projects": [...]}]
     *   }
     * }
     *
     * A phone number seen for the first time is auto-created as an unlinked
     * contact (surfaces in the dashboard's "unknown numbers" list) rather than erroring.
     *
     * A contact with 2+ shared_user_ids (SOW section 5, "الأرقام المشتركة" — one number
     * used by several people) has no single `user`; instead `shared_users` lists every
     * candidate with their own projects, and the caller asks a simple "who is this?"
     * question rather than guessing which of them sent the message.
     */
    public function resolveContact(Request $request)
    {
        $data = $request->validate([
            'phone_number' => ['required', 'string'],
        ]);

        $contact = $this->resolveOrCreateContact($data['phone_number']);
        $contact->loadMissing('user.company', 'user.projects.project', 'company');

        if ($contact->isShared()) {
            $sharedUsers = User::whereIn('id', $contact->shared_user_ids)->with('projects.project')->get();

            return response()->json(['data' => [
                'contact_id' => $contact->id,
                'is_linked' => $contact->is_linked,
                'is_shared' => true,
                'user' => null,
                'company' => $contact->company ? ['id' => $contact->company->id, 'name' => $contact->company->name] : null,
                'projects' => [],
                'shared_users' => $sharedUsers->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'projects' => $u->projects->map(fn ($pu) => [
                        'id' => $pu->project->id,
                        'name' => $pu->project->name,
                        'number' => $pu->project->number,
                    ])->values(),
                ])->values(),
            ]]);
        }

        $user = $contact->user;

        return response()->json(['data' => [
            'contact_id' => $contact->id,
            'is_linked' => $contact->is_linked,
            'is_shared' => false,
            'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'company_id' => $user->company_id] : null,
            'company' => $user?->company ? ['id' => $user->company->id, 'name' => $user->company->name] : null,
            'projects' => $user
                ? $user->projects->map(fn ($pu) => [
                    'id' => $pu->project->id,
                    'name' => $pu->project->name,
                    'number' => $pu->project->number,
                ])->values()
                : [],
            'shared_users' => [],
        ]]);
    }

    /**
     * Store a freshly-received WhatsApp message (called immediately on receipt,
     * before AI processing, so nothing is lost if processing later fails).
     *
     * Request: {
     *   "wa_message_id": "wamid.XXXX",
     *   "phone_number": "966501112233",
     *   "type": "text|voice|image",
     *   "original_text": "..." (nullable),
     *   "received_at": "2026-09-14T10:00:00Z" (nullable, defaults to now)
     * }
     *
     * Response 201: { "data": {"id": 45, "status": "received"} }
     *
     * Attachments are sent separately through uploadMedia() once the message exists.
     *
     * Idempotent: re-sending a wa_message_id that is already stored (a queue retry)
     * returns the existing row with 200 instead of failing on the unique constraint.
     */
    public function storeMessage(Request $request)
    {
        $data = $request->validate([
            'wa_message_id' => ['required', 'string'],
            'phone_number' => ['required', 'string'],
            'type' => ['required', 'string', 'in:text,voice,image'],
            'original_text' => ['nullable', 'string'],
            'received_at' => ['nullable', 'date'],
        ]);

        $existing = WhatsappMessage::where('wa_message_id', $data['wa_message_id'])->first();

        if ($existing) {
            return response()->json(['data' => ['id' => $existing->id, 'status' => $existing->status]]);
        }

        $message = DB::transaction(function () use ($data) {
            $contact = $this->resolveOrCreateContact($data['phone_number']);
            $user = $contact->user;

            return WhatsappMessage::create([
                'wa_message_id' => $data['wa_message_id'],
                'whatsapp_contact_id' => $contact->id,
                'user_id' => $user?->id,
                // contact->company_id (not $user?->company_id): for a shared-number contact
                // there's no single user yet, but the company is still known from the link.
                'company_id' => $contact->company_id,
                'type' => $data['type'],
                'original_text' => $data['original_text'] ?? null,
                'status' => 'received',
                'received_at' => $data['received_at'] ?? now(),
            ]);
        });

        return response()->json(['data' => ['id' => $message->id, 'status' => $message->status]], 201);
    }

    /**
     * Receive the actual file (image / voice note) for an already-stored message.
     *
     * Multipart request: wa_message_id, type (audio|image), mime_type (nullable), file.
     * The file is written to the private "whatsapp" disk and referenced by the media row;
     * it is only ever served back through the authorised whatsapp.media route.
     *
     * Idempotent: one media row per (message, type). A retry replaces the file instead
     * of piling up copies.
     *
     * Response: { "data": {"id": 7, "size": 95372} }
     */
    public function uploadMedia(Request $request)
    {
        $data = $request->validate([
            'wa_message_id' => ['required', 'string', 'exists:whatsapp_messages,wa_message_id'],
            'type' => ['required', 'string', 'in:audio,image'],
            'mime_type' => ['nullable', 'string', 'max:100'],
            'file' => ['required', 'file', 'max:25600'],
        ]);

        $file = $request->file('file');
        $detected = (string) $file->getMimeType();
        $prefix = $data['type'] === 'image' ? 'image/' : 'audio/';

        if (! str_starts_with($detected, $prefix) && ! ($data['type'] === 'audio' && $detected === 'application/ogg')) {
            return response()->json(['message' => "File content ({$detected}) does not match type {$data['type']}."], 422);
        }

        $message = WhatsappMessage::where('wa_message_id', $data['wa_message_id'])->firstOrFail();
        $mime = $data['mime_type'] ?: $detected;
        $extension = $this->extensionFor($mime, $file->guessExtension());
        $directory = ($message->company_id ?: 'unlinked').'/'.$message->id;
        $disk = Storage::disk(WhatsappMessageMedia::DISK);

        $path = $disk->putFileAs($directory, $file, Str::uuid().'.'.$extension);

        $media = WhatsappMessageMedia::where('whatsapp_message_id', $message->id)->where('type', $data['type'])->first();

        if ($media && $media->path !== $path && $disk->exists($media->path)) {
            $disk->delete($media->path);
        }

        $media = WhatsappMessageMedia::updateOrCreate(
            ['whatsapp_message_id' => $message->id, 'type' => $data['type']],
            ['path' => $path, 'mime_type' => $mime, 'size' => $file->getSize()],
        );

        return response()->json(['data' => ['id' => $media->id, 'size' => $media->size]]);
    }

    /**
     * Update a message after AI processing or a review decision.
     * All fields are optional — only send what changed.
     */
    public function updateMessage(Request $request, WhatsappMessage $message)
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'exists:users,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'transcript_text' => ['nullable', 'string'],
            'translated_text' => ['nullable', 'string'],
            'language_detected' => ['nullable', 'string', 'max:10'],
            'classification' => ['nullable', 'string', 'in:'.implode(',', array_keys(WhatsappMessage::CLASSIFICATIONS))],
            'extracted_fields' => ['nullable', 'array'],
            'confidence_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(WhatsappMessage::STATUSES))],
            'processed_at' => ['nullable', 'date'],
        ]);

        $message->update($data);

        return response()->json(['data' => $message->fresh()]);
    }

    /**
     * Run the message through the WhatsApp assistant: classify, extract fields,
     * score confidence, and — when warranted and safe — execute one of the 5
     * approved actions. Low confidence or a sensitive action (changes project
     * status, or money) routes the message to human review instead (SOW section 7 & 9).
     *
     * Request: {
     *   "whatsapp_message_id": 45,
     *   "company_id": 3, "project_id": 1 (nullable), "user_id": 5 (nullable),
     *   "text": "..."
     * }
     *
     * Response: {
     *   "data": {
     *     "classification": "update",
     *     "extracted_fields": {...},
     *     "confidence_score": 92,
     *     "needs_review": false,
     *     "reply_text": "تم تسجيل التحديث ✅" | null,
     *     "action": {"action_key": "update_progress", "status": "success"} | null
     *   }
     * }
     *
     * A null reply_text means either nothing needed saying, or the message went to
     * review — the caller should not send anything back to the user in that case.
     */
    public function processMessage(Request $request, WhatsappAssistantService $assistant)
    {
        $data = $request->validate([
            'whatsapp_message_id' => ['required', 'exists:whatsapp_messages,id'],
            'company_id' => ['required', 'exists:companies,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'text' => ['required', 'string'],
        ]);

        $message = WhatsappMessage::with('company', 'project', 'user')->findOrFail($data['whatsapp_message_id']);

        // A retry after a timeout must not classify, act or reply twice: return what was
        // decided the first time, with no reply (the sender already got it, or it is in review).
        if ($message->processed_at !== null) {
            $log = $message->actionLogs()->latest('id')->first();

            return response()->json(['data' => [
                'classification' => $message->classification,
                'extracted_fields' => $message->extracted_fields,
                'confidence_score' => $message->confidence_score,
                'needs_review' => $message->status === 'needs_review',
                'reply_text' => null,
                'action' => $log ? ['action_key' => $log->action_key, 'status' => $log->status, 'log_id' => $log->id] : null,
            ]]);
        }

        $text = trim($data['text']) !== '' ? $data['text'] : '['.__('backend.wa_type_'.$message->type).' بدون نص]';
        $image = $message->type === 'image' ? $this->imagePayload($message) : null;

        try {
            $analysis = $assistant->analyze($message, $text, [
                'company_name' => $message->company?->name,
                'project_name' => $message->project?->name,
                'project_number' => $message->project?->number,
                'sender_name' => $message->user?->name,
                'target_language' => match ($message->company?->whatsapp_language) {
                    'ar' => 'Arabic',
                    'en' => 'English',
                    default => null,
                },
            ], $image);
        } catch (AiRequestException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        $message->update([
            'classification' => $analysis['classification'],
            'extracted_fields' => $analysis['extracted_fields'],
            'confidence_score' => $analysis['confidence'],
            'language_detected' => $analysis['language_detected'] ?? null,
            'translated_text' => $analysis['translated_text'] ?? null,
            'status' => $analysis['needs_review'] ? 'needs_review' : 'completed',
            'processed_at' => now(),
        ]);

        foreach ($analysis['confidence_factors'] as $factor) {
            if (! empty($factor['name'])) {
                WhatsappConfidenceFactor::create([
                    'whatsapp_message_id' => $message->id,
                    'factor_name' => $factor['name'],
                    'factor_score' => max(0, min(100, (int) ($factor['score'] ?? 0))),
                    'weight' => 1,
                ]);
            }
        }

        return response()->json(['data' => [
            'classification' => $analysis['classification'],
            'extracted_fields' => $analysis['extracted_fields'],
            'confidence_score' => $analysis['confidence'],
            'needs_review' => $analysis['needs_review'],
            'reply_text' => $analysis['reply_text'],
            'action' => $analysis['action'],
        ]]);
    }

    /**
     * Load the message's stored photo as base64 for Claude's vision input.
     * Returns null (silently falling back to caption-only analysis) when there's no
     * media row, the file is missing from disk, or the format isn't one Claude accepts.
     */
    private function imagePayload(WhatsappMessage $message): ?array
    {
        $claudeSupportedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

        $media = $message->media()->where('type', 'image')->first();

        if (! $media || ! $media->isStored() || ! in_array($media->mime_type, $claudeSupportedMimes, true)) {
            return null;
        }

        $bytes = Storage::disk(WhatsappMessageMedia::DISK)->get($media->path);

        return ['mime_type' => $media->mime_type, 'base64' => base64_encode($bytes)];
    }

    private function extensionFor(string $mime, ?string $fallback): string
    {
        return match (strtolower(explode(';', $mime)[0])) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'audio/ogg', 'application/ogg' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/mp4' => 'm4a',
            'audio/aac' => 'aac',
            'audio/amr' => 'amr',
            default => preg_replace('/[^a-z0-9]/i', '', (string) $fallback) ?: 'bin',
        };
    }

    /**
     * A number seen for the first time is auto-linked when exactly one Mqawel+ user's
     * phone matches it (see PhoneNumberMatcher — deliberately conservative, never
     * guesses between candidates). Anything else stays unlinked for manual review in
     * the dashboard's "unknown numbers" list.
     */
    private function resolveOrCreateContact(string $phoneNumber): WhatsappContact
    {
        $contact = WhatsappContact::firstOrCreate(
            ['phone_number' => $phoneNumber],
            ['first_seen_at' => now(), 'is_linked' => false],
        );

        if ($contact->wasRecentlyCreated) {
            $user = PhoneNumberMatcher::findUniqueMatch($phoneNumber);

            if ($user) {
                $contact->update(['user_id' => $user->id, 'company_id' => $user->company_id, 'is_linked' => true]);
            }
        }

        return $contact;
    }
}
