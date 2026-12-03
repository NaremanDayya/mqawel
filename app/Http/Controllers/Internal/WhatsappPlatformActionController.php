<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Ai\WhatsappActionExecutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Receives actions from the multi-tenant WhatsApp platform and runs them on Mqawel+'s own
 * data. The platform decides WHAT should happen (it did the AI, privilege and approval work);
 * Mqawel+ stays the only thing that changes its projects, expenses and files.
 *
 * Every request is signed (HMAC-SHA256 over "timestamp.body" with the shared secret), must
 * be recent, and can be used once.
 */
class WhatsappPlatformActionController extends Controller
{
    private const MAX_AGE_SECONDS = 300;

    private const IMAGE_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    public function __invoke(Request $request, WhatsappActionExecutor $executor): JsonResponse
    {
        if ($rejection = $this->rejectUnlessAuthentic($request)) {
            return $rejection;
        }

        $data = $request->validate([
            'action.key' => ['required', 'string'],
            'action.params' => ['nullable', 'array'],
            'message.project_external_id' => ['nullable', 'string'],
            'message.user_external_id' => ['nullable', 'string'],
            'message.received_at' => ['nullable', 'date'],
            'message.media_url' => ['nullable', 'url'],
        ]);

        $project = Project::find($data['message']['project_external_id'] ?? null);
        $user = User::find($data['message']['user_external_id'] ?? null);

        if (! $project) {
            return response()->json(['ok' => false, 'error' => 'no_project']);
        }

        // The platform serves all of Mqawel+'s companies through one number, so make sure
        // an action never crosses from one company's project to another company's person.
        if ($user && $user->company_id !== $project->company_id) {
            return response()->json(['ok' => false, 'error' => 'user_project_mismatch']);
        }

        $message = new WhatsappMessage([
            'project_id' => $project->id,
            'company_id' => $project->company_id,
            'user_id' => $user?->id,
            'received_at' => $data['message']['received_at'] ?? now(),
        ]);

        $image = null;

        if ($data['action']['key'] === 'attach_file' && ! empty($data['message']['media_url'])) {
            $image = $this->downloadImage($data['message']['media_url']);

            if (! $image) {
                return response()->json(['ok' => false, 'error' => 'media_unavailable']);
            }
        }

        $outcome = $executor->execute($data['action']['key'], $message, $data['action']['params'] ?? [], $image);

        return response()->json($outcome);
    }

    private function rejectUnlessAuthentic(Request $request): ?JsonResponse
    {
        $secret = (string) config('services.whatsapp_platform.callback_secret');
        $timestamp = (string) $request->header('X-Platform-Timestamp', '');
        $provided = (string) $request->header('X-Platform-Signature', '');

        if ($secret === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $provided)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        // Valid signatures can still be replayed inside the freshness window: accept each once.
        if (! Cache::add('whatsapp-platform-signature:'.sha1($provided), true, self::MAX_AGE_SECONDS * 2)) {
            return response()->json(['ok' => false, 'error' => 'replayed'], 409);
        }

        return null;
    }

    /**
     * @return array{content: string, extension: string}|null
     */
    private function downloadImage(string $url): ?array
    {
        $response = Http::timeout(20)->get($url);

        if ($response->failed()) {
            return null;
        }

        $extension = self::IMAGE_EXTENSIONS[strtolower(explode(';', (string) $response->header('Content-Type'))[0])] ?? null;

        return $extension ? ['content' => $response->body(), 'extension' => $extension] : null;
    }
}
