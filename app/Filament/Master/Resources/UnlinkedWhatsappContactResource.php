<?php

namespace App\Filament\Master\Resources;

use App\Filament\Master\Resources\UnlinkedWhatsappContactResource\Pages;
use App\Models\Company;
use App\Models\User;
use App\Models\WhatsappContact;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Platform-staff-only triage for phone numbers that messaged the (single, shared)
 * WhatsApp number but couldn't be auto-matched to a Mqawel+ user (see
 * App\Services\PhoneNumberMatcher). Deliberately NOT exposed in any company panel:
 * since one number serves every company, an unlinked message could belong to any
 * of them, and a company admin must never see another company's raw content before
 * it's known to be theirs.
 */
class UnlinkedWhatsappContactResource extends Resource
{
    protected static ?string $model = WhatsappContact::class;

    protected static ?string $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_linked', false);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('first_seen_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('messages'))
            ->columns([
                TextColumn::make('index')->rowIndex()->label(__('backend.row_number')),

                TextColumn::make('phone_number')
                    ->label(__('backend.wa_phone_number'))
                    ->extraAttributes(['dir' => 'ltr'])
                    ->searchable()
                    ->copyable(),

                TextColumn::make('messages_count')
                    ->label(__('backend.wa_message'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('first_seen_at')
                    ->label(__('backend.wa_received_at'))
                    ->dateTime('d M Y - H:i')
                    ->since()
                    ->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('link')
                    ->label(__('backend.wa_link_action'))
                    ->icon('heroicon-o-link')
                    ->color('primary')
                    ->form([
                        Select::make('company_id')
                            ->label(__('backend.company'))
                            ->options(fn (): array => Company::orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->live(),

                        Select::make('user_ids')
                            ->label(__('backend.wa_sender'))
                            ->options(fn (\Filament\Forms\Get $get): array => $get('company_id')
                                ? User::where('company_id', $get('company_id'))->orderBy('name')->pluck('name', 'id')->all()
                                : [])
                            ->searchable()
                            ->multiple()
                            ->required()
                            ->disabled(fn (\Filament\Forms\Get $get): bool => blank($get('company_id')))
                            ->helperText(fn (\Filament\Forms\Get $get): ?string => blank($get('company_id'))
                                ? __('backend.wa_pick_company_first')
                                : __('backend.wa_multi_sender_hint')),
                    ])
                    ->action(function (WhatsappContact $record, array $data): void {
                        // 2+ selected => this one number is shared by several people (SOW
                        // "الأرقام المشتركة"): no single user_id, FastAPI asks "who is this?"
                        // per conversation instead. Exactly 1 selected => the normal single-owner case.
                        $userIds = array_values($data['user_ids']);
                        $isShared = count($userIds) > 1;

                        $record->update([
                            'user_id' => $isShared ? null : $userIds[0],
                            'shared_user_ids' => $isShared ? $userIds : null,
                            'company_id' => $data['company_id'],
                            'is_linked' => true,
                        ]);

                        $record->messages()->update([
                            'user_id' => $isShared ? null : $userIds[0],
                            'company_id' => $data['company_id'],
                        ]);

                        Notification::make()
                            ->title(__('backend.wa_link_success'))
                            ->success()
                            ->send();
                    }),
            ])
            ->emptyStateHeading(__('backend.wa_no_unlinked_numbers'))
            ->emptyStateIcon('heroicon-o-check-circle');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUnlinkedWhatsappContacts::route('/'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('backend.wa_unlinked_numbers');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('backend.contacts');
    }

    public static function getModelLabel(): string
    {
        return __('backend.wa_unlinked_numbers');
    }

    public static function getPluralLabel(): ?string
    {
        return __('backend.wa_unlinked_numbers');
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
