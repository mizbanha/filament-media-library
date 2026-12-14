<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\ChunkedUploads;
use RuntimeException;
use Throwable;

/**
 * The browser's side of a chunked upload: start (or resume) a session, send
 * a chunk at an offset, cancel. Completing it — turning the file into a
 * library item — is a call on the library component, which knows the folder
 * and the batch settings (MediaManager::storeChunked).
 */
final class ChunkController
{
    public function start(Request $request, ChunkedUploads $chunks): JsonResponse
    {
        Gate::authorize('create', MediaLibrary::model());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(MediaLibrary::maxSizeKb() * 1024)],
            'fingerprint' => ['required', 'string', 'max:255'],
        ]);

        try {
            return response()->json($chunks->start((int) $request->user()->getAuthIdentifier(), $data['name'], (int) $data['size'], $data['fingerprint']));
        } catch (RuntimeException) {
            return response()->json(['message' => trans('media-library::media-library.security.rate_limited')], 429);
        }
    }

    public function append(Request $request, string $upload, ChunkedUploads $chunks): JsonResponse
    {
        Gate::authorize('create', MediaLibrary::model());

        $chunk = (string) $request->getContent();
        $max = (int) config('media-library.uploads.chunk_size_mb', 5) * 1024 * 1024;

        abort_if($chunk === '' || strlen($chunk) > $max + 1024, 422);

        try {
            $received = $chunks->append($upload, (int) $request->user()->getAuthIdentifier(), (int) $request->header('X-Chunk-Offset', '0'), $chunk);
        } catch (Throwable) {
            abort(409);
        }

        return response()->json(['received' => $received]);
    }

    public function cancel(Request $request, string $upload, ChunkedUploads $chunks): JsonResponse
    {
        try {
            $chunks->cancel($upload, (int) $request->user()->getAuthIdentifier());
        } catch (Throwable) {
            // Already gone.
        }

        return response()->json(['ok' => true]);
    }
}
