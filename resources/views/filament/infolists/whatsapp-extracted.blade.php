@php
    $record = $getRecord();
    $fields = collect($record->extracted_fields ?? [])->filter(fn ($value) => is_scalar($value) && filled($value));
@endphp

@include('filament.infolists.partials.whatsapp-styles')

@if ($fields->isNotEmpty())
    <div class="wa-card">
        <div class="wa-card-title">
            <x-filament::icon icon="heroicon-o-sparkles" style="width: 18px; height: 18px; color: rgb(var(--primary-500));" />
            {{ __('backend.wa_extracted_fields') }}
        </div>
        <div class="wa-fields">
            @foreach ($fields as $label => $value)
                <div class="wa-field">
                    <small>{{ str_replace('_', ' ', (string) $label) }}</small>
                    <span dir="auto">{{ $value }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif
