<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use DateTimeImmutable;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use VeliraPay\Enums\EventType;
use VeliraPay\Exceptions\InvalidArgumentException;
use VeliraPay\Exceptions\SignatureVerificationException;
use VeliraPay\Resources\ApiResource;
use VeliraPay\Resources\Charge;
use VeliraPay\Webhooks\Webhook;
use VeliraPay\Webhooks\WebhookEvent;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_2b7Qf9LkXw3NcR8vT1mZ5pYs0HdJ4gUe6AoKiVbE';

    public function test_a_signed_charge_delivery_is_verified_and_parsed(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertSame('5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87', $event->id);
        $this->assertSame('9b1f7a3e-2c4d-4e8f-a6b0-1d2c3e4f5a6b', $event->eventId);
        $this->assertSame('charge.paid', $event->type);
        $this->assertTrue($event->is(EventType::ChargePaid));
        $this->assertTrue($event->isLiveMode());
        $this->assertFalse($event->test);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T10:05:42Z'), $event->createdAt);
        $this->assertNull($event->invoice);
        $this->assertNull($event->transaction);

        $charge = $event->charge;
        $this->assertNotNull($charge);
        $this->assertSame('k3v9x2m7q8wz', $charge->id);
        $this->assertTrue($charge->isPaid());
        $this->assertSame('p4n8r2t6y1ua', $charge->paymentLink);
        $this->assertSame('0.002500000000000000', $charge->assetAmount);
        $this->assertSame(2, $charge->transactions[0]->confirmations);
        $this->assertSame(2, $charge->transactions[0]->requiredConfirmations);
        $this->assertSame('203.0.113.7', $charge->customer->ipAddress);
        $this->assertSame('DE', $charge->customer->ipCountry);
        $this->assertSame(24940, $charge->customer->ipAsn);
        $this->assertSame('Hetzner Online GmbH', $charge->customer->ipNetwork);
        $this->assertSame('ada@example.com', $charge->customer->email);
        $this->assertSame('Analytical Engines Ltd', $charge->customer->businessName);
        $this->assertSame('DE123456789', $charge->customer->taxId);
        $this->assertSame('Austin', $charge->customer->address?->city);
        $this->assertSame('TX', $charge->customer->address->state);
        $this->assertSame([['label' => 'Country', 'value' => 'GB', 'type' => 'country']], $charge->customFields);
        $this->assertSame(['order_id' => '1042'], $charge->metadata);
        $this->assertSame([], $charge->refunds);
        $this->assertNull($charge->checkoutUrl);
    }

    public function test_a_delivered_charge_names_its_payment_link_and_its_invoice(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $charge = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->charge;

        $this->assertNotNull($charge);
        $this->assertSame('p4n8r2t6y1ua', $charge->paymentLink);
        $this->assertSame('Pro plan', $charge->paymentLinkTitle);
        $this->assertNull($charge->invoice);
        $this->assertNull($charge->invoiceNumber);

        $payload = '{"id":"5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87","event_id":"9b1f7a3e-2c4d-4e8f-a6b0-1d2c3e4f5a6b","event":"charge.paid","mode":"live","created_at":"2026-09-20T10:05:42.000000Z","data":{"charge":{"code":"m2q7w4e9r1ty","status":"paid","payment_link":null,"invoice":{"code":"w7c2h5j9d3kx","number":"INV-0042"}}}}';

        $paid = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->charge;

        $this->assertNotNull($paid);
        $this->assertNull($paid->paymentLinkTitle);
        $this->assertSame('w7c2h5j9d3kx', $paid->invoice);
        $this->assertSame('INV-0042', $paid->invoiceNumber);
    }

    public function test_an_answer_delivered_before_types_reads_as_short_text(): void
    {
        $payload = '{"id":"5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87","event_id":"9b1f7a3e-2c4d-4e8f-a6b0-1d2c3e4f5a6b","event":"charge.paid","mode":"live","created_at":"2026-09-20T10:05:42.000000Z","data":{"charge":{"code":"m2q7w4e9r1ty","status":"paid","custom_fields":[{"label":"Company","value":"Analytical Engines Ltd"}]}}}';

        $charge = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->charge;

        $this->assertNotNull($charge);
        $this->assertSame([['label' => 'Company', 'value' => 'Analytical Engines Ltd', 'type' => 'text']], $charge->customFields);
    }

    public function test_a_payment_detected_delivery_carries_the_transfer_that_was_seen(): void
    {
        $payload = self::payload('legacy_webhook_payment_detected');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertTrue($event->is(EventType::ChargePaymentDetected));
        $this->assertTrue($event->charge?->isPending());

        $transaction = $event->transaction;
        $this->assertNotNull($transaction);
        $this->assertSame('7d1c5e9a3b2f8e6d4c0a9b8e7f6d5c4b3a2918f7e6d5c4b3a29180f7e6d5c4b3', $transaction->txid);
        $this->assertSame('0.002500000000000000', $transaction->amount);
        $this->assertSame(0, $transaction->confirmations);
        $this->assertSame(2, $transaction->requiredConfirmations);
        $this->assertFalse($transaction->credited);
        $this->assertStringStartsWith('https://mempool.space/tx/', (string) $transaction->explorerUrl);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T09:58:12Z'), $transaction->seenAt);
    }

    public function test_a_late_payment_in_the_other_coin_carries_the_charge_quoted_again_and_its_first_quote(): void
    {
        $payload = self::payload('legacy_webhook_late_payment');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertTrue($event->is(EventType::ChargeLatePayment));

        $transaction = $event->transaction;
        $this->assertNotNull($transaction);
        $this->assertSame('13.490000000000000000', $transaction->amount);
        $this->assertFalse($transaction->credited);

        $charge = $event->charge;
        $this->assertNotNull($charge);
        $this->assertTrue($charge->isExpired());
        $this->assertSame('USDT_TRON', $charge->asset);
        $this->assertSame('13.490000000000000000', $charge->assetAmount);
        $this->assertSame('2.500000000000000000', $charge->networkSurcharge);
        $this->assertSame('1.000000000000000000', $charge->exchangeRate);

        $first = $charge->switchedFrom;
        $this->assertNotNull($first);
        $this->assertSame('TRX', $first->asset);
        $this->assertSame('36.633334000000000000', $first->assetAmount);
        $this->assertSame('0.300000000000000000', $first->exchangeRate);
        $this->assertEquals(new DateTimeImmutable('2026-11-14T12:05:49Z'), $first->switchedAt);

        $terms = $charge->processingTerms;
        $this->assertNotNull($terms);
        $this->assertSame('1.75', $terms->percent);
        $this->assertSame(10, $terms->maxForwardingPercent);
    }

    public function test_a_delivery_without_the_country_and_network_of_the_ip_address_reads_them_as_null(): void
    {
        $payload = '{"id":"5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87","event_id":"9b1f7a3e-2c4d-4e8f-a6b0-1d2c3e4f5a6b","event":"charge.paid","mode":"live","created_at":"2026-09-20T10:05:42.000000Z","data":{"charge":{"code":"k3v9x2m7q8wz","status":"paid","customer":{"email":"ada@example.com","name":null,"ip_address":"203.0.113.7","user_agent":"Mozilla/5.0","reference":null,"phone":null,"country":null,"metadata":[]}}}}';

        $customer = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->charge?->customer;

        $this->assertNotNull($customer);
        $this->assertSame('203.0.113.7', $customer->ipAddress);
        $this->assertNull($customer->ipCountry);
        $this->assertNull($customer->ipAsn);
        $this->assertNull($customer->ipNetwork);
    }

    public function test_a_payout_delivery_carries_the_charge_and_its_payout(): void
    {
        $payload = self::payload('legacy_webhook_payout');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertTrue($event->is(EventType::PayoutConfirmed));
        $this->assertSame('k3v9x2m7q8wz', $event->charge?->id);
        $this->assertNull($event->transaction);

        $payout = $event->payout;
        $this->assertNotNull($payout);
        $this->assertSame('k3v9x2m7q8wz', $payout->charge);
        $this->assertTrue($payout->isSent());
        $this->assertSame('0.002425', $payout->sentAmount);
        $this->assertSame('0.0000044', $payout->networkFee);
        $this->assertSame('cc9a3e0b5629235194a6174d805c55df5554c94e2b4de8dc584db2091cc5cacf', $payout->payoutTxid);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T10:41:02Z'), $payout->confirmedAt);
        $this->assertNull($payout->merchantNetworkReserve);
    }

    public function test_a_payout_delivery_carries_what_was_set_aside_for_its_network_costs(): void
    {
        $payload = '{"id":"0199f0c2-7a1e-7c44-9d3a-2b8f1a2b3c4e","event_id":"0199f0c2-7a1d-7f12-8a6b-5e4d3c2b1a0a","event":"payout.confirmed","mode":"live","created_at":"2026-11-14T13:20:03.000000Z","data":{"charge":{"code":"e5h8k2m6p9rt","status":"paid","asset":"ETH"},"payout":{"id":"e5h8k2m6p9rt","object":"payout","charge":"e5h8k2m6p9rt","status":"sent","asset":"ETH","merchant_network_reserve":{"reserved":"0.0004","payout_cost":"0.00025","sweep_budget":"0.0001","sweep_cost":"0.00008","sweep_available":"0.00002","held":"0.00007","residual":"0.00007"}}}}';

        $reserve = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->payout?->merchantNetworkReserve;

        $this->assertNotNull($reserve);
        $this->assertSame('0.0004', $reserve->reserved);
        $this->assertSame('0.00025', $reserve->payoutCost);
        $this->assertSame('0.0001', $reserve->sweepBudget);
        $this->assertSame('0.00008', $reserve->sweepCost);
        $this->assertSame('0.00002', $reserve->sweepAvailable);
        $this->assertSame('0.00007', $reserve->held);
        $this->assertSame('0.00007', $reserve->residual);
    }

    public function test_only_a_payout_delivery_carries_a_payout(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $this->assertNull(Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->payout);
    }

    public function test_a_signed_invoice_delivery_is_parsed(): void
    {
        $payload = self::payload('legacy_webhook_invoice');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertSame('invoice.paid', $event->type);
        $this->assertFalse($event->isLiveMode());
        $this->assertNull($event->charge);

        $invoice = $event->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame('w7c2h5j9d3kx', $invoice->id);
        $this->assertTrue($invoice->isPaid());
        $this->assertSame('Compilers Inc', $invoice->customerBusinessName);
        $this->assertSame('DE123456789', $invoice->customerTaxId);
        $this->assertSame('US', $invoice->customerAddress?->country);
        $this->assertTrue($invoice->collectBillingDetails);
        $this->assertFalse($invoice->overdue);
        $this->assertSame('https://velirapay.com/i/w7c2h5j9d3kx/document', $invoice->documentUrl);
        $this->assertSame('https://example.com/orders/1042', $invoice->successUrl);
        $this->assertNull($invoice->cancelUrl);
        $this->assertNull($invoice->successMessage);
        $this->assertEquals(new DateTimeImmutable('2026-10-31T23:59:59Z'), $invoice->expiresAt);
        $this->assertSame(['m2q7w4e9r1ty', 'z8x6c4v2b0nm'], array_column($invoice->charges, 'id'));
        $this->assertNull($invoice->charges[0]['accepted_at']);
        $this->assertEquals(new DateTimeImmutable('2026-09-22T16:40:02Z'), $invoice->charges[1]['paid_at']);
        $this->assertEquals(new DateTimeImmutable('2026-09-22T16:40:02Z'), $invoice->charges[1]['accepted_at']);
        $this->assertEquals(new DateTimeImmutable('2026-10-15T00:00:00Z'), $invoice->dueAt);
    }

    public function test_an_invoice_delivery_with_only_an_email_or_from_before_its_checkout_options_reads_the_rest_as_null(): void
    {
        $payload = '{"id":"0e6d1c9a-4b7f-4f2e-8c3d-5a6b7c8d9e0f","event_id":"2a4c6e8f-1b3d-4f5a-9c7e-0d2f4a6c8e1b","event":"invoice.voided","mode":"live","created_at":"2026-11-15T00:00:05.000000Z","data":{"invoice":{"code":"w7c2h5j9d3kx","number":"INV-0042","status":"void","amount":"1250.00","currency":"USD","customer_name":null,"customer_email":"grace@example.com","hosted_url":"https://velirapay.com/i/w7c2h5j9d3kx","charges":[],"voided_at":"2026-11-15T00:00:04.000000Z"}}}';

        $invoice = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET)->invoice;

        $this->assertNotNull($invoice);
        $this->assertTrue($invoice->isVoid());
        $this->assertNull($invoice->customerName);
        $this->assertSame('grace@example.com', $invoice->customerEmail);
        $this->assertNull($invoice->overdue);
        $this->assertNull($invoice->documentUrl);
        $this->assertNull($invoice->expiresAt);
        $this->assertNull($invoice->successMessage);
    }

    /**
     * A queued job or a cache can hold an event serialized before the library had some of its properties, at any depth.
     */
    public function test_an_event_serialized_without_some_properties_reads_them_from_what_was_delivered(): void
    {
        $event = WebhookEvent::fromPayload(self::payload('contract/webhook_payout_sent'));
        $charge = $event->charge;
        $this->assertNotNull($charge);
        $this->assertNotNull($event->payout);
        $customer = self::serializedWithout($charge->customer, ['ipNetwork']);
        $older = str_replace(serialize($charge->customer), $customer, self::serializedWithout($charge, ['processingFeePaidBy', 'processingTerms', 'acceptedAt']));
        $serialized = str_replace(serialize($charge), $older, self::serializedWithout($event, ['payout']));
        $this->assertStringNotContainsString('processingFeePaidBy', $serialized);
        $this->assertStringNotContainsString('ipNetwork', $serialized);

        $this->assertEquals($event, unserialize($serialized));
    }

    public function test_a_resource_serialized_without_its_attributes_keeps_the_properties_it_has(): void
    {
        $charge = Charge::fromArray(['id' => 'k3v9x2m7q8wz', 'status' => 'paid', 'processing_fee_paid_by' => 'customer']);

        $read = unserialize(self::serializedWithout($charge, ["\0".ApiResource::class."\0attributes", 'processingFeePaidBy']));

        $this->assertInstanceOf(Charge::class, $read);
        $this->assertSame('k3v9x2m7q8wz', $read->id);
        $this->assertSame('merchant', $read->processingFeePaidBy);
        $this->assertSame([], $read->toArray());
    }

    public function test_signatures_made_by_velirapay_are_accepted(): void
    {
        $payload = '{"id":"5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87","event_id":"9b1f7a3e-2c4d-4e8f-a6b0-1d2c3e4f5a6b","event":"charge.paid","mode":"live","created_at":"2026-09-20T10:05:42.000000Z","data":{"charge":{"code":"k3v9x2m7q8wz","status":"paid"}}}';
        $header = 't=1790000000,v1=a7a0dd3b10e4302cf840472806bb1c3a75453b7f8a6975c6475f92d58826df35';

        Webhook::verifySignature($payload, $header, self::SECRET, now: 1790000060);

        $this->assertSame($header, Webhook::signatureHeader($payload, self::SECRET, 1790000000));
    }

    public function test_a_secret_read_with_whitespace_around_it_verifies_and_signs_without_it(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), '  '.self::SECRET."\r\n");

        $this->assertSame('charge.paid', $event->type);
        $this->assertSame(Webhook::signatureHeader($payload, self::SECRET, 1790000000), Webhook::signatureHeader($payload, self::SECRET."\n", 1790000000));
    }

    public function test_a_changed_payload_is_rejected(): void
    {
        $payload = self::payload('legacy_webhook_charge');
        $header = Webhook::signatureHeader($payload, self::SECRET);

        $this->expectException(SignatureVerificationException::class);

        Webhook::constructEvent(str_replace('150.00', '1.00', $payload), $header, self::SECRET);
    }

    public function test_a_signature_made_with_another_secret_is_rejected(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('does not match');

        Webhook::constructEvent($payload, Webhook::signatureHeader($payload, 'whsec_other'), self::SECRET);
    }

    public function test_an_old_signature_is_rejected_unless_the_tolerance_is_off(): void
    {
        $payload = self::payload('legacy_webhook_charge');
        $header = Webhook::signatureHeader($payload, self::SECRET, time() - 301);

        Webhook::verifySignature($payload, $header, self::SECRET, tolerance: 0);

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('more than the 300 allowed');

        Webhook::verifySignature($payload, $header, self::SECRET);
    }

    public function test_one_matching_signature_among_several_is_enough(): void
    {
        $payload = self::payload('legacy_webhook_charge');
        $valid = Webhook::signatureHeader($payload, self::SECRET);
        [$timestamp, $signature] = explode(',', $valid);

        $event = Webhook::constructEvent($payload, "{$timestamp},v1=".str_repeat('0', 64).",{$signature}", self::SECRET);

        $this->assertSame('charge.paid', $event->type);
    }

    /**
     * A negative tolerance must not disable replay protection.
     */
    public function test_a_negative_signature_tolerance_is_a_configuration_error(): void
    {
        $payload = self::payload('legacy_webhook_charge');
        $header = Webhook::signatureHeader($payload, self::SECRET, 1790000000);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tolerance cannot be negative');

        Webhook::verifySignature($payload, $header, self::SECRET, tolerance: -1, now: 1790000301);
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function malformedHeaders(): iterable
    {
        yield 'missing' => [null, 'header is missing'];
        yield 'empty' => ['', 'header is missing'];
        yield 'garbage' => ['garbage', 'has no timestamp'];
        yield 'timestamp that is not a number' => ['t=yesterday,v1=abc', 'has no timestamp'];
        yield 'no signature' => ['t=1790000000', 'has no v1 signature'];
        yield 'another scheme only' => ['t=1790000000,v0=abc', 'has no v1 signature'];
    }

    #[DataProvider('malformedHeaders')]
    public function test_a_malformed_header_is_rejected(?string $header, string $message): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage($message);

        Webhook::constructEvent(self::payload('legacy_webhook_charge'), $header, self::SECRET);
    }

    public function test_an_empty_secret_is_a_configuration_error(): void
    {
        $payload = self::payload('legacy_webhook_charge');

        $this->expectException(InvalidArgumentException::class);

        Webhook::constructEvent($payload, Webhook::signatureHeader($payload, ''), '');
    }

    public function test_a_psr7_request_is_verified_and_parsed(): void
    {
        $payload = self::payload('legacy_webhook_charge');
        $request = new ServerRequest('POST', 'https://shop.example/webhooks/velirapay', [
            Webhook::SIGNATURE_HEADER => Webhook::signatureHeader($payload, self::SECRET),
            Webhook::EVENT_HEADER => 'charge.paid',
            Webhook::DELIVERY_HEADER => '5f0c6f5e-8d1b-4a53-9a57-3c2b1d0e9f87',
        ], $payload);

        $event = Webhook::constructEventFromRequest($request, self::SECRET);

        $this->assertSame($request->getHeaderLine(Webhook::DELIVERY_HEADER), $event->id);
    }

    public function test_test_deliveries_from_the_dashboard_are_flagged(): void
    {
        $payload = '{"id":"3c9e1f7a-5b2d-4e8c-9a1f-7b3d5e9c1a2f","event":"charge.paid","test":true,"mode":"test","created_at":"2026-09-24T09:00:00.000000Z","data":{"charge":{"code":"testab12cd34","status":"paid"}}}';

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertTrue($event->test);
        $this->assertNull($event->eventId);
        $this->assertSame('testab12cd34', $event->charge?->id);
    }

    public function test_a_sample_on_a_live_endpoint_keeps_its_mode_without_counting_as_live(): void
    {
        $payload = '{"event":"charge.paid","test":true,"mode":"live","data":{"charge":{"code":"testab12cd34","status":"paid"}}}';

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertSame('live', $event->mode);
        $this->assertTrue($event->test);
        $this->assertFalse($event->isLiveMode());
    }

    public function test_the_verification_challenge_is_recognised_and_answered(): void
    {
        $payload = '{"id":"0199f0c2-2b7a-7c0e-9d3a-5e8f1a2b3c4d","event":"webhook.verification","mode":"live","created_at":"2026-10-19T22:00:00.000000Z","data":{"challenge":"c4Lr9xT2mQ7vZ1"}}';

        $event = Webhook::constructEvent($payload, Webhook::signatureHeader($payload, self::SECRET), self::SECRET);

        $this->assertTrue($event->isVerification());
        $this->assertTrue($event->isLiveMode());
        $this->assertSame('c4Lr9xT2mQ7vZ1', $event->challenge());
        $this->assertSame('{"challenge":"c4Lr9xT2mQ7vZ1"}', $event->challengeResponse());
    }

    public function test_other_deliveries_have_no_challenge_to_answer(): void
    {
        $event = Webhook::constructEvent(self::payload('legacy_webhook_charge'), Webhook::signatureHeader(self::payload('legacy_webhook_charge'), self::SECRET), self::SECRET);

        $this->assertFalse($event->isVerification());
        $this->assertNull($event->challenge());
        $this->assertNull($event->challengeResponse());
    }

    public function test_a_signed_payload_that_is_not_a_json_object_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Webhook::constructEvent('["charge.paid"]', Webhook::signatureHeader('["charge.paid"]', self::SECRET), self::SECRET);
    }

    /**
     * Serialize a resource as a version of the library without some of its properties would.
     *
     * @param  list<string>  $properties
     */
    private static function serializedWithout(ApiResource $resource, array $properties): string
    {
        $kept = array_diff_key((array) $resource, array_flip($properties));

        return sprintf('O:%d:"%s":', strlen($resource::class), $resource::class).substr(serialize($kept), 2);
    }

    /**
     * Read a webhook payload fixture as raw JSON.
     */
    private static function payload(string $name): string
    {
        return (string) file_get_contents(__DIR__."/Fixtures/{$name}.json");
    }
}
