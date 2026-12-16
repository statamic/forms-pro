<?php

namespace Tests\Payments;

use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

trait FakesStripe
{
    protected FakeStripeHttpClient $stripe;

    protected function setUpFakesStripe(): void
    {
        config()->set('statamic.editions.pro', true);

        config()->set('statamic.forms-pro.payments.stripe', [
            'key' => 'pk_test_123',
            'secret' => 'sk_test_123',
            'webhook_secret' => 'whsec_123',
        ]);

        ApiRequestor::setHttpClient($this->stripe = new FakeStripeHttpClient);
    }

    protected function tearDownFakesStripe(): void
    {
        ApiRequestor::setHttpClient(null);
    }
}

class FakeStripeHttpClient implements ClientInterface
{
    public array $requests = [];

    public array $paymentIntents = [];

    private int $count = 0;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);

        parse_str((string) parse_url($absUrl, PHP_URL_QUERY), $query);

        $idempotencyKey = collect($headers)->first(fn ($header) => Str::startsWith($header, 'Idempotency-Key: '));

        $this->requests[] = [
            'method' => $method,
            'path' => $path,
            'params' => $params ?: $query,
            'idempotency_key' => $idempotencyKey ? Str::after($idempotencyKey, 'Idempotency-Key: ') : null,
        ];

        return [json_encode($this->respond($method, $path, $params ?: $query)), 200, []];
    }

    private function respond(string $method, string $path, array $params): array
    {
        if ($method === 'post' && $path === '/v1/payment_intents') {
            $id = 'pi_fake_'.++$this->count;

            return $this->paymentIntents[$id] = [
                'id' => $id,
                'object' => 'payment_intent',
                'amount' => (int) $params['amount'],
                'currency' => $params['currency'],
                'status' => 'requires_payment_method',
                'client_secret' => "{$id}_secret_abc",
                'metadata' => $params['metadata'] ?? [],
                'payment_method' => null,
                'last_payment_error' => null,
            ];
        }

        if (preg_match('#^/v1/payment_intents/(\w+)/cancel$#', $path, $matches)) {
            return $this->paymentIntents[$matches[1]] = [...$this->paymentIntents[$matches[1]], 'status' => 'canceled'];
        }

        if ($method === 'get' && preg_match('#^/v1/payment_intents/(\w+)$#', $path, $matches)) {
            return $this->paymentIntents[$matches[1]];
        }

        if ($method === 'post' && $path === '/v1/refunds') {
            return ['id' => 're_fake', 'object' => 'refund', 'payment_intent' => $params['payment_intent'], 'status' => 'succeeded'];
        }

        Assert::fail("Unexpected Stripe request: {$method} {$path}");
    }

    public function paymentIntentSucceeds(string $id, string $method = 'card'): void
    {
        $this->paymentIntents[$id] = [
            ...$this->paymentIntents[$id],
            'status' => 'succeeded',
            'payment_method' => ['id' => 'pm_fake', 'object' => 'payment_method', 'type' => $method],
        ];
    }

    public function paymentIntentFails(string $id, string $message, string $method = 'card'): void
    {
        $this->paymentIntents[$id] = [
            ...$this->paymentIntents[$id],
            'status' => 'requires_payment_method',
            'last_payment_error' => [
                'type' => 'card_error',
                'message' => $message,
                'payment_method' => ['id' => 'pm_fake', 'object' => 'payment_method', 'type' => $method],
            ],
        ];
    }

    public function paymentIntentIsProcessing(string $id): void
    {
        $this->paymentIntents[$id] = [...$this->paymentIntents[$id], 'status' => 'processing'];
    }

    public function requestsTo(string $method, string $path): array
    {
        return collect($this->requests)
            ->filter(fn ($request) => $request['method'] === $method && Str::is($path, $request['path']))
            ->values()
            ->all();
    }
}
