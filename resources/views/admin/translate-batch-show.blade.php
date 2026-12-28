@extends('layouts.app')

@section('title', __('messages.batch_translate_title').' #'.$batch->id.' — '.$siteTitle)

@section('content')
    <div class="mb-4">
        <a href="{{ route('admin.translate.batch.index') }}" class="text-sm text-accent">
            ← {{ __('messages.batch_translate_title') }}
        </a>
    </div>

    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-semibold text-copy">
                {{ __('messages.batch_translate_title') }} #{{ $batch->id }}
                <span class="text-sm font-normal rounded px-2 py-0.5 bg-neutral-800 text-neutral-200 align-middle"
                      id="batch-status-badge">
                    {{ __('messages.batch_status_'.$batch->status) }}
                </span>
            </h1>
            <p class="text-sm text-muted mt-1">
                {{ __('messages.batch_translate_source_locale') }}:
                <span class="font-mono">{{ $locales[$batch->source_locale]['name'] ?? $batch->source_locale }}</span>
                → {{ implode(', ', array_map(fn ($code) => $locales[$code]['name'] ?? $code, (array) $batch->target_locales)) }}
            </p>
            <p class="text-xs text-muted mt-1">
                {{ __('messages.batch_translate_created_at') }}: {{ $batch->created_at->format('Y-m-d H:i') }}
                @if($batch->started_at)
                    · {{ __('messages.batch_translate_started_at') }}: {{ $batch->started_at->format('Y-m-d H:i') }}
                @endif
                @if($batch->completed_at)
                    · {{ __('messages.batch_translate_completed_at') }}: {{ $batch->completed_at->format('Y-m-d H:i') }}
                @endif
            </p>
        </div>
        <form method="post" action="{{ route('admin.translate.batch.destroy', $batch) }}"
              onsubmit="return confirm(@json(__('messages.batch_translate_delete_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-xs text-red-400 hover:text-red-300">
                {{ __('messages.batch_translate_delete') }}
            </button>
        </form>
    </div>

    @if($errors->any())
        <div class="mb-4 bg-red-900/30 border border-red-700 text-red-200 rounded px-4 py-2 text-sm">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if(! $aiConfigured)
        <div class="mb-4 bg-red-900/30 border border-red-700 text-red-200 rounded px-4 py-2 text-sm">
            {{ __('messages.batch_translate_ai_not_configured') }}
        </div>
    @endif

    {{-- Progress card --}}
    <div class="bg-card border border-card-border rounded p-5 mb-6">
        @php
            $total = max((int) $counts['total'], 1);
            $processed = $counts['total'] - $counts['pending'] - $counts['processing'];
            $percent = (int) round(($processed / $total) * 100);
        @endphp
        <div class="flex flex-wrap gap-4 text-sm text-copy mb-3">
            <span>{{ __('messages.batch_count_total') }}: <strong data-count="total">{{ $counts['total'] }}</strong></span>
            <span>{{ __('messages.batch_count_pending') }}: <strong data-count="pending">{{ $counts['pending'] }}</strong></span>
            <span>{{ __('messages.batch_item_status_processing') }}: <strong data-count="processing">{{ $counts['processing'] }}</strong></span>
            <span>{{ __('messages.batch_item_status_translated') }}: <strong data-count="translated">{{ $counts['translated'] }}</strong></span>
            <span>{{ __('messages.batch_item_status_applied') }}: <strong data-count="applied">{{ $counts['applied'] }}</strong></span>
            <span>{{ __('messages.batch_item_status_failed') }}: <strong data-count="failed">{{ $counts['failed'] }}</strong></span>
            <span>{{ __('messages.batch_item_status_skipped') }}: <strong data-count="skipped">{{ $counts['skipped'] }}</strong></span>
        </div>
        <div class="w-full bg-neutral-800 rounded h-2 overflow-hidden">
            <div id="batch-progress-bar" class="bg-accent h-2 rounded transition-colors"
                 style="width: {{ $percent }}%"></div>
        </div>
        <p class="mt-1 text-xs text-muted" id="batch-progress-text">{{ $percent }}%</p>

        <div class="flex flex-wrap items-center gap-2 mt-4">
            @if($counts['pending'] > 0 || $counts['processing'] > 0)
                <button type="button" id="btn-run"
                        class="bg-accent hover:bg-accent-hover text-white text-sm font-medium px-4 py-2 rounded"
                        data-action="resume">
                    {{ $batch->status === 'paused' ? __('messages.batch_translate_resume') : __('messages.batch_translate_start_resume') }}
                </button>
            @endif
            @if($counts['failed'] > 0)
                <button type="button" id="btn-retry"
                        class="bg-neutral-700 hover:bg-neutral-600 text-white text-sm px-4 py-2 rounded"
                        data-action="retry">
                    {{ __('messages.batch_translate_retry_failed') }}
                </button>
            @endif
            <button type="button" id="btn-stop" class="hidden bg-red-700 hover:bg-red-600 text-white text-sm px-4 py-2 rounded">
                {{ __('messages.batch_translate_stop') }}
            </button>
            @if($counts['translated'] > 0)
                <form method="post" action="{{ route('admin.translate.batch.apply', $batch) }}"
                      onsubmit="return confirm(@json(__('messages.batch_translate_apply_all_confirm')))">
                    @csrf
                    <button type="submit" class="bg-accent hover:bg-accent-hover text-white text-sm font-medium px-4 py-2 rounded">
                        {{ __('messages.batch_translate_apply_all') }} ({{ $counts['translated'] }})
                    </button>
                </form>
            @endif
            <span id="batch-log" class="text-xs text-muted ml-2"></span>
        </div>
    </div>

    {{-- Filters --}}
    @php
        $filters = [
            '' => __('messages.batch_translate_filter_all'),
            'pending' => __('messages.batch_item_status_pending').' ('.$counts['pending'].')',
            'processing' => __('messages.batch_item_status_processing').' ('.$counts['processing'].')',
            'translated' => __('messages.batch_item_status_translated').' ('.$counts['translated'].')',
            'applied' => __('messages.batch_item_status_applied').' ('.$counts['applied'].')',
            'failed' => __('messages.batch_item_status_failed').' ('.$counts['failed'].')',
            'skipped' => __('messages.batch_item_status_skipped').' ('.$counts['skipped'].')',
        ];
    @endphp
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($filters as $key => $label)
            <a href="{{ route('admin.translate.batch.show', array_filter(['batch' => $batch->id, 'status' => $key])) }}"
               class="text-xs rounded px-3 py-1.5 border {{ $statusFilter === $key ? 'bg-accent border-accent text-white' : 'bg-card border-card-border text-muted hover:text-copy' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Items --}}
    @if($items->isEmpty())
        <div class="text-center text-muted py-12 border border-dashed border-card-border rounded">
            {{ __('messages.batch_translate_no_items_found') }}
        </div>
    @else
        <div class="space-y-4">
            @foreach($items as $item)
                @php
                    $targetName = $locales[$item->target_locale]['name'] ?? $item->target_locale;
                    $sourceName = $locales[$item->source_locale]['name'] ?? $item->source_locale;
                    $image = $item->image;
                @endphp
                <div class="bg-card border border-card-border rounded p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-copy">
                                @if($image)
                                    <a href="{{ route('image.show', ['slug' => $image->short_id]) }}"
                                       target="_blank" class="text-accent">#{{ $image->short_id }}</a>
                                @else
                                    #{{ $item->image_id }}
                                @endif
                            </span>
                            <span class="text-xs text-muted">
                                {{ $sourceName }} → {{ $targetName }} ({{ $item->target_locale }})
                            </span>
                            <span class="text-xs rounded px-2 py-0.5 bg-neutral-800 text-neutral-200">
                                {{ __('messages.batch_item_status_'.$item->status) }}
                            </span>
                            @if($item->attempts > 0)
                                <span class="text-xs text-muted">
                                    {{ __('messages.batch_translate_attempts') }}: {{ $item->attempts }}
                                </span>
                            @endif
                        </div>
                        @if($item->error)
                            <span class="text-xs text-red-400">{{ \Illuminate\Support\Str::limit($item->error, 200) }}</span>
                        @endif
                    </div>

                    <details class="mb-3">
                        <summary class="text-xs text-muted cursor-pointer">{{ __('messages.batch_translate_view_source') }}</summary>
                        <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div>
                                <p class="font-semibold text-muted mb-1">{{ __('messages.batch_translate_headline') }}</p>
                                <p class="text-copy whitespace-pre-wrap">{{ $item->source_headline ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="font-semibold text-muted mb-1">{{ __('messages.batch_translate_description') }}</p>
                                <p class="text-copy whitespace-pre-wrap">{{ $item->source_description ?: '—' }}</p>
                            </div>
                        </div>
                    </details>

                    <form method="post" action="{{ route('admin.translate.batch.items.update', [$batch, $item]) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs text-muted mb-1">{{ __('messages.batch_translate_headline') }}</label>
                            <input type="text" name="translated_headline" maxlength="300"
                                   value="{{ $item->translated_headline }}"
                                   class="w-full bg-input border border-input-border rounded px-3 py-2 text-sm text-copy">
                        </div>
                        <div>
                            <label class="block text-xs text-muted mb-1">{{ __('messages.batch_translate_description') }}</label>
                            <textarea name="translated_description" rows="4" maxlength="20000"
                                      class="w-full bg-input border border-input-border rounded px-3 py-2 text-sm text-copy">{{ $item->translated_description }}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="submit" name="action" value="save"
                                    class="text-xs bg-neutral-700 hover:bg-neutral-600 text-white px-3 py-1.5 rounded">
                                {{ __('messages.batch_translate_save') }}
                            </button>
                            <button type="submit" name="action" value="apply"
                                    class="text-xs bg-accent hover:bg-accent-hover text-white px-3 py-1.5 rounded">
                                {{ __('messages.batch_translate_apply') }}
                            </button>
                            <button type="submit" name="action" value="skip" formnovalidate
                                    class="text-xs text-muted hover:text-copy px-2 py-1.5">
                                {{ __('messages.batch_translate_skip') }}
                            </button>
                            @if($item->applied_at)
                                <span class="text-xs text-muted">
                                    {{ __('messages.batch_translate_applied_at') }}: {{ $item->applied_at->format('Y-m-d H:i') }}
                                </span>
                            @endif
                        </div>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $items->links() }}
        </div>
    @endif

    @php
        $statusLabels = [
            'pending' => __('messages.batch_status_pending'),
            'running' => __('messages.batch_status_running'),
            'paused' => __('messages.batch_status_paused'),
            'awaiting_review' => __('messages.batch_status_awaiting_review'),
            'completed' => __('messages.batch_status_completed'),
        ];
        $itemLabels = [
            'pending' => __('messages.batch_item_status_pending'),
            'processing' => __('messages.batch_item_status_processing'),
            'translated' => __('messages.batch_item_status_translated'),
            'applied' => __('messages.batch_item_status_applied'),
            'failed' => __('messages.batch_item_status_failed'),
            'skipped' => __('messages.batch_item_status_skipped'),
        ];
    @endphp
    <script>
        (function () {
            const csrf = @json(csrf_token());
            const processUrl = @json(route('admin.translate.batch.process', $batch));
            const resumeUrl = @json(route('admin.translate.batch.resume', $batch));
            const retryUrl = @json(route('admin.translate.batch.retry', $batch));
            const pauseUrl = @json(route('admin.translate.batch.pause', $batch));
            const runBtn = document.getElementById('btn-run');
            const retryBtn = document.getElementById('btn-retry');
            const stopBtn = document.getElementById('btn-stop');
            const logEl = document.getElementById('batch-log');
            const progressBar = document.getElementById('batch-progress-bar');
            const progressText = document.getElementById('batch-progress-text');
            const statusBadge = document.getElementById('batch-status-badge');
            const statusLabels = @json($statusLabels);
            const itemLabels = @json($itemLabels);

            let running = false;
            let stopRequested = false;

            function sleep(ms) {
                return new Promise(resolve => setTimeout(resolve, ms));
            }

            function updateCounts(counts, batchStatus) {
                if (!counts) return;
                for (const [key, value] of Object.entries(counts)) {
                    document.querySelectorAll(`[data-count="${key}"]`).forEach(el => {
                        el.textContent = value;
                    });
                }
                const total = Math.max(Number(counts.total || 0), 1);
                const processed = Number(counts.total || 0) - Number(counts.pending || 0) - Number(counts.processing || 0);
                const percent = Math.round((processed / total) * 100);
                if (progressBar) progressBar.style.width = percent + '%';
                if (progressText) progressText.textContent = percent + '%';
                if (batchStatus && statusBadge) {
                    statusBadge.textContent = statusLabels[batchStatus] || batchStatus;
                }
            }

            async function postJson(url) {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({}),
                });
                let data = {};
                try { data = await resp.json(); } catch (e) {}
                return { ok: resp.ok, status: resp.status, data };
            }

            async function start(action) {
                if (running) return;
                running = true;
                stopRequested = false;
                if (runBtn) runBtn.disabled = true;
                if (retryBtn) retryBtn.disabled = true;
                if (stopBtn) stopBtn.classList.remove('hidden');
                if (logEl) logEl.textContent = @json(__('messages.batch_translate_running'));

                try {
                    const prep = await postJson(action === 'retry' ? retryUrl : resumeUrl);
                    if (!prep.ok) {
                        if (logEl) logEl.textContent = prep.data.error || @json(__('messages.batch_translate_error'));
                        throw new Error('prepare failed');
                    }
                    updateCounts(prep.data.counts, prep.data.batch_status);

                    while (!stopRequested) {
                        const { ok, status, data } = await postJson(processUrl);

                        if (status === 409 && data.busy) {
                            await sleep(1500);
                            continue;
                        }

                        if (data.counts) updateCounts(data.counts, data.batch_status);

                        if (!ok) {
                            if (logEl) logEl.textContent = data.error || @json(__('messages.batch_translate_error'));
                            break;
                        }

                        if (data.item) {
                            const label = itemLabels[data.item.status] || data.item.status;
                            if (logEl) {
                                logEl.textContent = `#${data.item.image_id} → ${data.item.target_locale}: ${label}`;
                            }
                        }

                        if (data.paused || data.done) {
                            break;
                        }

                        await sleep(150);
                    }
                } catch (e) {
                    if (logEl) logEl.textContent = @json(__('messages.batch_translate_error'));
                } finally {
                    if (stopRequested) {
                        try { await postJson(pauseUrl); } catch (e) {}
                    }
                    window.location.reload();
                }
            }

            if (runBtn) runBtn.addEventListener('click', () => start('resume'));
            if (retryBtn) retryBtn.addEventListener('click', () => start('retry'));
            if (stopBtn) {
                stopBtn.addEventListener('click', function () {
                    stopRequested = true;
                    stopBtn.disabled = true;
                    stopBtn.textContent = @json(__('messages.batch_translate_stopping'));
                });
            }
        })();
    </script>
@endsection
