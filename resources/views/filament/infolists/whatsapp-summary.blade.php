@php
    use App\Filament\Resources\WhatsappMessageResource;

    $record = $getRecord();
    $record->loadMissing('company', 'project', 'auditTrail.user', 'actionLogs');
    $actionStatusColor = fn (string $s) => match ($s) { 'success' => 'success', 'failed' => 'danger', default => 'warning' };

    $color = WhatsappMessageResource::statusColor($record->status);
    $score = $record->confidence_score;
    $barColor = match (true) {
        $score === null => 'gray-300',
        $score >= 80 => 'success-500',
        $score >= 60 => 'warning-500',
        default => 'danger-500',
    };
    $auditLabels = ['approved' => 'wa_status_approved', 'edited' => 'wa_status_edited', 'rejected' => 'wa_status_rejected'];
@endphp

@include('filament.infolists.partials.whatsapp-styles')

<div class="wa-side">
    <div class="wa-side-hero">
        <div class="wa-eyebrow">{{ __('backend.status') }}</div>
        <span class="wa-status c-{{ $color }}"><span class="wa-dot"></span>{{ __('backend.wa_status_'.$record->status) }}</span>
    </div>

    <dl class="wa-rows">
        <div class="wa-row">
            <dt><x-filament::icon icon="heroicon-o-chat-bubble-bottom-center-text" style="width: 16px; height: 16px;" /> {{ __('backend.wa_type') }}</dt>
            <dd><span class="wa-chip gray">{{ __('backend.wa_type_'.$record->type) }}</span></dd>
        </div>
        <div class="wa-row">
            <dt><x-filament::icon icon="heroicon-o-tag" style="width: 16px; height: 16px;" /> {{ __('backend.wa_classification') }}</dt>
            <dd>
                @if ($record->classification)
                    <span class="wa-chip">{{ __('backend.wa_class_'.$record->classification) }}</span>
                @else
                    <span style="color: rgb(var(--gray-400));">&mdash;</span>
                @endif
            </dd>
        </div>
        <div class="wa-row">
            <dt><x-filament::icon icon="heroicon-o-map-pin" style="width: 16px; height: 16px;" /> {{ __('backend.project') }}</dt>
            <dd>{{ $record->project?->name ?? '—' }}</dd>
        </div>
        <div class="wa-row">
            <dt><x-filament::icon icon="heroicon-o-building-office-2" style="width: 16px; height: 16px;" /> {{ __('backend.company') }}</dt>
            <dd>{{ $record->company?->name ?? '—' }}</dd>
        </div>
    </dl>

    @if ($score !== null)
        <div class="wa-conf">
            <div class="wa-conf-top"><span>{{ __('backend.wa_confidence') }}</span><b>{{ $score }}%</b></div>
            <div class="wa-bar"><span style="width: {{ $score }}%; background: rgb(var(--{{ $barColor }}));"></span></div>
        </div>
    @endif

    <div class="wa-section-title">{{ app()->getLocale() === 'ar' ? 'المسار الزمني' : 'Timeline' }}</div>
    <ul class="wa-timeline">
        <li>
            <div class="wa-tl-title">{{ __('backend.wa_status_received') }}</div>
            <div class="wa-tl-sub">{{ $record->received_at?->translatedFormat('d M Y - H:i') }}</div>
        </li>
        <li class="{{ $record->processed_at ? '' : 'pending' }}">
            <div class="wa-tl-title">{{ __('backend.wa_processed_at') }}</div>
            <div class="wa-tl-sub">{{ $record->processed_at?->translatedFormat('d M Y - H:i') ?? '—' }}</div>
        </li>
        @foreach ($record->auditTrail as $entry)
            <li>
                <div class="wa-tl-title">{{ __('backend.'.($auditLabels[$entry->action] ?? 'wa_status_processing')) }}{{ $entry->user ? ' — '.trim($entry->user->name) : '' }}</div>
                <div class="wa-tl-sub">{{ $entry->created_at?->translatedFormat('d M Y - H:i') }}@if ($entry->notes) &middot; {{ $entry->notes }}@endif</div>
            </li>
        @endforeach
    </ul>

    @if ($record->actionLogs->isNotEmpty())
        <div class="wa-section-title">{{ __('backend.wa_actions_title') }}</div>
        <div class="wa-rows" style="padding-top: 0;">
            @foreach ($record->actionLogs as $log)
                <div class="wa-row">
                    <dt>{{ $log->action_name }}</dt>
                    <dd><span class="wa-chip {{ $log->status === 'success' ? '' : 'gray' }}" style="{{ $log->status === 'failed' ? 'background: rgb(var(--danger-50)); color: rgb(var(--danger-700));' : ($log->status === 'pending_approval' ? 'background: rgb(var(--warning-50)); color: rgb(var(--warning-700));' : '') }}">{{ __('backend.wa_action_'.$log->status) }}</span></dd>
                </div>
            @endforeach
        </div>
    @endif

    <div class="wa-rows" style="padding-top: 0;">
        <div class="wa-row" style="border-top: 1px dashed rgb(var(--gray-200)); padding-top: 12px; border-bottom: 0;">
            <dt style="font-size: 12px;">ID</dt>
            <dd style="min-width: 0; flex: 1;"><span class="wa-mono" title="{{ $record->wa_message_id }}">{{ $record->wa_message_id }}</span></dd>
        </div>
    </div>
</div>
