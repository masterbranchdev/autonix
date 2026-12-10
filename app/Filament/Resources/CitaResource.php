<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\CitaResource\Pages;
use App\Models\Cita;
use App\Services\Messaging\Zernio\ZernioService;
use App\Services\Sitio\NotificarClienteCita;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CitaResource extends Resource
{
    protected static ?string $model = Cita::class;

    protected static ?string $navigationGroup = 'Operación del Taller';

    protected static ?string $navigationLabel = 'Citas del Sitio Web';

    protected static ?string $modelLabel = 'Cita';

    protected static ?string $pluralModelLabel = 'Citas';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('taller_id', auth()->user()->taller_id)->with(['cliente', 'articulo']);
    }

    public static function canCreate(): bool
    {
        return false; // las citas las crea el visitante desde el sitio
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) auth()->user()?->taller?->sitio_activo && parent::shouldRegisterNavigation();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('inicia_at', 'asc')
            ->columns([
                Tables\Columns\TextColumn::make('inicia_at')->label('Fecha y hora')->dateTime('D d M Y, h:i A')->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('nombre')->label('Cliente')->searchable()
                    ->description(fn (Cita $c): string => $c->telefono),
                Tables\Columns\TextColumn::make('correo')->label('Correo')->toggleable()->copyable(),
                Tables\Columns\IconColumn::make('cliente_id')->label('Registrado')->boolean()
                    ->tooltip('Coincide con un cliente ya registrado (por teléfono). Verifica antes de confirmar.')
                    ->state(fn (Cita $c): bool => $c->cliente_id !== null),
                Tables\Columns\TextColumn::make('servicio')->label('Servicio')
                    ->state(fn (Cita $c): string => $c->es_diagnostico ? 'Diagnóstico' : (string) ($c->articulo?->nombre ?? '—')),
                Tables\Columns\TextColumn::make('vehiculo')->label('Vehículo')
                    ->state(fn (Cita $c): string => trim("{$c->vehiculo_marca} {$c->vehiculo_modelo} {$c->vehiculo_anio} ".($c->vehiculo_placas ? "({$c->vehiculo_placas})" : '')) ?: '—'),
                Tables\Columns\TextColumn::make('estatus')->badge()->color(fn (string $state): string => match ($state) {
                    'Confirmada' => 'success', 'Pendiente' => 'warning', 'Completada' => 'info', default => 'gray',
                }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('estatus')->options(array_combine(Cita::ESTATUS, Cita::ESTATUS)),
                Tables\Filters\Filter::make('proximas')->label('Próximas')->default()
                    ->query(fn (Builder $q): Builder => $q->where('inicia_at', '>=', now()->startOfDay())),
            ])
            ->actions([
                Tables\Actions\Action::make('confirmar')->label('Confirmar')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Cita $c): bool => $c->estatus === 'Pendiente')
                    ->action(function (Cita $c): void {
                        $c->update(['estatus' => 'Confirmada']);

                        try {
                            app(NotificarClienteCita::class)->enviar($c->load('taller', 'articulo'));
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }),
                Tables\Actions\Action::make('guardar_correo')->label('Guardar correo en el cliente')->icon('heroicon-o-envelope')->color('info')
                    ->requiresConfirmation()
                    ->modalDescription('El correo lo escribió el visitante y no está verificado. Guárdalo solo si confirmaste con el cliente que es suyo; a él se enviarán órdenes e inspecciones.')
                    ->visible(fn (Cita $c): bool => filled($c->correo) && $c->cliente !== null && blank($c->cliente->correo))
                    ->action(fn (Cita $c) => $c->cliente->update(['correo' => $c->correo])),
                Tables\Actions\Action::make('cancelar')->label('Cancelar')->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                    ->visible(fn (Cita $c): bool => in_array($c->estatus, Cita::ESTATUS_ACTIVOS, true))
                    ->action(fn (Cita $c) => $c->update(['estatus' => 'Cancelada'])),
                Tables\Actions\Action::make('completar')->label('Completada')->icon('heroicon-o-check-badge')
                    ->visible(fn (Cita $c): bool => $c->estatus === 'Confirmada')
                    ->action(function (Cita $c): void {
                        $c->update(['estatus' => 'Completada']);
                        $c->aplicarCorreoAlCliente();
                    }),
                Tables\Actions\Action::make('no_asistio')->label('No asistió')->icon('heroicon-o-user-minus')->color('gray')
                    ->visible(fn (Cita $c): bool => $c->estatus === 'Confirmada')
                    ->action(fn (Cita $c) => $c->update(['estatus' => 'No asistió'])),
                Tables\Actions\Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                    ->url(fn (Cita $c): ?string => ($tel = ZernioService::normalizePhone($c->telefono)) ? 'https://wa.me/'.$tel : null)
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCitas::route('/'),
        ];
    }
}
