<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages;
use App\Models\Configuration;
use App\Models\HardwareModel;
use App\Models\MajorOperatingSystem;
use App\Models\MinorOperatingSystem;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Read-only view of the audit log. Entries cannot be created, edited or
 * deleted from the panel.
 */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $modelLabel = 'audit log entry';

    protected static ?string $pluralModelLabel = 'audit log';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $slug = 'audit-log';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 100;

    /**
     * Models whose changes are recorded, for the subject filter.
     *
     * @var array<class-string<Model>, string>
     */
    private const SUBJECT_TYPES = [
        Configuration::class => 'Configuration',
        MajorOperatingSystem::class => 'Major OS',
        MinorOperatingSystem::class => 'Minor OS',
        HardwareModel::class => 'Hardware model',
        User::class => 'User',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['causer', 'subject']))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('causer.name')
                    ->label('Who')
                    ->state(fn (Activity $record) => $record->causer?->getAttribute('name') ?? $record->getProperty('via'))
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('event')
                    ->badge()
                    ->color(fn (?string $state) => self::eventColor($state)),
                Tables\Columns\TextColumn::make('subject_type')
                    ->label('What')
                    ->state(fn (Activity $record) => self::subjectLabel($record))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('description')
                    ->searchable()
                    ->limit(60)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('properties.ip')
                    ->label('IP address')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('log_name')
                    ->label('Log')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->filters([
                SelectFilter::make('log_name')
                    ->label('Log')
                    ->options([
                        'audit' => 'Changes',
                        'auth' => 'Sign-ins',
                    ]),
                SelectFilter::make('event')
                    ->multiple()
                    ->options([
                        'created' => 'created',
                        'updated' => 'updated',
                        'deleted' => 'deleted',
                        'login' => 'login',
                        'logout' => 'logout',
                        'login_failed' => 'login_failed',
                        'mfa_failed' => 'mfa_failed',
                        'login_rate_limited' => 'login_rate_limited',
                        'password_reset' => 'password_reset',
                        'seeded' => 'seeded',
                        'sofa_synced' => 'sofa_synced',
                        'sofa_differs' => 'sofa_differs',
                    ]),
                SelectFilter::make('subject_type')
                    ->label('What')
                    ->options(self::SUBJECT_TYPES),
                SelectFilter::make('causer_id')
                    ->label('Who')
                    ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query) => $query
                            ->where('causer_type', (new User)->getMorphClass())
                            ->where('causer_id', $data['value']),
                    )),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')->label('When')->dateTime(),
                        TextEntry::make('causer.name')
                            ->label('Who')
                            ->state(fn (Activity $record) => self::causerLabel($record)),
                        TextEntry::make('event')->badge()->color(fn (?string $state) => self::eventColor($state)),
                        TextEntry::make('subject_type')
                            ->label('What')
                            ->state(fn (Activity $record) => self::subjectLabel($record))
                            ->placeholder('—'),
                        TextEntry::make('description')->columnSpanFull(),
                        TextEntry::make('log_name')->label('Log'),
                    ]),
                Section::make('Changes')
                    ->columns(2)
                    ->visible(fn (Activity $record) => filled($record->attribute_changes))
                    ->schema([
                        KeyValueEntry::make('old')
                            ->label('Before')
                            ->keyLabel('Attribute')
                            ->state(fn (Activity $record) => self::flatten($record->attribute_changes?->get('old')))
                            ->placeholder('—'),
                        KeyValueEntry::make('attributes')
                            ->label('After')
                            ->keyLabel('Attribute')
                            ->state(fn (Activity $record) => self::flatten($record->attribute_changes?->get('attributes')))
                            ->placeholder('—'),
                    ]),
                Section::make('Details')
                    ->visible(fn (Activity $record) => filled($record->properties))
                    ->schema([
                        KeyValueEntry::make('properties')
                            ->hiddenLabel()
                            ->keyLabel('Property')
                            ->state(fn (Activity $record) => self::flatten($record->properties)),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivities::route('/'),
            'view' => Pages\ViewActivity::route('/{record}'),
        ];
    }

    private static function subjectLabel(Activity $record): ?string
    {
        if (blank($record->subject_type)) {
            return null;
        }

        $label = self::SUBJECT_TYPES[$record->subject_type] ?? class_basename($record->subject_type);
        $name = $record->subject?->getAttribute('name');

        return filled($name)
            ? "{$label} “{$name}” (#{$record->subject_id})"
            : "{$label} #{$record->subject_id}";
    }

    private static function causerLabel(Activity $record): string
    {
        $via = $record->getProperty('via') ? " via {$record->getProperty('via')}" : '';

        if ($record->causer) {
            return "{$record->causer->getAttribute('name')} (#{$record->causer_id}){$via}";
        }

        if ($record->causer_id) {
            return "Deleted user #{$record->causer_id}{$via}";
        }

        if ($record->getProperty('via')) {
            return $record->getProperty('via');
        }

        return $record->getProperty('source') === 'console' ? 'Console / deployment' : 'Not signed in';
    }

    private static function eventColor(?string $event): string
    {
        return match ($event) {
            'created', 'login' => 'success',
            'updated', 'password_reset', 'seeded', 'sofa_synced', 'sofa_differs' => 'warning',
            'deleted', 'login_failed', 'mfa_failed', 'login_rate_limited' => 'danger',
            default => 'gray',
        };
    }

    /**
     * Turns attribute values into strings for display. Nested values (such as a
     * configuration's Nudge settings) are shown as JSON.
     *
     * @return array<string, string>
     */
    private static function flatten(Collection | array | null $values): array
    {
        return collect($values ?? [])
            ->map(fn ($value) => match (true) {
                is_null($value) => '(empty)',
                is_bool($value) => $value ? 'true' : 'false',
                is_scalar($value) => (string) $value,
                default => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            })
            ->all();
    }
}
