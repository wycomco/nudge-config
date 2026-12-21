<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\MajorOperatingSystemResource\Pages;
use App\Filament\Resources\MajorOperatingSystemResource\RelationManagers;
use App\Enums\DataSource;
use App\Models\MajorOperatingSystem;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class MajorOperatingSystemResource extends Resource
{
    protected static ?string $model = MajorOperatingSystem::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->autofocus(),
                Forms\Components\TextInput::make('version')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('major_upgrade_app_path')
                    ->required(),
                Forms\Components\TextInput::make('about_update_url')
                    ->label('About update URL')
                    ->url()
                    ->maxLength(255),
                Forms\Components\Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Only active major versions are targeted. The SOFA sync adds new major versions inactive.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('version')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),
                Tables\Columns\TextColumn::make('source')
                    ->badge()
                    ->formatStateUsing(fn (DataSource $state) => $state->label())
                    ->color(fn (DataSource $state) => $state->color()),
                Tables\Columns\TextColumn::make('minor_operating_systems_count')
                    ->label('Minor OS')
                    ->counts('minorOperatingSystems')
                    ->sortable(),
                Tables\Columns\TextColumn::make('minor_operating_systems_max_release_date')->max('minorOperatingSystems', 'release_date')
                    ->label('Latest release')
                    ->date("Y-m-d")
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->defaultSort('name', 'desc')
            ->persistSortInSession()
            ->recordActions([
                self::approveAction(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Activates a major version that the SOFA sync added inactive.
     */
    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (MajorOperatingSystem $record) => ! $record->is_active)
            ->modalHeading(fn (MajorOperatingSystem $record) => "Approve {$record->name}")
            ->modalDescription('Once approved, configurations without a maximum major version target this version as soon as its first release is older than their deferral days. Check the installer path and the URL first.')
            ->fillForm(fn (MajorOperatingSystem $record) => $record->only(['major_upgrade_app_path', 'about_update_url']))
            ->schema([
                Forms\Components\TextInput::make('major_upgrade_app_path')
                    ->required(),
                Forms\Components\TextInput::make('about_update_url')
                    ->label('About update URL')
                    ->url()
                    ->required(),
            ])
            ->modalSubmitActionLabel('Approve')
            ->action(function (MajorOperatingSystem $record, array $data) {
                $record->update([...$data, 'is_active' => true]);

                Notification::make()->success()->title("{$record->name} is active")->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\MinorOperatingSystemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMajorOperatingSystems::route('/'),
            'create' => Pages\CreateMajorOperatingSystem::route('/create'),
            'edit' => Pages\EditMajorOperatingSystem::route('/{record}/edit'),
        ];
    }
}
