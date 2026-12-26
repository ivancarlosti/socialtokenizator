<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Image;
use App\Models\TranslationBatch;
use App\Models\TranslationItem;
use App\Support\AiTranslator;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BatchTranslateController extends Controller
{
    public function index()
    {
        $batches = TranslationBatch::query()
            ->withCount([
                'items',
                'items as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'items as translated_count' => fn ($q) => $q->where('status', 'translated'),
                'items as applied_count' => fn ($q) => $q->where('status', 'applied'),
                'items as failed_count' => fn ($q) => $q->where('status', 'failed'),
            ])
            ->latest()
            ->paginate(20);

        return view('admin.translate-batch-index', [
            'batches' => $batches,
            'locales' => Locales::supported(),
            'defaultSourceLocale' => Locales::defaultForRequest(request()),
            'aiConfigured' => AiTranslator::configured(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $normalizedTargets = array_map(
            fn ($value) => Locales::normalize(is_string($value) ? $value : ''),
            (array) $request->input('target_locales', [])
        );
        $request->merge(['target_locales' => array_values(array_filter($normalizedTargets))]);

        $source = Locales::normalize((string) $request->input('source_locale', ''));
        if ($source !== null) {
            $request->merge(['source_locale' => $source]);
        }

        $validated = $request->validate([
            'source_locale'       => ['required', 'string', Rule::in(Locales::codes())],
            'target_locales'      => ['required', 'array', 'min:1'],
            'target_locales.*'    => ['string', Rule::in(Locales::codes())],
            'include_existing'    => ['nullable', 'boolean'],
            'auto_apply'          => ['nullable', 'boolean'],
        ]);

        $sourceLocale = Locales::normalize($validated['source_locale']);
        $targetLocales = [];
        foreach ($validated['target_locales'] as $target) {
            $normalized = Locales::normalize($target);
            if ($normalized !== null && $normalized !== $sourceLocale && ! in_array($normalized, $targetLocales, true)) {
                $targetLocales[] = $normalized;
            }
        }

        if ($targetLocales === []) {
            throw ValidationException::withMessages([
                'target_locales' => [__('messages.batch_translate_target_required')],
            ]);
        }

        $includeExisting = $request->boolean('include_existing');
        $autoApply = $request->boolean('auto_apply');

        $batch = TranslationBatch::create([
            'source_locale'    => $sourceLocale,
            'target_locales'   => array_values($targetLocales),
            'include_existing' => $includeExisting,
            'auto_apply'       => $autoApply,
            'status'           => 'pending',
            'total_items'      => 0,
            'created_by'       => $request->session()->get('admin_user_id'),
        ]);

        $total = 0;
        $now = now();
        $rows = [];
        $flush = function () use (&$rows, &$total, $batch, $now): void {
            if ($rows === []) {
                return;
            }
            DB::table('translation_items')->insert($rows);
            $total += count($rows);
            $rows = [];
        };

        Image::query()->orderBy('id')->chunkById(200, function ($images) use (
            $batch, $sourceLocale, $targetLocales, $includeExisting, $now, &$rows, $flush
        ) {
            foreach ($images as $image) {
                foreach ($targetLocales as $targetLocale) {
                    $targetHeadline = trim((string) $image->getAttribute(Locales::headlineColumn($targetLocale)));
                    $targetDescription = trim((string) $image->getAttribute(Locales::descriptionColumn($targetLocale)));

                    if (! $includeExisting && $targetHeadline !== '' && $targetDescription !== '') {
                        continue;
                    }

                    // Snapshot source text from the requested source locale,
                    // falling back to any other locale with content.
                    $candidates = array_values(array_unique(array_merge(
                        [$sourceLocale],
                        array_diff(Locales::codes(), [$targetLocale])
                    )));

                    $actualSource = null;
                    $sourceHeadline = '';
                    $sourceDescription = '';

                    foreach ($candidates as $candidate) {
                        $headline = trim((string) $image->getAttribute(Locales::headlineColumn($candidate)));
                        $description = trim((string) $image->getAttribute(Locales::descriptionColumn($candidate)));
                        if ($headline !== '' || $description !== '') {
                            $actualSource = $candidate;
                            $sourceHeadline = $headline;
                            $sourceDescription = $description;
                            break;
                        }
                    }

                    if ($actualSource === null) {
                        continue;
                    }

                    $rows[] = [
                        'batch_id'               => $batch->id,
                        'image_id'               => $image->id,
                        'target_locale'          => $targetLocale,
                        'source_locale'          => $actualSource,
                        'source_headline'        => $sourceHeadline !== '' ? $sourceHeadline : null,
                        'source_description'     => $sourceDescription !== '' ? $sourceDescription : null,
                        'translated_headline'    => null,
                        'translated_description' => null,
                        'status'                 => 'pending',
                        'error'                  => null,
                        'attempts'               => 0,
                        'translated_at'          => null,
                        'applied_at'             => null,
                        'created_at'             => $now,
                        'updated_at'             => $now,
                    ];

                    if (count($rows) >= 500) {
                        $flush();
                    }
                }
            }
        });
        $flush();

        if ($total === 0) {
            $batch->delete();

            return redirect()->route('admin.translate.batch.index')
                ->with('status', __('messages.batch_translate_no_items'));
        }

        $batch->update(['total_items' => $total]);

        return redirect()->route('admin.translate.batch.show', $batch)
            ->with('status', __('messages.batch_translate_created'));
    }

    public function show(Request $request, TranslationBatch $batch)
    {
        $status = trim((string) $request->query('status', ''));
        $allowed = ['pending', 'processing', 'translated', 'applied', 'failed', 'skipped'];
        if ($status !== '' && ! in_array($status, $allowed, true)) {
            $status = '';
        }

        $query = $batch->items()->with('image')->orderBy('id');
        if ($status !== '') {
            $query->where('status', $status);
        }

        return view('admin.translate-batch-show', [
            'batch' => $batch,
            'items' => $query->paginate(20)->withQueryString(),
            'counts' => $batch->counts(),
            'statusFilter' => $status,
            'locales' => Locales::supported(),
            'aiConfigured' => AiTranslator::configured(),
        ]);
    }

    public function process(TranslationBatch $batch, AiTranslator $translator): JsonResponse
    {
        if (! AiTranslator::configured()) {
            return response()->json([
                'error' => AiTranslator::NOT_CONFIGURED_MESSAGE,
                'done' => true,
            ], 400);
        }

        $lock = Cache::lock('translation-batch-'.$batch->id, 90);
        if (! $lock->get()) {
            return response()->json([
                'error' => __('messages.batch_translate_busy'),
                'busy' => true,
                'done' => false,
                'counts' => $batch->fresh()->counts(),
                'batch_status' => $batch->fresh()->status,
            ], 409);
        }

        try {
            // Recover items abandoned by an interrupted request.
            TranslationItem::query()
                ->where('batch_id', $batch->id)
                ->where('status', 'processing')
                ->where('updated_at', '<', now()->subMinutes(5))
                ->update(['status' => 'pending']);

            $batch->refresh();

            if ($batch->status === 'paused') {
                return response()->json([
                    'done' => false,
                    'paused' => true,
                    'counts' => $batch->counts(),
                    'batch_status' => $batch->status,
                ]);
            }

            $item = TranslationItem::query()
                ->where('batch_id', $batch->id)
                ->where('status', 'pending')
                ->orderBy('id')
                ->first();

            if (! $item) {
                $this->finalizeStatus($batch);

                return response()->json([
                    'done' => true,
                    'paused' => false,
                    'counts' => $batch->fresh()->counts(),
                    'batch_status' => $batch->fresh()->status,
                ]);
            }

            $item->update(['status' => 'processing', 'updated_at' => now()]);
            $batch->update([
                'status' => 'running',
                'started_at' => $batch->started_at ?? now(),
                'paused_at' => null,
            ]);

            $fields = [];
            if (trim((string) $item->source_headline) !== '') {
                $fields['headline'] = (string) $item->source_headline;
            }
            if (trim((string) $item->source_description) !== '') {
                $fields['description'] = (string) $item->source_description;
            }

            try {
                if ($fields === []) {
                    throw new \RuntimeException(__('messages.batch_translate_no_source_text'));
                }

                $translated = $translator->translateFields(
                    $fields,
                    $item->target_locale,
                    $item->source_locale
                );

                $item->update([
                    'translated_headline'    => $translated['headline'] ?? null,
                    'translated_description' => $translated['description'] ?? null,
                    'status'                 => 'translated',
                    'error'                  => null,
                    'attempts'               => (int) $item->attempts + 1,
                    'translated_at'          => now(),
                ]);

                if ($batch->auto_apply) {
                    $this->applyItem($batch, $item);
                }
            } catch (\Throwable $e) {
                $item->update([
                    'status'   => 'failed',
                    'error'    => Str::limit($e->getMessage(), 1000),
                    'attempts' => (int) $item->attempts + 1,
                ]);
            }

            $batch->refresh();
            $counts = $batch->counts();

            if ($counts['pending'] === 0 && $counts['processing'] === 0) {
                $this->finalizeStatus($batch, $counts);
            } elseif ($batch->status !== 'paused') {
                $batch->update(['status' => 'running']);
            }
            $batch->refresh();

            return response()->json([
                'done' => $counts['pending'] === 0 && $counts['processing'] === 0,
                'paused' => false,
                'item' => [
                    'id' => $item->id,
                    'image_id' => $item->image_id,
                    'target_locale' => $item->target_locale,
                    'status' => $item->status,
                    'error' => $item->error,
                ],
                'counts' => $batch->counts(),
                'batch_status' => $batch->status,
            ]);
        } finally {
            $lock->release();
        }
    }

    public function pause(TranslationBatch $batch)
    {
        $batch->update([
            'status' => 'paused',
            'paused_at' => now(),
        ]);

        if (request()->expectsJson()) {
            return response()->json([
                'done' => false,
                'paused' => true,
                'counts' => $batch->counts(),
                'batch_status' => $batch->status,
            ]);
        }

        return redirect()->route('admin.translate.batch.show', $batch)
            ->with('status', __('messages.batch_translate_paused'));
    }

    public function resume(TranslationBatch $batch)
    {
        $lock = Cache::lock('translation-batch-'.$batch->id, 5);
        if ($lock->get()) {
            TranslationItem::query()
                ->where('batch_id', $batch->id)
                ->where('status', 'processing')
                ->update(['status' => 'pending']);
            $lock->release();
        }

        $batch->update([
            'status' => $batch->started_at ? 'running' : 'pending',
            'paused_at' => null,
            'completed_at' => null,
        ]);

        if (request()->expectsJson()) {
            return response()->json([
                'done' => false,
                'paused' => false,
                'counts' => $batch->counts(),
                'batch_status' => $batch->status,
            ]);
        }

        return redirect()->route('admin.translate.batch.show', $batch);
    }

    public function retry(TranslationBatch $batch)
    {
        $lock = Cache::lock('translation-batch-'.$batch->id, 5);
        if ($lock->get()) {
            TranslationItem::query()
                ->where('batch_id', $batch->id)
                ->whereIn('status', ['failed', 'processing'])
                ->update(['status' => 'pending', 'error' => null]);
            $lock->release();
        }

        $batch->update([
            'status' => 'pending',
            'paused_at' => null,
            'completed_at' => null,
        ]);

        if (request()->expectsJson()) {
            return response()->json([
                'done' => false,
                'paused' => false,
                'counts' => $batch->counts(),
                'batch_status' => $batch->status,
            ]);
        }

        return redirect()->route('admin.translate.batch.show', $batch)
            ->with('status', __('messages.batch_translate_retry_queued'));
    }

    public function apply(TranslationBatch $batch): RedirectResponse
    {
        $applied = 0;
        $batch->items()
            ->where('status', 'translated')
            ->orderBy('id')
            ->chunkById(50, function ($items) use ($batch, &$applied) {
                foreach ($items as $item) {
                    $this->applyItem($batch, $item);
                    if ($item->status === 'applied') {
                        $applied++;
                    }
                }
            });

        $counts = $batch->counts();
        if ($counts['pending'] === 0 && $counts['processing'] === 0) {
            $this->finalizeStatus($batch, $counts);
        }

        return redirect()->route('admin.translate.batch.show', $batch)
            ->with('status', __('messages.batch_translate_applied_count', ['count' => $applied]));
    }

    public function updateItem(Request $request, TranslationBatch $batch, TranslationItem $item): RedirectResponse
    {
        abort_unless((int) $item->batch_id === (int) $batch->id, 404);

        $validated = $request->validate([
            'translated_headline'    => ['nullable', 'string', 'max:300'],
            'translated_description' => ['nullable', 'string', 'max:20000'],
            'action'                 => ['nullable', 'string', 'in:save,apply,skip'],
        ]);

        $action = $validated['action'] ?? 'save';
        $headline = $validated['translated_headline'] ?? null;
        $description = $validated['translated_description'] ?? null;

        if ($action === 'skip') {
            $item->update(['status' => 'skipped', 'error' => null]);
            return redirect()->back()->with('status', __('messages.batch_translate_item_skipped'));
        }

        $hasContent = trim((string) $headline) !== '' || trim((string) $description) !== '';

        $item->update([
            'translated_headline' => $headline,
            'translated_description' => $description,
            'status' => $hasContent ? 'translated' : 'pending',
            'error' => null,
            'translated_at' => $hasContent ? ($item->translated_at ?? now()) : null,
        ]);

        if ($action === 'apply') {
            if (! $hasContent) {
                return redirect()->back()->withErrors([
                    'translated_headline' => __('messages.batch_translate_no_translation'),
                ]);
            }
            $this->applyItem($batch, $item->fresh());
            $counts = $batch->counts();
            if ($counts['pending'] === 0 && $counts['processing'] === 0) {
                $this->finalizeStatus($batch, $counts);
            }
            return redirect()->back()->with('status', __('messages.batch_translate_item_applied'));
        }

        return redirect()->back()->with('status', __('messages.batch_translate_item_saved'));
    }

    public function destroy(TranslationBatch $batch): RedirectResponse
    {
        $batch->delete();

        return redirect()->route('admin.translate.batch.index')
            ->with('status', __('messages.batch_translate_deleted'));
    }

    private function applyItem(TranslationBatch $batch, TranslationItem $item): void
    {
        $image = Image::query()->find($item->image_id);
        if (! $image) {
            $item->update([
                'status' => 'skipped',
                'error' => __('messages.batch_translate_image_missing'),
            ]);
            return;
        }

        $headlineCol = Locales::headlineColumn($item->target_locale);
        $descriptionCol = Locales::descriptionColumn($item->target_locale);

        $translatedHeadline = trim((string) $item->translated_headline);
        $translatedDescription = trim((string) $item->translated_description);

        if ($translatedHeadline === '' && $translatedDescription === '') {
            $item->update([
                'status' => 'skipped',
                'error' => __('messages.batch_translate_no_translation'),
            ]);
            return;
        }

        $updates = [];

        if ($translatedHeadline !== '') {
            $existingHeadline = trim((string) $image->getAttribute($headlineCol));
            if ($batch->include_existing || $existingHeadline === '') {
                $updates[$headlineCol] = $translatedHeadline;
            }
        }

        if ($translatedDescription !== '') {
            $existingDescription = trim((string) $image->getAttribute($descriptionCol));
            if ($batch->include_existing || $existingDescription === '') {
                $updates[$descriptionCol] = $translatedDescription;
            }
        }

        if ($updates !== []) {
            $image->update($updates);
        }

        $item->update([
            'status' => 'applied',
            'applied_at' => now(),
            'error' => null,
        ]);
    }

    private function finalizeStatus(TranslationBatch $batch, ?array $counts = null): void
    {
        $counts ??= $batch->counts();

        if ($counts['pending'] > 0 || $counts['processing'] > 0) {
            $batch->update(['status' => 'running']);
            return;
        }

        if (! $batch->auto_apply && $counts['translated'] > 0) {
            $batch->update([
                'status' => 'awaiting_review',
                'completed_at' => null,
            ]);
            return;
        }

        $batch->update([
            'status' => 'completed',
            'completed_at' => now(),
            'paused_at' => null,
        ]);
    }
}
