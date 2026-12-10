<?php

declare(strict_types=1);

namespace App\Services\Messaging\Zernio;

use App\Models\Recordatorio;
use App\Models\Taller;

/** Enruta un evento verificado de Zernio. Seguro de correr dos veces con el mismo evento. */
class ZernioWebhookProcessor
{
    /** Evento de Zernio => estado guardado. Los estados solo avanzan, nunca retroceden. */
    private const STATES = [
        'message.sent' => 'enviado',
        'message.delivered' => 'entregado',
        'message.read' => 'leido',
        'message.failed' => 'fallido',
    ];

    private const RANK = ['enviado' => 1, 'entregado' => 2, 'leido' => 3, 'fallido' => 4];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(array $payload): void
    {
        if (($payload['test'] ?? false) === true) {
            return;
        }

        $event = $payload['event'] ?? null;

        if (is_string($event) && isset(self::STATES[$event])) {
            $this->receipt($payload, self::STATES[$event]);

            return;
        }

        if (in_array($event, ['account.disconnected', 'account.connected'], true)) {
            $this->connection($payload);
        }

        // Todo lo demás (mensajes entrantes, etc.) no aplica a Autonix.
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function receipt(array $payload, string $estado): void
    {
        // Nos interesan solo los mensajes salientes que nosotros enviamos (con su id guardado).
        if (($payload['message']['direction'] ?? 'outgoing') !== 'outgoing') {
            return;
        }

        $ids = array_values(array_filter([
            $payload['message']['platformMessageId'] ?? null,
            $payload['message']['id'] ?? null,
        ], fn (mixed $id): bool => is_string($id) && $id !== ''));

        if ($ids === []) {
            return;
        }

        $recordatorio = Recordatorio::whereIn('whatsapp_message_id', $ids)->first();

        if ($recordatorio === null) {
            return;
        }

        $actual = self::RANK[$recordatorio->whatsapp_estado] ?? 0;

        // Un "delivered" que llega tarde no pisa un "read"; un fallo siempre se registra.
        if (self::RANK[$estado] <= $actual && $estado !== 'fallido') {
            return;
        }

        $error = $payload['error'] ?? null;

        $recordatorio->update([
            'whatsapp_estado' => $estado,
            'whatsapp_estado_at' => now(),
            'whatsapp_error' => $estado === 'fallido' && is_array($error)
                ? mb_substr(trim(($error['code'] ?? '').' '.($error['title'] ?? $error['message'] ?? '')), 0, 255)
                : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function connection(array $payload): void
    {
        $accountId = $payload['account']['accountId'] ?? $payload['account']['id'] ?? null;
        $taller = is_string($accountId) ? Taller::where('zernio_account_id', $accountId)->first() : null;

        if ($taller === null) {
            return;
        }

        if ($payload['event'] === 'account.connected') {
            $taller->update(['zernio_necesita_reconexion' => false]);

            return;
        }

        // Una desconexión hecha a propósito no es un problema; una involuntaria exige reconectar.
        if (($payload['account']['disconnectionType'] ?? null) === 'unintentional') {
            $taller->update(['zernio_necesita_reconexion' => true]);
        }
    }
}
