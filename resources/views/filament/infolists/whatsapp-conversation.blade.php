@php
    $record = $getRecord();
    $record->loadMissing('media', 'user', 'contact');

    $name = trim((string) $record->user?->name) ?: __('backend.wa_unknown_sender');
    $image = $record->media->firstWhere('type', 'image');
    $audio = $record->media->firstWhere('type', 'audio');
    $isVoice = $record->type === 'voice';
    $received = $record->received_at;
@endphp

@include('filament.infolists.partials.whatsapp-styles')

<div class="wa-card">
    <div class="wa-head">
        <div class="wa-avatar">{{ mb_substr($name, 0, 1) }}</div>
        <div class="wa-who">
            <div class="wa-name">{{ $name }}</div>
            <div class="wa-phone">+{{ $record->contact?->phone_number }}</div>
        </div>
        @if ($received)
            <div class="wa-when">{{ $received->translatedFormat('d M Y') }} &middot; {{ $received->format('H:i') }}</div>
        @endif
    </div>

    <div class="wa-chat">
        <div class="wa-bubble">
            @if ($record->type === 'image')
                @if ($image && $image->isStored())
                    <div x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                        <button type="button" class="wa-img-btn" x-on:click="open = true">
                            <img class="wa-img" src="{{ $image->url() }}" alt="{{ $record->original_text }}" loading="lazy">
                            <span class="wa-zoom-hint">{{ app()->getLocale() === 'ar' ? 'تكبير' : 'Zoom' }}</span>
                        </button>
                        <div class="wa-lightbox" x-show="open" x-cloak x-transition.opacity x-on:click="open = false" style="display: none;">
                            <img src="{{ $image->url() }}" alt="">
                        </div>
                    </div>
                @else
                    <div class="wa-missing">
                        <x-filament::icon icon="heroicon-o-photo" style="width: 30px; height: 30px;" />
                        <span>{{ app()->getLocale() === 'ar' ? 'الصورة غير متاحة' : 'Image unavailable' }}</span>
                    </div>
                @endif
            @endif

            @if ($isVoice)
                @if ($audio && $audio->isStored())
                    <div class="wa-audio">
                        <div class="wa-audio-ico"><x-filament::icon icon="heroicon-s-microphone" style="width: 20px; height: 20px;" /></div>
                        <audio controls preload="metadata" src="{{ $audio->url() }}"></audio>
                    </div>
                @else
                    <div class="wa-missing">
                        <x-filament::icon icon="heroicon-o-microphone" style="width: 30px; height: 30px;" />
                        <span>{{ app()->getLocale() === 'ar' ? 'الملف الصوتي غير متاح' : 'Audio unavailable' }}</span>
                    </div>
                @endif
            @endif

            @if (filled($record->original_text))
                <p class="wa-text" dir="auto">{{ $record->original_text }}</p>
            @endif

            <div class="wa-foot">
                @if ($received)
                    <span>{{ $received->format('H:i') }}</span>
                @endif
                <svg class="wa-tick" width="17" height="11" viewBox="0 0 16 11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 5.8l3.2 3.2L10.5 1.5M6.2 8.8l.8.7L14 1.5"/></svg>
            </div>
        </div>
    </div>

    @if ($isVoice)
        @if (filled($record->transcript_text))
            <div class="wa-panel">
                <div class="wa-panel-label"><x-filament::icon icon="heroicon-o-document-text" style="width: 16px; height: 16px;" /> {{ __('backend.wa_transcript') }}</div>
                <div class="wa-panel-text" dir="auto">{{ $record->transcript_text }}</div>
            </div>
        @else
            <div class="wa-panel is-pending">
                <div class="wa-panel-label"><x-filament::icon icon="heroicon-o-clock" style="width: 16px; height: 16px;" /> {{ __('backend.wa_transcript') }}</div>
                <div class="wa-panel-text">{{ __('backend.wa_pending_transcript') }}</div>
            </div>
        @endif
    @endif

    @if (filled($record->translated_text))
        <div class="wa-panel">
            <div class="wa-panel-label"><x-filament::icon icon="heroicon-o-language" style="width: 16px; height: 16px;" /> {{ __('backend.wa_translated_text') }}</div>
            <div class="wa-panel-text" dir="auto">{{ $record->translated_text }}</div>
        </div>
    @endif
</div>
