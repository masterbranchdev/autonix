<?php

declare(strict_types=1);

namespace App\Services\Messaging\Zernio;

use App\Models\Taller;
use RuntimeException;

/** Envío de alto nivel: resuelve la cuenta de WhatsApp del taller y manda la plantilla del recordatorio. */
class ZernioService
{
    public function __construct(private readonly ZernioClient $client) {}

    /**
     * @param  list<string>  $params  Variables de la plantilla en orden.
     * @param  string  $idempotencyKey  Determinística (p. ej. "recordatorio-{id}") para que los reintentos del job no dupliquen.
     * @return array{messageId: ?string, conversationId: ?string}
     */
    public function sendReminderTemplate(Taller $taller, string $phone, array $params, string $idempotencyKey): array
    {
        $accountId = $this->accountId($taller);
        $to = self::normalizePhone($phone);

        if ($to === null) {
            throw new RuntimeException('Teléfono inválido para WhatsApp.');
        }

        $data = $this->client->startTemplateConversation(
            $accountId,
            $to,
            (string) config('services.zernio.template_recordatorio'),
            (string) config('services.zernio.template_language'),
            $params,
            $idempotencyKey,
        );

        return ['messageId' => $data['messageId'] ?? null, 'conversationId' => $data['conversationId'] ?? null];
    }

    /** Solo dígitos con lada. Un número de 10 dígitos se asume mexicano (52). */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) === 10) {
            return '52'.$digits;
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    private function accountId(Taller $taller): string
    {
        if (filled($taller->zernio_account_id)) {
            return $taller->zernio_account_id;
        }

        if (blank($taller->zernio_profile_id)) {
            throw new RuntimeException('El taller no tiene Zernio Profile ID.');
        }

        foreach ($this->client->accounts($taller->zernio_profile_id) as $account) {
            if (($account['platform'] ?? null) === 'whatsapp' && filled($account['_id'] ?? $account['id'] ?? null)) {
                $id = (string) ($account['_id'] ?? $account['id']);
                $taller->update(['zernio_account_id' => $id]);

                return $id;
            }
        }

        throw new RuntimeException('El profile de Zernio no tiene una cuenta de WhatsApp conectada.');
    }
}
