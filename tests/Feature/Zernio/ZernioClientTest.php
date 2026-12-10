<?php

namespace Tests\Feature\Zernio;

use App\Services\Messaging\Zernio\ZernioClient;
use App\Services\Messaging\Zernio\ZernioSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ZernioClientTest extends TestCase
{
    public function test_sends_bearer_token_base_url_and_idempotency_key(): void
    {
        Http::fake(['zernio.test/api/v1/inbox/conversations' => Http::response(['data' => ['messageId' => 'wamid.1', 'conversationId' => 'c1']], 201)]);

        $data = (new ZernioClient('k123', 'https://zernio.test/api/'))
            ->startTemplateConversation('acc1', '5219931017178', 'tpl', 'es_MX', ['Ana', '132,000'], 'recordatorio-9');

        $this->assertSame('wamid.1', $data['messageId']);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://zernio.test/api/v1/inbox/conversations'
            && $r->hasHeader('Authorization', 'Bearer k123')
            && $r->hasHeader('Idempotency-Key', 'recordatorio-9')
            && $r['accountId'] === 'acc1'
            && $r['participantId'] === '5219931017178'
            && $r['templateName'] === 'tpl'
            && $r['templateLanguage'] === 'es_MX'
            && $r['templateParams'] === ['Ana', '132,000']);
    }

    public function test_throws_without_api_key(): void
    {
        config(['services.zernio.api_key' => null]);

        $this->expectException(RuntimeException::class);
        (new ZernioClient)->profiles();
    }

    public function test_signature_valid_invalid_previous_and_no_secret(): void
    {
        $body = '{"event":"message.sent"}';
        $sig = hash_hmac('sha256', $body, 'new');

        $this->assertTrue(ZernioSignature::isValidForAny($body, $sig, ['new', null]));
        $this->assertTrue(ZernioSignature::isValidForAny($body, hash_hmac('sha256', $body, 'old'), ['new', 'old']));
        $this->assertTrue(ZernioSignature::isValidForAny($body, strtoupper($sig), ['new']));
        $this->assertFalse(ZernioSignature::isValidForAny($body, 'bad', ['new']));
        $this->assertFalse(ZernioSignature::isValidForAny($body, $sig, []));
        $this->assertFalse(ZernioSignature::isValidForAny($body, $sig, [null, '']));
        $this->assertFalse(ZernioSignature::isValidForAny($body, null, ['new']));
    }

    #[DataProvider('phones')]
    public function test_normalize_phone(?string $in, ?string $out): void
    {
        $this->assertSame($out, \App\Services\Messaging\Zernio\ZernioService::normalizePhone($in));
    }

    public static function phones(): array
    {
        return [['993 101 71 78', '529931017178'], ['+52 993 101 7178', '529931017178'], ['123', null], [null, null]];
    }
}
