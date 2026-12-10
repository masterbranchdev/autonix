<?php

declare(strict_types=1);

namespace App\Services\Messaging\Zernio;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente REST delgado de Zernio (https://docs.zernio.com). Una API key de plataforma, un profile por taller.
 * Usa la API v1, documentada completa para plantillas de WhatsApp.
 */
final class ZernioClient
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly ?string $baseUrl = null,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function accounts(?string $profileId = null): array
    {
        return $this->get('accounts', array_filter(['profileId' => $profileId]))['accounts'] ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function profiles(): array
    {
        return $this->get('profiles')['profiles'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function createProfile(string $name): array
    {
        return $this->post('profiles', ['name' => $name])['profile'] ?? [];
    }

    /**
     * URL OAuth para conectar un canal (`whatsapp`, `instagram`, `facebook`) a un profile.
     *
     * @return array{authUrl: string, state: string}
     */
    public function connectUrl(string $platform, string $profileId, string $redirectUrl): array
    {
        /** @var array{authUrl: string, state: string} */
        return $this->get("connect/{$platform}", ['profileId' => $profileId, 'redirect_url' => $redirectUrl]);
    }

    /**
     * @return bool false si Zernio ya no tenía la cuenta
     */
    public function disconnectAccount(string $accountId): bool
    {
        $response = $this->request()->delete("accounts/{$accountId}");

        if ($response->status() === 404) {
            return false;
        }

        $response->throw();

        return true;
    }

    /**
     * Registra el webhook de la plataforma (una sola vez).
     *
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function registerWebhook(string $url, string $secret, array $events = [
        'message.sent', 'message.delivered', 'message.read', 'message.failed', 'account.connected', 'account.disconnected',
    ]): array {
        return $this->post('webhooks/settings', [
            'name' => 'Autonix',
            'url' => $url,
            'secret' => $secret,
            'events' => $events,
        ]);
    }

    /**
     * Envía una plantilla aprobada a un número SIN conversación previa (lo único que WhatsApp acepta fuera de la ventana de 24 h).
     * `$participantId`: solo dígitos con lada de país, sin "+". `$params` llena {{1}}, {{2}}... en orden.
     *
     * @param  list<string>  $params
     * @return array{messageId?: string, conversationId?: string, participantId?: string}
     */
    public function startTemplateConversation(string $accountId, string $participantId, string $templateName, string $language, array $params = [], ?string $idempotencyKey = null): array
    {
        $body = [
            'accountId' => $accountId,
            'participantId' => $participantId,
            'templateName' => $templateName,
            'templateLanguage' => $language,
        ];

        if ($params !== []) {
            $body['templateParams'] = array_values($params);
        }

        $response = $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()])
            ->post('inbox/conversations', $body)
            ->throw()
            ->json() ?? [];

        return $response['data'] ?? [];
    }

    /**
     * Manda la plantilla a Meta para revisión (queda PENDING; puede tardar hasta 24 h).
     *
     * @param  list<string>  $examples  Un valor de ejemplo por cada {{n}}.
     * @return array<string, mixed>
     */
    public function createTemplate(string $accountId, string $name, string $category, string $language, string $bodyText, array $examples = []): array
    {
        $body = ['type' => 'body', 'text' => $bodyText];

        if ($examples !== []) {
            $body['example'] = ['body_text' => [$examples]];
        }

        return $this->post('whatsapp/templates', [
            'accountId' => $accountId,
            'name' => $name,
            'category' => $category,
            'language' => $language,
            'components' => [$body],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function templates(string $accountId, ?string $name = null): array
    {
        return $this->get('whatsapp/templates', array_filter(['accountId' => $accountId, 'name' => $name]))['templates'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->request()->get($path, $query)->throw()->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function post(string $path, array $data): array
    {
        return $this->request()->post($path, $data)->throw()->json() ?? [];
    }

    private function request(): PendingRequest
    {
        $key = $this->apiKey ?? config('services.zernio.api_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('ZERNIO_API_KEY is not configured.');
        }

        $base = $this->baseUrl ?? config('services.zernio.base_url', 'https://zernio.com/api');

        return Http::withToken($key)
            ->acceptJson()
            ->timeout(15)
            ->baseUrl(rtrim((string) $base, '/').'/v1/');
    }
}
