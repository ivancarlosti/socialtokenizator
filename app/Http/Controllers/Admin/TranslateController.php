<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AiTranslator;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TranslateController extends Controller
{
    public function translate(Request $request, AiTranslator $translator): JsonResponse
    {
        $normalized = Locales::normalize((string) $request->input('target_locale', ''));
        if ($normalized !== null) {
            $request->merge(['target_locale' => $normalized]);
        }
        $source = Locales::normalize((string) $request->input('source_locale', ''));
        if ($source !== null) {
            $request->merge(['source_locale' => $source]);
        }

        $validated = $request->validate([
            'text'          => ['required', 'string', 'max:20000'],
            'target_locale' => ['required', 'string', Rule::in(Locales::codes())],
            'source_locale' => ['nullable', 'string', Rule::in(Locales::codes())],
        ]);

        if (! AiTranslator::configured()) {
            return response()->json([
                'error' => AiTranslator::NOT_CONFIGURED_MESSAGE,
            ], 400);
        }

        try {
            $translated = $translator->translate(
                $validated['text'],
                $validated['target_locale'],
                $validated['source_locale'] ?? null
            );

            return response()->json([
                'translated_text' => $translated,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Translation request failed: ' . $e->getMessage(),
            ], 502);
        }
    }
}
