<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private string $apiKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->apiKey = config('paymock.api_key');
    }

    private function request(array $overrides = [], ?string $key = 'attempt-001')
    {
        return $this->withHeaders(array_filter([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Idempotency-Key' => $key,
        ]))->postJson('/payments', array_merge([
            'amount' => 1500.00,
            'method' => 'card',
            'callback_url' => 'http://concert/webhooks/paymock',
            'return_url' => 'http://concert/bookings/1/payment-return',
            'metadata' => ['payment_intent_id' => 10, 'payment_attempt_id' => 11],
        ], $overrides));
    }

    public function test_can_create_card_payment_at_documented_path(): void
    {
        $response = $this->request();

        $response->assertCreated()->assertJsonStructure([
            'id', 'amount', 'currency', 'method', 'status', 'checkout_url',
            'return_url', 'expires_at', 'created_at', 'metadata',
        ])->assertJsonPath('status', 'PENDING')
            ->assertJsonPath('metadata.payment_attempt_id', 11)
            ->assertJsonMissingPath('payment_id')
            ->assertJsonMissingPath('booking_ref');

        $this->assertDatabaseHas('payments', [
            'idempotency_key' => 'attempt-001',
            'status' => 'PENDING',
        ]);
    }

    public function test_hosted_checkout_displays_the_merchant_order_code(): void
    {
        $payment = Payment::create([
            'order_ref' => 'gw_internal_reference',
            'amount' => 1500,
            'method' => 'card',
            'status' => 'PENDING',
            'callback_url' => 'http://concert/webhooks/paymock',
            'idempotency_key' => 'merchant-order-code',
            'metadata' => ['order_code' => 'ORD-C000012-000005'],
        ]);

        $this->get(route('checkout.show', $payment->public_id))
            ->assertOk()
            ->assertSeeText('ORD-C000012-000005')
            ->assertDontSeeText('gw_internal_reference');
    }

    public function test_hosted_checkout_does_not_show_gateway_reference_as_order_code(): void
    {
        $payment = Payment::create([
            'order_ref' => 'gw_legacy_internal_reference',
            'amount' => 1500,
            'method' => 'card',
            'status' => 'PENDING',
            'callback_url' => 'http://concert/webhooks/paymock',
            'idempotency_key' => 'legacy-payment-without-order-code',
            'metadata' => ['booking_ref' => 'BKG-LEGACY'],
        ]);

        $this->get(route('checkout.show', $payment->public_id))
            ->assertOk()
            ->assertSeeText('Order Code:')
            ->assertDontSeeText('gw_legacy_internal_reference');
    }

    public function test_promptpay_returns_only_promptpay_urls(): void
    {
        $response = $this->request(['method' => 'promptpay'], 'attempt-002');

        $response->assertCreated()
            ->assertJsonPath('method', 'promptpay')
            ->assertJsonStructure(['qrcode_url', 'bank_simulator_url'])
            ->assertJsonMissingPath('checkout_url');
    }

    public function test_same_idempotency_key_returns_same_attempt(): void
    {
        $first = $this->request([], 'same-attempt');
        $second = $this->request([], 'same-attempt');

        $first->assertCreated();
        $second->assertCreated()->assertJsonPath('id', $first->json('id'));
        $this->assertSame(1, Payment::count());
    }

    public function test_no_idempotency_key_creates_new_attempt(): void
    {
        $first = $this->request([], null);
        $second = $this->request([], null);

        $first->assertCreated();
        $second->assertCreated();
        $this->assertNotSame($first->json('id'), $second->json('id'));
        $this->assertSame(2, Payment::count());
    }

    public function test_can_query_and_cancel_at_documented_paths(): void
    {
        $payment = Payment::create([
            'order_ref' => 'gw_test', 'amount' => 800, 'method' => 'card',
            'status' => 'PENDING', 'callback_url' => 'http://test/cb',
            'idempotency_key' => 'query-cancel',
        ]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->getJson('/payments/' . $payment->public_id)
            ->assertOk()->assertJsonPath('id', $payment->public_id);

        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->postJson('/payments/' . $payment->public_id . '/cancel')
            ->assertOk()->assertJsonPath('failure_code', 'cancelled');
    }

    public function test_v1_path_is_not_an_api_alias(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->getJson('/v1/payments')
            ->assertNotFound();
    }

    public function test_index_exposes_admin_mock_modes(): void
    {
        Setting::set('chaos_mode', 'normal');
        Setting::set('webhook_mode', 'webhook_lost');

        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey])
            ->getJson('/payments')
            ->assertOk()->assertJsonPath('webhook_mode', 'webhook_lost');
    }
}
