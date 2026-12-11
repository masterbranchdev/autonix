<?php

namespace App\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use App\Models\ItinerarioCita;
use Filament\Tables\Grouping\Group;

class AgendaNativaWidget extends BaseWidget
{
    // Ocupamos todo el ancho del panel
    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(ItinerarioCita::proximas((int) auth()->user()->taller_id))
            ->defaultSort('inicia_at')
            ->heading('🗓️ Itinerario de Citas Confirmadas')
            ->description('Listado de clientes programados para ingresar al taller en los próximos días, incluidas las citas del sitio web.')

            // LA MAGIA: Agrupamos las filas visualmente por día
            ->defaultGroup(
                Group::make('inicia_at')
                    ->label('Citas para el día')
                    ->date('l, d \d\e F \d\e Y') // Formato elegante (Ej. Monday, 10 de July de 2026)
                    ->collapsible()
            )
            ->columns([
                Tables\Columns\TextColumn::make('inicia_at')
                    ->label('Hora')
                    ->time('h:i A')
                    ->badge()
                    ->color('primary')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('cliente')
                    ->label('Cliente')
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (ItinerarioCita $record) => $record->nota)
                    ->icon(fn (ItinerarioCita $record) => $record->nota ? 'heroicon-m-chat-bubble-oval-left-ellipsis' : null)
                    ->wrap(),

                Tables\Columns\TextColumn::make('placas')
                    ->label('Vehículo')
                    ->description(fn (ItinerarioCita $record) => $record->vehiculo)
                    ->searchable(),

                Tables\Columns\TextColumn::make('servicio')
                    ->label('Servicio Programado')
                    ->wrap()
                    ->description(fn (ItinerarioCita $record) => $record->nota_interna)
                    ->icon(fn (ItinerarioCita $record) => $record->nota_interna ? 'heroicon-m-clipboard-document-list' : null),

                Tables\Columns\TextColumn::make('origen')
                    ->label('Origen')
                    ->badge()
                    ->formatStateUsing(fn (string $state, ItinerarioCita $record) => $state === ItinerarioCita::ORIGEN_SITIO
                        ? 'Sitio web · '.$record->estatus
                        : 'Seguimiento')
                    ->color(fn (string $state) => $state === ItinerarioCita::ORIGEN_SITIO ? 'info' : 'gray'),
            ])
            ->actions([
                // Botón de WhatsApp especializado en confirmación de asistencia
                Tables\Actions\Action::make('whatsapp_recordatorio')
                    ->label('Recordar Cita')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->color('success')
                    ->visible(fn (ItinerarioCita $record) => preg_replace('/\D/', '', (string) $record->telefono) !== '')
                    ->url(function (ItinerarioCita $record) {
                        $taller = auth()->user()->taller;

                        $telefono = preg_replace('/[^0-9]/', '', (string) $record->telefono);
                        if (strlen($telefono) == 10) { $telefono = '52' . $telefono; }

                        $nombre = trim((string) $record->cliente);
                        $hora = $record->inicia_at->format('h:i A');
                        $fecha = $record->inicia_at->isToday() ? 'el día de hoy' : 'el ' . $record->inicia_at->format('d/m/Y');

                        $nombreTaller = $taller->nombre_comercial ?? 'tu taller de confianza';
                        $domicilio = $taller->domicilio ?? 'nuestras instalaciones';

                        // Mensaje diseñado para que el cliente no falte a su cita
                        $mensaje = "¡Hola *{$nombre}*! 👨‍🔧 Te saludamos de *{$nombreTaller}*. Solo pasamos a confirmarte que tenemos todo listo para recibir tu vehículo {$fecha} a las *{$hora}* en *{$domicilio}*. ¡Te esperamos!";

                        return 'https://api.whatsapp.com/send?phone=' . $telefono . '&text=' . urlencode($mensaje);
                    })
                    ->openUrlInNewTab(),

                // Botón para acceder rápido a los detalles si el asesor necesita leer las notas
                Tables\Actions\Action::make('ver_detalles')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (ItinerarioCita $record) => $record->origen === ItinerarioCita::ORIGEN_SITIO
                        ? \App\Filament\Resources\CitaResource::getUrl('index')
                        : \App\Filament\Resources\RecordatorioResource::getUrl('edit', ['record' => $record->origen_id])),
            ]);
    }
}
