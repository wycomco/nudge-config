<?php

namespace App\Filament\Resources\MajorOperatingSystemResource\RelationManagers;

use Filament\Schemas\Schema;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Enums\DataSource;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Alignment;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class MinorOperatingSystemsRelationManager extends RelationManager
{
    protected static string $relationship = 'minorOperatingSystems';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('version')
                    ->required()
                    ->maxLength(255),
                Forms\Components\DatePicker::make('release_date')
                    ->required(),
                Forms\Components\TextInput::make('about_update_url')
                    ->required()
                    ->activeUrl()
                    ->maxLength(255),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('version')
            ->columns([
                Tables\Columns\TextColumn::make('version')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('release_date')
                    ->searchable()
                    ->date("Y-m-d")
                    ->sortable(),
                Tables\Columns\IconColumn::make('about_update_url')
                    ->icon('heroicon-o-globe-alt')
                    ->alignment(Alignment::Center)
                    ->color('info')
                    ->url(fn ($record) => $record->about_update_url)
                    ->openUrlInNewTab(),
                Tables\Columns\TextColumn::make('source')
                    ->badge()
                    ->formatStateUsing(fn (DataSource $state) => $state->label())
                    ->color(fn (DataSource $state) => $state->color())
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('source')
                    ->options(collect(DataSource::cases())->mapWithKeys(fn (DataSource $source) => [$source->value => $source->label()])),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('release_date', 'desc');
    }
}
