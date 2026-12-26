@extends('layouts.app')

@section('title', __('messages.batch_translate_title').' — '.$siteTitle)

@section('content')
    <h1 class="text-2xl font-semibold text-copy mb-2">{{ __('messages.batch_translate_title') }}</h1>
    <p class="text-sm text-muted mb-6">{{ __('messages.batch_translate_intro') }}</p>

    @if($errors->any())
        <div class="mt-4 bg-red-900/30 border border-red-700 text-red-200 rounded px-4 py-2 text-sm">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if(! $aiConfigured)
        <div class="mb-6 bg-red-900/30 border border-red-700 text-red-200 rounded px-4 py-2 text-sm">
            {{ __('messages.batch_translate_ai_not_configured') }}
        </div>
    @endif

    {{-- New batch form --}}
    <form method="post" action="{{ route('admin.translate.batch.store') }}"
          class="bg-card border border-card-border rounded p-5 space-y-4 mb-8">
        @csrf
        <p class="text-lg font-semibold text-copy">{{ __('messages.batch_translate_new') }}</p>

        <div>
            <label class="block text-sm text-muted mb-1">{{ __('messages.batch_translate_source_locale') }}</label>
            <select name="source_locale"
                    class="bg-input border border-input-border rounded px-3 py-2 text-sm text-copy">
                @foreach($locales as $code => $info)
                    <option value="{{ $code }}" @selected(old('source_locale', $defaultSourceLocale) === $code)>
                        {{ $info['name'] }} ({{ $code }})
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-muted">{{ __('messages.batch_translate_source_locale_help') }}</p>
        </div>

        <div>
            <label class="block text-sm text-muted mb-1">{{ __('messages.batch_translate_target_locales') }}</label>
            <p class="mt-1 text-xs text-muted mb-2">{{ __('messages.batch_translate_target_locales_help') }}</p>
            @php $selectedTargets = old('target_locales', []); @endphp
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                @foreach($locales as $code => $info)
                    <label class="flex items-center gap-2 text-sm text-copy">
                        <input type="checkbox" name="target_locales[]" value="{{ $code }}"
                               @checked(in_array($code, (array) $selectedTargets, true))>
                        <span>{{ $info['name'] }}</span>
                        <span class="text-xs text-muted font-mono">{{ $code }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="space-y-2">
            <label class="flex items-start gap-2 text-sm text-copy">
                <input type="hidden" name="include_existing" value="0">
                <input type="checkbox" name="include_existing" value="1" class="mt-1"
                       @checked(old('include_existing'))>
                <span>
                    {{ __('messages.batch_translate_include_existing') }}
                    <span class="block text-xs text-muted">{{ __('messages.batch_translate_include_existing_help') }}</span>
                </span>
            </label>
            <label class="flex items-start gap-2 text-sm text-copy">
                <input type="hidden" name="auto_apply" value="0">
                <input type="checkbox" name="auto_apply" value="1" class="mt-1"
                       @checked(old('auto_apply'))>
                <span>
                    {{ __('messages.batch_translate_auto_apply') }}
                    <span class="block text-xs text-muted">{{ __('messages.batch_translate_auto_apply_help') }}</span>
                </span>
            </label>
        </div>

        <button type="submit" class="bg-accent hover:bg-accent-hover text-white font-medium px-4 py-2 rounded">
            {{ __('messages.batch_translate_start') }}
        </button>
    </form>

    {{-- Existing batches --}}
    <h2 class="text-lg font-semibold text-copy mb-3">{{ __('messages.batch_translate_batches') }}</h2>

    @if($batches->isEmpty())
        <div class="text-center text-muted py-12 border border-dashed border-card-border rounded">
            {{ __('messages.batch_translate_none') }}
        </div>
    @else
        <div class="space-y-3">
            @foreach($batches as $batch)
                @php
                    $targets = array_map(fn ($code) => $locales[$code]['name'] ?? $code, (array) $batch->target_locales);
                @endphp
                <div class="bg-card border border-card-border rounded p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-copy">#{{ $batch->id }}</span>
                                <span class="text-xs rounded px-2 py-0.5 bg-neutral-800 text-neutral-200">
                                    {{ __('messages.batch_status_'.$batch->status) }}
                                </span>
                                <span class="text-xs text-muted">
                                    {{ $batch->created_at->format('Y-m-d H:i') }}
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-copy">
                                {{ __('messages.batch_translate_source_locale') }}:
                                <span class="font-mono">{{ $locales[$batch->source_locale]['name'] ?? $batch->source_locale }}</span>
                                → {{ implode(', ', $targets) }}
                            </p>
                            <p class="mt-1 text-xs text-muted">
                                {{ __('messages.batch_count_total') }}: {{ $batch->items_count }}
                                · {{ __('messages.batch_count_pending') }}: {{ $batch->pending_count }}
                                · {{ __('messages.batch_item_status_translated') }}: {{ $batch->translated_count }}
                                · {{ __('messages.batch_item_status_applied') }}: {{ $batch->applied_count }}
                                · {{ __('messages.batch_item_status_failed') }}: {{ $batch->failed_count }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('admin.translate.batch.show', $batch) }}"
                               class="bg-accent hover:bg-accent-hover text-white text-sm px-3 py-1.5 rounded">
                                {{ __('messages.batch_translate_open') }}
                            </a>
                            <form method="post" action="{{ route('admin.translate.batch.destroy', $batch) }}"
                                  onsubmit="return confirm(@json(__('messages.batch_translate_delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-red-400 hover:text-red-300 px-2 py-1.5">
                                    {{ __('messages.batch_translate_delete') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $batches->links() }}
        </div>
    @endif
@endsection
