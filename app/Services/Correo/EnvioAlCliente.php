<?php

declare(strict_types=1);

namespace App\Services\Correo;

use App\Mail\ServicioClienteMail;
use App\Models\OrdenServicio;
use Closure;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * "Enviar por correo": acción manual que acompaña a los botones de WhatsApp (que no cambian). Solo aparece si el
 * cliente tiene un correo configurado; nunca se envía a un correo que el taller no haya guardado en el cliente.
 */
final class EnvioAlCliente
{
    public static function correoDe(?OrdenServicio $orden): ?string
    {
        $correo = trim((string) $orden?->vehiculo?->cliente?->correo);

        return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false ? $correo : null;
    }

    /**
     * @param  Closure(Model): ?OrdenServicio  $ordenDe  cómo llegar a la orden desde el registro de la tabla
     * @param  Closure(Model): bool|null  $visible  regla extra de visibilidad
     */
    public static function accion(string $tipo, string $etiqueta, Closure $ordenDe, ?Closure $visible = null): Action
    {
        return Action::make("correo_{$tipo}")
            ->label($etiqueta)
            ->icon('heroicon-o-envelope')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading($etiqueta)
            ->modalDescription(fn (Model $record): string => 'Se enviará a '.(self::correoDe($ordenDe($record)) ?? '—').'.')
            ->visible(fn (Model $record): bool => self::correoDe($ordenDe($record)) !== null && ($visible === null || $visible($record)))
            ->action(function (Model $record) use ($tipo, $ordenDe): void {
                $orden = $ordenDe($record);
                $correo = self::correoDe($orden);

                if ($correo === null) {
                    return;
                }

                try {
                    Mail::to($correo)->send(new ServicioClienteMail($orden, $tipo));
                    Notification::make()->success()->title('Correo enviado')->body("Se envió a {$correo}.")->send();
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('No se pudo enviar el correo')->body('Revisa la configuración de correo e intenta de nuevo.')->send();
                }
            });
    }
}
