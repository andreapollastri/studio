<?php

namespace App\Http\Controllers;

use App\Inference\Inference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the editor suggests at the cursor: the text before it and the text
 * after it go to the installation's own completion model, on this server,
 * and what belongs between them comes back. Nothing of it reaches a provider.
 *
 * The two texts come as base64, as the editor's saves do: a completion lives
 * on the indentation and the line breaks around the cursor, which the
 * trimming of ordinary input would take away.
 */
class EditorCompletionController extends Controller
{
    /** What the model reads around the cursor: more would only slow the answer down. */
    private const PREFIX = 6000;

    private const SUFFIX = 2000;

    public function __invoke(Request $request, Inference $inference): JsonResponse
    {
        $data = $request->validate([
            // base64 of what the editor sends: 6000 and 2000 characters, of up to four bytes each
            'prefix' => ['nullable', 'string', 'max:40000'],
            'suffix' => ['nullable', 'string', 'max:16000'],
        ]);

        abort_if($inference->completionModel() === null, 404);

        $prefix = $this->text($data['prefix'] ?? null);
        $suffix = $this->text($data['suffix'] ?? null);

        return response()->json([
            'completion' => $inference->complete(
                mb_strcut($prefix, max(0, strlen($prefix) - self::PREFIX)),
                mb_strcut($suffix, 0, self::SUFFIX),
            ),
        ])->header('Cache-Control', 'no-store');
    }

    private function text(?string $encoded): string
    {
        $text = $encoded === null ? '' : base64_decode($encoded, true);

        abort_if($text === false || ! mb_check_encoding($text, 'UTF-8'), 422);

        return $text;
    }
}
