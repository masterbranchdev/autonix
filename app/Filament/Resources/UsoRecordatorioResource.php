<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UsoRecordatorioResource\Pages;
use App\Models\UsoRecordatorio;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Reporte para el super admin: mensajes, costo estimado y margen del Plus de recordatorios por taller y mes. */
class UsoRecordatorioResource extends Resource
{
    protected static ?string $model = UsoRecordatorio::class;

    protected static ?string $navigationGroup = '🚀 Autonix SaaS';
    protected static ?string $modelLabel = 'Uso de Recordatorios';
    protected static ?string $pluralModelLabel = 'Uso de Recordatorios';
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('super_admin');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('taller'))
            ->defaultSort('periodo', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('periodo')->label('Mes')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('taller.nombre_comercial')->label('Taller')->searchable(),
                Tables\Columns\TextColumn::make('mensajes')
                    ->label('Mensajes / Tope')
                    ->formatStateUsing(fn ($state, UsoRecordatorio $r) => "{$state} / {$r->taller->tope_mensajes_mensual}")
                    ->badge()
                    ->color(fn ($state, UsoRecordatorio $r) => $r->taller->tope_mensajes_mensual > 0
                        && $state / $r->taller->tope_mensajes_mensual * 100 >= config('recordatorios.alerta_porcentaje') ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('costo')
                    ->label('Costo est.')
                    ->state(fn (UsoRecordatorio $r) => $r->costoEstimado())
                    ->money('MXN'),
                Tables\Columns\TextColumn::make('cobro')
                    ->label('Cobrado')
                    ->state(fn (UsoRecordatorio $r) => (float) $r->taller->recordatorios_precio)
                    ->money('MXN'),
                Tables\Columns\TextColumn::make('margen')
                    ->label('Margen')
                    ->state(fn (UsoRecordatorio $r) => (float) $r->taller->recordatorios_precio - $r->costoEstimado())
                    ->money('MXN')
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('periodo')
                    ->options(fn () => UsoRecordatorio::query()->distinct()->orderByDesc('periodo')->pluck('periodo', 'periodo')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsoRecordatorios::route('/')];
    }
}
