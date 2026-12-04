<?php

namespace Tests\Feature;

use App\Models\Devis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    public function test_pending_checkout_does_not_mark_quote_paid(): void
    {
        $devis = $this->createQuote();

        $response = $this->sendStripeEvent($this->checkoutEvent($devis, 'unpaid'));

        $response->assertOk();
        $this->assertDatabaseHas('devis', [
            'id' => $devis->id,
            'statut' => 'en_attente',
            'paiement_type' => null,
            'paiement_date' => null,
        ]);
    }

    public function test_paid_checkout_marks_quote_paid(): void
    {
        $devis = $this->createQuote();

        $response = $this->sendStripeEvent($this->checkoutEvent($devis, 'paid'));

        $response->assertOk();
        $this->assertDatabaseHas('devis', [
            'id' => $devis->id,
            'statut' => 'payé',
            'paiement_type' => 'total',
        ]);
        $this->assertNotNull($devis->fresh()->paiement_date);
    }

    private function createQuote(): Devis
    {
        return Devis::create([
            'client_name' => 'Test Client',
            'client_email' => 'client@example.test',
            'items' => ['site_internet'],
            'total_ttc' => 250,
            'acompte_possible' => true,
        ]);
    }

    private function checkoutEvent(Devis $devis, string $paymentStatus): array
    {
        return [
            'id' => 'evt_' . uniqid(),
            'object' => 'event',
            'api_version' => '2025-03-31.basil',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => 'cs_test_' . uniqid(),
                    'object' => 'checkout.session',
                    'payment_status' => $paymentStatus,
                    'amount_total' => 25000,
                    'currency' => 'eur',
                    'metadata' => [
                        'site' => 'infortom',
                        'devis_id' => (string) $devis->id,
                        'type_paiement' => 'total',
                    ],
                ],
            ],
            'livemode' => false,
            'pending_webhooks' => 1,
            'type' => 'checkout.session.completed',
        ];
    }

    private function sendStripeEvent(array $event)
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/stripe/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $payload
        );
    }
}
