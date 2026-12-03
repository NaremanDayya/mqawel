<?php

namespace App\Http\Controllers;

use App\Models\WhatsappMessageMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Streams a WhatsApp attachment to a logged-in dashboard user. Files sit on a private
 * disk, so this is the only way to reach them, and it enforces both the role permission
 * and company isolation. BinaryFileResponse also gives audio players Range support.
 */
class WhatsappMediaController extends Controller
{
    public function __invoke(Request $request, WhatsappMessageMedia $media): BinaryFileResponse
    {
        $user = Auth::user();

        abort_unless($user && $user->role?->can_read_whatsapp_updates, 403);
        abort_unless($media->message?->company_id !== null && $media->message->company_id === $user->company_id, 404);

        $disk = Storage::disk(WhatsappMessageMedia::DISK);
        abort_unless($media->path && $disk->exists($media->path), 404);

        return response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
