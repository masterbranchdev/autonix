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
            ->groups([
                Tables\Grouping\Group::make('inicia_at')->label('Día')
                    ->getKeyFromRecordUsing(fn (Cita $c): string => $c->inicia_at->toDateString())
                    ->groupQueryUsing(fn ($query) => $query->groupByRaw('date(citas.inicia_at)'))
                    ->orderQueryUsing(fn ($query, string $direction) => $query->orderByRaw("date(citas.inicia_at) {$direction}"))
                    ->scopeQueryByKeyUsing(fn ($query, string $key) => $query->whereDate('citas.inicia_at', $key))
                    ->getTitleFromRecordUsing(fn (Cita $c): string => ucfirst($c->inicia_at->locale('es')->isoFormat('dddd D [de] MMMM'))),
            ])
            ->defaultGroup('inicia_at')
            ->groupsOnly(false)
            ->columns([
                Tables\Columns\Layout\Split::make([
                    Tables\Columns\TextColumn::make('inicia_at')->label('Hora')->dateTime('h:i A')->sortable()->weight('bold')->size('lg')
                        ->grow(false),
                    Tables\Columns\Layout\Stack::make([
                        Tables\Columns\TextColumn::make('nombre')->searchable()->weight('bold')
                            ->icon(fn (Cita $c): ?string => $c->cliente_id ? 'heroicon-m-check-badge' : null)->iconColor('success'),
                        Tables\Columns\TextColumn::make('telefono')->searchable()->color('gray')->size('sm'),
                    ]),
                    Tables\Columns\Layout\Stack::make([
                        Tables\Columns\TextColumn::make('servicio')
                            ->state(fn (Cita $c): string => $c->es_diagnostico ? 'Diagnóstico' : (string) ($c->articulo?->nombre ?? '—')),
                        Tables\Columns\TextColumn::make('vehiculo')->color('gray')->size('sm')
                            ->state(fn (Cita $c): string => trim("{$c->vehiculo_marca} {$c->vehiculo_modelo} {$c->vehiculo_anio} ".($c->vehiculo_placas ? "({$c->vehiculo_placas})" : '')) ?: 'Sin vehículo'),
                    ]),
                    Tables\Columns\TextColumn::make('estatus')->badge()->grow(false)->color(fn (string $state): string => match ($state) {
                        'Confirmada' => 'success', 'Pendiente' => 'warning', 'Completada' => 'info', default => 'gray',
                    }),
                ])->from('md'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('estatus')->options(array_combine(Cita::ESTATUS, Cita::ESTATUS)),
                Tables\Filters\Filter::make('proximas')->label('Próximas')->default()
                    ->query(fn (Builder $q): Builder => $q->where('inicia_at', '>=', now()->startOfDay())),
            ])
            ->actions([
                Tables\Actions\Action::make('confirmar')->label('Confirmar')->icon('heroicon-o-check')->color('success')->button()->size('sm')
                    ->visible(fn (Cita $c): bool => $c->estatus === 'Pendiente')
                    ->action(function (Cita $c): void {
                        $c->update(['estatus' => 'Confirmada']);
                        $c->aplicarCorreoAlCliente();

                        try {
                            app(NotificarClienteCita::class)->enviar($c->load('taller', 'articulo'));
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }),
                Tables\Actions\Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->color('success')->outlined()->button()->size('sm')
                    ->url(fn (Cita $c): ?string => ($tel = ZernioService::normalizePhone($c->telefono)) ? 'https://wa.me/'.$tel : null)
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('cancelar')->label('Cancelar')->icon('heroicon-o-x-mark')->color('danger')->outlined()->button()->size('sm')->requiresConfirmation()
                    ->visible(fn (Cita $c): bool => in_array($c->estatus, Cita::ESTATUS_ACTIVOS, true))
                    ->action(function (Cita $c): void {
                        $eraPendiente = $c->estatus === 'Pendiente';
                        $c->update(['estatus' => 'Cancelada']);

                        try {
                            app(NotificarClienteCita::class)->enviarCancelacion($c, $eraPendiente);
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCitas::route('/'),
        ];
    }
}
