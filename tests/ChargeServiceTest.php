<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use VeliraPay\Enums\Asset;
use VeliraPay\Enums\ChargeStatus;
use VeliraPay\Enums\FeePayer;
use VeliraPay\Enums\RefundRequestStatus;
use VeliraPay\Exceptions\InvalidArgumentException;
use VeliraPay\Resources\Charge;

final class ChargeServiceTest extends TestCase
{
    public function test_a_charge_is_created(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $charge = $this->client()->charges->create([
            'asset' => Asset::BTC,
            'amount' => '150.00',
            'currency' => 'EUR',
            'metadata' => ['order_id' => '1042'],
        ], 'order-1042');

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/charges', $request->getUri()->getPath());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('order-1042', $request->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['asset' => 'BTC', 'amount' => '150.00', 'currency' => 'EUR', 'metadata' => ['order_id' => '1042']], self::body($request));
        $this->assertSame('k3v9x2m7q8wz', $charge->id);
        $this->assertNull($charge->paymentRequestQueued);
    }

    public function test_a_charge_is_created_with_everything_already_known(): void
    {
        $this->http->json(['data' => [...self::fixture('legacy_charge'), 'success_url' => 'https://example.com/orders/1042', 'cancel_url' => 'https://example.com/cart', 'success_message' => 'Thank you.', 'payment_request_queued' => false]], 201);

        $charge = $this->client()->charges->create([
            'asset' => 'BTC',
            'amount' => '150.00',
            'currency' => 'EUR',
            'custom_fields' => [['label' => 'Company', 'value' => 'Analytical Engines']],
            'success_url' => 'https://example.com/orders/1042',
            'cancel_url' => 'https://example.com/cart',
            'success_message' => 'Thank you.',
            'send_email' => true,
        ]);

        $body = self::body($this->http->lastRequest());
        $this->assertSame([['label' => 'Company', 'value' => 'Analytical Engines']], $body['custom_fields']);
        $this->assertTrue($body['send_email']);
        $this->assertFalse($charge->paymentRequestQueued);
        $this->assertSame('https://example.com/orders/1042', $charge->successUrl);
        $this->assertSame('https://example.com/cart', $charge->cancelUrl);
        $this->assertSame('Thank you.', $charge->successMessage);
    }

    public function test_a_charge_can_be_emailed_accepted_and_paid_by_simulation(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')]);
        $this->client()->charges->send('k3v9x2m7q8wz');
        $this->assertSame('POST', $this->http->lastRequest()->getMethod());
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/send', $this->http->lastRequest()->getUri()->getPath());

        $this->http->json(['data' => self::fixture('legacy_charge')]);
        $this->client()->charges->accept('k3v9x2m7q8wz');
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/accept', $this->http->lastRequest()->getUri()->getPath());

        $this->http->json(['data' => self::fixture('legacy_charge')]);
        $this->client()->charges->simulate('k3v9x2m7q8wz');
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/simulate', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame('', (string) $this->http->lastRequest()->getBody());

        $this->http->json(['data' => self::fixture('legacy_charge')]);
        $this->client()->charges->simulate('k3v9x2m7q8wz', ['amount' => '0.001']);
        $this->assertSame(['amount' => '0.001'], self::body($this->http->lastRequest()));
    }

    public function test_a_charge_is_read_into_typed_properties(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame('/v1/charges/k3v9x2m7q8wz', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame(ChargeStatus::Paid->value, $charge->status);
        $this->assertTrue($charge->isPaid());
        $this->assertFalse($charge->isOpen());
        $this->assertSame('p4n8r2t6y1ua', $charge->paymentLink);
        $this->assertNull($charge->paymentLinkTitle);
        $this->assertNull($charge->invoice);
        $this->assertNull($charge->invoiceNumber);
        $this->assertSame('150.00', $charge->fiatAmount);
        $this->assertSame('EUR', $charge->fiatCurrency);
        $this->assertNull($charge->coupon);
        $this->assertNull($charge->discountAmount);
        $this->assertSame('BTC', $charge->asset);
        $this->assertSame('0.0025', $charge->assetAmount);
        $this->assertNull($charge->networkSurcharge);
        $this->assertSame('0.0025', $charge->receivedAmount);
        $this->assertSame('0', $charge->remainingAmount);
        $this->assertFalse($charge->overpaid);
        $this->assertSame('0.0005', $charge->refundedAmount);
        $this->assertCount(1, $charge->refunds);
        $this->assertSame('Partial refund', $charge->refunds[0]->reason);
        $this->assertEquals(new DateTimeImmutable('2026-09-21T14:30:00Z'), $charge->refunds[0]->createdAt);
        $this->assertSame('60000', $charge->exchangeRate);
        $this->assertSame('bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh', $charge->depositAddress);
        $this->assertCount(1, $charge->transactions);
        $this->assertSame(3, $charge->transactions[0]->confirmations);
        $this->assertSame(2, $charge->transactions[0]->requiredConfirmations);
        $this->assertTrue($charge->transactions[0]->credited);
        $this->assertStringStartsWith('https://mempool.space/tx/', (string) $charge->transactions[0]->explorerUrl);
        $this->assertSame(['charge.created', 'charge.payment_detected', 'charge.paid'], array_column($charge->timeline, 'event'));
        $this->assertEquals(new DateTimeImmutable('2026-09-20T10:05:41Z'), $charge->timeline[2]['time']);
        $this->assertSame('ada@example.com', $charge->customerEmail);
        $this->assertSame('Ada Lovelace', $charge->customerName);
        $this->assertSame('ada@example.com', $charge->customer->email);
        $this->assertSame('Ada Lovelace', $charge->customer->name);
        $this->assertSame('203.0.113.7', $charge->customer->ipAddress);
        $this->assertSame('DE', $charge->customer->ipCountry);
        $this->assertSame(24940, $charge->customer->ipAsn);
        $this->assertSame('Hetzner Online GmbH', $charge->customer->ipNetwork);
        $this->assertStringStartsWith('Mozilla/5.0 (Macintosh;', (string) $charge->customer->userAgent);
        $this->assertSame('cus_1042', $charge->customer->reference);
        $this->assertSame('+44 20 7946 0958', $charge->customer->phone);
        $this->assertSame('GB', $charge->customer->country);
        $this->assertSame(['orders' => 7, 'verified' => true], $charge->customer->metadata);
        $this->assertSame('Analytical Engines Ltd', $charge->customer->businessName);
        $this->assertSame('DE123456789', $charge->customer->taxId);
        $this->assertSame('1 Analytical Way', $charge->customer->address?->line1);
        $this->assertNull($charge->customer->address->line2);
        $this->assertSame('Austin', $charge->customer->address->city);
        $this->assertSame('78701', $charge->customer->address->postalCode);
        $this->assertSame('TX', $charge->customer->address->state);
        $this->assertSame('US', $charge->customer->address->country);
        $this->assertSame([['label' => 'Company', 'value' => 'Analytical Engines Ltd', 'type' => 'text'], ['label' => 'Newsletter', 'value' => 'yes', 'type' => 'checkbox']], $charge->customFields);
        $this->assertSame(['order_id' => '1042'], $charge->metadata);
        $this->assertSame('https://velirapay.com/c/k3v9x2m7q8wz', $charge->checkoutUrl);
        $this->assertSame('https://velirapay.com/c/k3v9x2m7q8wz/receipt', $charge->receiptUrl);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T10:25:00Z'), $charge->expiresAt);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T10:05:41Z'), $charge->paidAt);
        $this->assertNull($charge->acceptedAt);
        $this->assertEquals(new DateTimeImmutable('2026-09-20T09:55:00Z'), $charge->createdAt);
    }

    public function test_the_customers_details_are_sent_with_a_new_charge(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $customer = ['email' => 'ada@example.com', 'ip_address' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0', 'reference' => 'cus_1042', 'country' => 'GB', 'metadata' => ['orders' => 7]];

        $this->client()->charges->create(['asset' => 'BTC', 'amount' => '150.00', 'currency' => 'EUR', 'customer' => $customer]);

        $this->assertSame($customer, self::body($this->http->lastRequest())['customer']);
    }

    public function test_a_coupon_is_applied_to_a_new_charge(): void
    {
        $this->http->json(['data' => ['fiat_amount' => '135.00', 'coupon' => 'SPRING10', 'discount_amount' => '15.00'] + self::fixture('legacy_charge')], 201);

        $charge = $this->client()->charges->create(['payment_link' => 'p4n8r2t6y1ua', 'asset' => 'BTC', 'coupon' => 'spring10']);

        $this->assertSame('spring10', self::body($this->http->lastRequest())['coupon']);
        $this->assertSame('135.00', $charge->fiatAmount);
        $this->assertSame('SPRING10', $charge->coupon);
        $this->assertSame('15.00', $charge->discountAmount);
    }

    public function test_a_charge_reads_the_network_surcharge_the_customer_pays_on_top_of_the_price(): void
    {
        $this->http->json(['data' => [
            'asset' => 'USDT_TRON',
            'fiat_currency' => 'USD',
            'exchange_rate' => '1',
            'asset_amount' => '152.5',
            'network_surcharge' => '2.5',
            'deposit_address' => 'TJCnKsPa7y5okkXvQAidZBzqx3QyQ6sxMW',
        ] + self::fixture('legacy_charge')]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame(Asset::USDT_TRON->value, $charge->asset);
        $this->assertSame('152.5', $charge->assetAmount);
        $this->assertSame('2.5', $charge->networkSurcharge);
    }

    public function test_a_charge_reads_the_processing_fee_the_customer_pays_on_top_of_the_price(): void
    {
        $this->http->json(['data' => [
            'asset' => 'LTC',
            'fiat_amount' => '150.00',
            'fiat_currency' => 'USD',
            'exchange_rate' => '80',
            'asset_amount' => '1.90839695',
            'processing_surcharge' => '0.03339695',
            'processing_fee_paid_by' => 'customer',
        ] + self::fixture('legacy_charge')])->json(['data' => self::fixture('legacy_charge')]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame('150.00', $charge->fiatAmount);
        $this->assertSame('1.90839695', $charge->assetAmount);
        $this->assertSame('0.03339695', $charge->processingSurcharge);
        $this->assertSame(FeePayer::Customer->value, $charge->processingFeePaidBy);

        $older = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertNull($older->processingSurcharge);
        $this->assertSame(FeePayer::Merchant->value, $older->processingFeePaidBy);
    }

    public function test_a_charge_can_have_the_customer_pay_the_processing_fee(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $this->client()->charges->create(['asset' => Asset::LTC, 'amount' => '150.00', 'currency' => 'USD', 'processing_fee_paid_by' => FeePayer::Customer]);

        $this->assertSame('customer', self::body($this->http->lastRequest())['processing_fee_paid_by']);
    }

    public function test_a_charge_quoted_again_in_the_coin_that_arrived_keeps_its_first_quote(): void
    {
        $this->http->json(['data' => [
            'status' => 'expired',
            'fiat_amount' => '10.99',
            'fiat_currency' => 'USD',
            'asset' => 'USDT_TRON',
            'asset_amount' => '13.49',
            'network_surcharge' => '2.5',
            'exchange_rate' => '1',
            'deposit_address' => 'TJCnKsPa7y5okkXvQAidZBzqx3QyQ6sxMW',
            'switched_from' => ['asset' => 'TRX', 'asset_amount' => '36.633334', 'exchange_rate' => '0.3', 'switched_at' => '2026-11-14T12:05:49.000000Z'],
            'processing_terms' => ['percent' => '1.75', 'max_forwarding_percent' => 10],
        ] + self::fixture('legacy_charge')]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame(Asset::USDT_TRON->value, $charge->asset);
        $this->assertSame('13.49', $charge->assetAmount);
        $this->assertSame('1', $charge->exchangeRate);
        $this->assertSame('2.5', $charge->networkSurcharge);
        $this->assertSame('10.99', $charge->fiatAmount);

        $first = $charge->switchedFrom;
        $this->assertNotNull($first);
        $this->assertSame(Asset::TRX->value, $first->asset);
        $this->assertSame('36.633334', $first->assetAmount);
        $this->assertSame('0.3', $first->exchangeRate);
        $this->assertEquals(new DateTimeImmutable('2026-11-14T12:05:49Z'), $first->switchedAt);

        $terms = $charge->processingTerms;
        $this->assertNotNull($terms);
        $this->assertSame('1.75', $terms->percent);
        $this->assertSame(10, $terms->maxForwardingPercent);
    }

    public function test_a_charge_without_a_first_quote_or_processing_terms_reads_them_as_null(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')])
            ->json(['data' => ['switched_from' => null, 'processing_terms' => null] + self::fixture('legacy_charge')]);

        $absent = $this->client()->charges->retrieve('k3v9x2m7q8wz');
        $null = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertNull($absent->switchedFrom);
        $this->assertNull($absent->processingTerms);
        $this->assertNull($null->switchedFrom);
        $this->assertNull($null->processingTerms);
    }

    public function test_the_customers_billing_details_are_sent_with_a_new_charge(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $customer = [
            'email' => 'ada@example.com',
            'business_name' => 'Analytical Engines Ltd',
            'tax_id' => 'DE123456789',
            'address' => ['line1' => '1 Analytical Way', 'city' => 'Austin', 'postal_code' => '78701', 'state' => 'TX', 'country' => 'US'],
        ];

        $this->client()->charges->create(['asset' => 'BTC', 'amount' => '150.00', 'currency' => 'EUR', 'customer' => $customer]);

        $this->assertSame($customer, self::body($this->http->lastRequest())['customer']);
    }

    public function test_a_customer_without_billing_details_reads_them_as_null(): void
    {
        $this->http->json(['data' => ['customer' => ['email' => 'ada@example.com', 'business_name' => null, 'tax_id' => null, 'address' => null]] + self::fixture('legacy_charge')]);

        $customer = $this->client()->charges->retrieve('k3v9x2m7q8wz')->customer;

        $this->assertNull($customer->businessName);
        $this->assertNull($customer->taxId);
        $this->assertNull($customer->address);

        $this->http->json(['data' => ['customer' => ['email' => 'ada@example.com']] + self::fixture('legacy_charge')]);

        $this->assertNull($this->client()->charges->retrieve('k3v9x2m7q8wz')->customer->address);
    }

    public function test_a_charge_sent_without_a_customer_object_takes_it_from_the_older_fields(): void
    {
        $attributes = self::fixture('legacy_charge');
        unset($attributes['customer']);
        $this->http->json(['data' => $attributes]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame('ada@example.com', $charge->customer->email);
        $this->assertSame('Ada Lovelace', $charge->customer->name);
        $this->assertNull($charge->customer->ipAddress);
        $this->assertNull($charge->customer->ipCountry);
        $this->assertNull($charge->customer->ipAsn);
        $this->assertNull($charge->customer->ipNetwork);
        $this->assertSame([], $charge->customer->metadata);
    }

    public function test_a_customer_sent_without_the_country_and_network_of_its_ip_address_reads_them_as_null(): void
    {
        $this->http->json(['data' => ['customer' => ['email' => 'ada@example.com', 'ip_address' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0']] + self::fixture('legacy_charge')]);

        $customer = $this->client()->charges->retrieve('k3v9x2m7q8wz')->customer;

        $this->assertSame('203.0.113.7', $customer->ipAddress);
        $this->assertNull($customer->ipCountry);
        $this->assertNull($customer->ipAsn);
        $this->assertNull($customer->ipNetwork);
    }

    public function test_a_charge_built_without_a_customer_takes_it_from_the_older_fields(): void
    {
        $charge = new Charge(
            attributes: [],
            id: 'k3v9x2m7q8wz',
            status: ChargeStatus::Pending->value,
            paymentLink: null,
            invoice: null,
            description: null,
            fiatAmount: '150.00',
            fiatCurrency: 'EUR',
            asset: 'BTC',
            assetAmount: '0.0025',
            receivedAmount: null,
            remainingAmount: '0.0025',
            overpaid: false,
            refundedAmount: '0',
            refunds: [],
            exchangeRate: '60000',
            depositAddress: 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh',
            transactions: [],
            timeline: [],
            customerEmail: 'ada@example.com',
            customerName: 'Ada Lovelace',
            customFields: [],
            metadata: [],
            checkoutUrl: null,
            receiptUrl: null,
            expiresAt: null,
            paidAt: null,
            createdAt: null,
        );

        $this->assertSame('ada@example.com', $charge->customer->email);
        $this->assertSame('Ada Lovelace', $charge->customer->name);
        $this->assertNull($charge->customer->ipAddress);
        $this->assertNull($charge->customer->ipCountry);
        $this->assertNull($charge->customer->ipAsn);
        $this->assertNull($charge->customer->ipNetwork);
        $this->assertNull($charge->switchedFrom);
        $this->assertNull($charge->processingTerms);
    }

    public function test_attributes_the_library_does_not_know_are_kept(): void
    {
        $attributes = ['status' => 'refunding', 'network_fee' => '0.00001'] + self::fixture('legacy_charge');
        $this->http->json(['data' => $attributes]);

        $charge = $this->client()->charges->retrieve('k3v9x2m7q8wz');

        $this->assertSame('refunding', $charge->status);
        $this->assertFalse($charge->isPaid());
        $this->assertSame('0.00001', $charge->get('network_fee'));
        $this->assertSame($attributes, $charge->toArray());
        $this->assertSame(json_encode($attributes), json_encode($charge));
    }

    public function test_ids_are_escaped_into_paths(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')]);

        $this->client()->charges->retrieve('k3v 9x?#\\');

        $this->assertSame('/v1/charges/k3v%209x%3F%23%5C', $this->http->lastRequest()->getUri()->getPath());
    }

    /**
     * As a path step ".." would turn canceling a charge's refund request into canceling the charge.
     */
    public function test_an_id_that_is_a_step_along_the_path_is_refused_before_a_request_is_sent(): void
    {
        foreach (['.', '..'] as $id) {
            try {
                $this->client()->charges->cancelRefund('k3v9x2m7q8wz', $id);
                $this->fail("The id {$id} was sent.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('cannot be "'.$id.'"', $exception->getMessage());
            }
        }

        $this->assertSame([], $this->http->requests);
    }

    /**
     * The API reads an escaped slash as a plain one, which would turn canceling a charge into canceling its refund request.
     */
    public function test_an_id_holding_a_slash_is_refused_before_a_request_is_sent(): void
    {
        foreach (['k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e', '../account', 'k3v9x2m7q8wz/'] as $id) {
            try {
                $this->client()->charges->cancel($id);
                $this->fail("The id {$id} was sent.");
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('The id in /v1/charges/{id}/cancel cannot be "'.$id.'".', $exception->getMessage());
            }
        }

        $this->assertSame([], $this->http->requests);
    }

    public function test_an_empty_id_is_refused_before_a_request_is_sent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The id in /v1/charges/{id}/cancel cannot be empty.');

        try {
            $this->client()->charges->cancel('');
        } finally {
            $this->assertSame([], $this->http->requests);
        }
    }

    public function test_charges_are_listed_with_filters(): void
    {
        $this->http->json(self::listResponse([self::fixture('legacy_charge')], currentPage: 2, lastPage: 3, perPage: 1, total: 3));

        $page = $this->client()->charges->list(['status' => ChargeStatus::Paid, 'payment_link' => 'p4n8r2t6y1ua', 'page' => 2, 'per_page' => 1]);

        $this->assertSame('/v1/charges', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame(['status' => 'paid', 'payment_link' => 'p4n8r2t6y1ua', 'page' => '2', 'per_page' => '1'], self::query($this->http->lastRequest()));
        $this->assertCount(1, $page);
        $this->assertInstanceOf(Charge::class, $page->data[0]);
        $this->assertSame(2, $page->currentPage);
        $this->assertSame(3, $page->lastPage);
        $this->assertSame(1, $page->perPage);
        $this->assertSame(3, $page->total);
        $this->assertTrue($page->hasMore());
    }

    public function test_the_dates_charges_are_listed_between_are_sent_in_utc(): void
    {
        $this->http->json(self::listResponse([]));

        $this->client()->charges->list([
            'created_from' => new DateTimeImmutable('2026-12-01 18:00:00', new DateTimeZone('Europe/Paris')),
            'created_to' => new DateTimeImmutable('2026-12-31 23:59:59', new DateTimeZone('America/New_York')),
        ]);

        $this->assertSame([
            'created_from' => '2026-12-01T17:00:00+00:00',
            'created_to' => '2027-01-01T04:59:59+00:00',
        ], self::query($this->http->lastRequest()));
    }

    public function test_charge_date_filters_keep_fractional_seconds_in_utc(): void
    {
        $this->http->json(self::listResponse([]));

        $this->client()->charges->list([
            'created_from' => new DateTimeImmutable('2026-12-01T01:00:00.000001+02:00'),
            'created_to' => new DateTimeImmutable('2026-12-01T01:01:00.123456+02:00'),
        ]);

        $this->assertSame([
            'created_from' => '2026-11-30T23:00:00.000001+00:00',
            'created_to' => '2026-11-30T23:01:00.123456+00:00',
        ], self::query($this->http->lastRequest()));
    }

    public function test_a_charge_is_canceled(): void
    {
        $this->http->json(['data' => ['status' => 'canceled'] + self::fixture('legacy_charge')]);

        $charge = $this->client()->charges->cancel('k3v9x2m7q8wz', 'cancel-1');

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/cancel', $request->getUri()->getPath());
        $this->assertSame('', (string) $request->getBody());
        $this->assertFalse($request->hasHeader('Content-Type'));
        $this->assertTrue($charge->isCanceled());
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function floatAmounts(): iterable
    {
        yield 'a small coin amount' => [0.00005, '0.00005'];
        yield 'a tenth' => [0.1, '0.1'];
        yield 'a satoshi-sized amount' => [1.0e-7, '0.0000001'];
        yield 'a whole number' => [25.0, '25'];
        yield 'below a microcoin' => [1.5e-7, '0.00000015'];
        yield 'a large amount' => [1.0e20, '100000000000000000000'];
        yield 'a sum off by binary noise' => [0.1 + 0.2, '0.3'];
        yield 'a product off by binary noise' => [0.1 * 3, '0.3'];
        yield 'a small coin amount off by binary noise' => [0.0025 * 1.1, '0.00275'];
        yield 'cents at 1e12' => [1000000000000.01, '1000000000000.01'];
        yield 'cents past 1e12' => [1234567890123.45, '1234567890123.45'];
        yield 'cents past 1e13' => [12345678901234.56, '12345678901234.56'];
        yield 'just under 1e14' => [99999999999999.9, '99999999999999.9'];
        yield 'past 1e14, with cents' => [123456789012345.67, '123456789012345.67'];
        yield 'past 1e15' => [1234567890123456.0, '1234567890123456'];
    }

    #[DataProvider('floatAmounts')]
    public function test_float_amounts_are_sent_as_plain_decimal_strings(float $amount, string $sent): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201)->json(['data' => self::fixture('legacy_charge')]);

        $this->client()->charges->recordRefund('k3v9x2m7q8wz', ['amount' => $amount]);
        $this->client()->charges->simulate('k3v9x2m7q8wz', ['amount' => $amount]);

        [$refund, $simulation] = $this->http->requests;
        $this->assertSame($sent, self::body($refund)['amount']);
        $this->assertSame($sent, self::body($simulation)['amount']);
    }

    public function test_a_charges_float_amount_is_sent_as_a_string_and_its_metadata_as_it_is(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $this->client()->charges->create(['asset' => 'BTC', 'amount' => 49.9, 'currency' => 'EUR', 'metadata' => ['ratio' => 0.00005], 'customer' => ['metadata' => ['score' => 0.5]]]);

        $body = self::body($this->http->lastRequest());
        $this->assertSame('49.9', $body['amount']);
        $this->assertSame(['ratio' => 5.0E-5], $body['metadata']);
        $this->assertSame(['metadata' => ['score' => 0.5]], $body['customer']);
        $this->assertStringContainsString('"metadata":{"ratio":5.0e-5}', (string) $this->http->lastRequest()->getBody());
    }

    public function test_a_charges_float_amount_is_sent_to_the_14_significant_digits_the_api_reads(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201)->json(['data' => self::fixture('legacy_charge')], 201);

        $this->client()->charges->create(['asset' => 'BTC', 'amount' => 11 * 1.1, 'currency' => 'USD']);
        $this->client()->charges->create(['asset' => 'BTC', 'amount' => 1.1 + 2.2, 'currency' => 'USD']);

        [$first, $second] = $this->http->requests;
        $this->assertSame('12.1', self::body($first)['amount']);
        $this->assertSame('3.3', self::body($second)['amount']);
    }

    public function test_float_amounts_are_sent_the_same_whatever_serialize_precision_says(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201)->json(['data' => self::fixture('legacy_charge')], 201)->json(['data' => self::fixture('legacy_charge')]);
        $previous = (string) ini_get('serialize_precision');
        ini_set('serialize_precision', '17');

        try {
            $this->client()->charges->create(['asset' => 'BTC', 'amount' => 49.9, 'currency' => 'USD']);
            $this->client()->charges->recordRefund('k3v9x2m7q8wz', ['amount' => 0.1 * 3]);
            $this->client()->charges->simulate('k3v9x2m7q8wz', ['amount' => 0.00005]);
        } finally {
            ini_set('serialize_precision', $previous);
        }

        [$charge, $refund, $simulation] = $this->http->requests;
        $this->assertSame('49.9', self::body($charge)['amount']);
        $this->assertSame('0.3', self::body($refund)['amount']);
        $this->assertSame('0.00005', self::body($simulation)['amount']);
    }

    public function test_float_amounts_are_written_with_a_decimal_point_whatever_the_locale(): void
    {
        $previous = (string) setlocale(LC_NUMERIC, '0');

        if (setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'de_DE', 'German_Germany.1252') === false) {
            $this->markTestSkipped('No locale that writes a decimal comma is installed.');
        }

        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        try {
            $this->client()->charges->recordRefund('k3v9x2m7q8wz', ['amount' => 12.5]);
        } finally {
            setlocale(LC_NUMERIC, $previous);
        }

        $this->assertSame('12.5', self::body($this->http->lastRequest())['amount']);
    }

    public function test_an_amount_that_is_not_a_finite_number_is_refused_before_a_request_is_sent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        try {
            $this->client()->charges->recordRefund('k3v9x2m7q8wz', ['amount' => INF]);
        } finally {
            $this->assertSame([], $this->http->requests);
        }
    }

    public function test_a_refund_is_recorded(): void
    {
        $this->http->json(['data' => self::fixture('legacy_charge')], 201);

        $this->client()->charges->recordRefund('k3v9x2m7q8wz', ['amount' => '0.0005', 'txid' => 'c1f0e2d3', 'reason' => 'Partial refund']);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/refunds', $request->getUri()->getPath());
        $this->assertSame(['amount' => '0.0005', 'txid' => 'c1f0e2d3', 'reason' => 'Partial refund'], self::body($request));
    }

    public function test_a_refund_is_started_and_read_into_typed_properties(): void
    {
        $this->http->json(['data' => self::fixture('refund_request')], 201);

        $refundRequest = $this->client()->charges->startRefund('k3v9x2m7q8wz', ['amount' => 0.0005, 'reason' => 'Order canceled'], 'refund-1042-1');

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/charges/k3v9x2m7q8wz/refund-requests', $request->getUri()->getPath());
        $this->assertSame('refund-1042-1', $request->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['amount' => '0.0005', 'reason' => 'Order canceled'], self::body($request));

        $this->assertSame('r8k2m4q7xw3e', $refundRequest->id);
        $this->assertSame('k3v9x2m7q8wz', $refundRequest->charge);
        $this->assertSame(RefundRequestStatus::Refunded->value, $refundRequest->status);
        $this->assertTrue($refundRequest->isRefunded());
        $this->assertFalse($refundRequest->isOpen());
        $this->assertSame('0.0005', $refundRequest->amount);
        $this->assertSame('customer', $refundRequest->addressGivenBy);
        $this->assertNull($refundRequest->addressUrl);
        $this->assertSame(3, $refundRequest->confirmations);
        $this->assertSame($refundRequest->txid, $refundRequest->detectedTxid);
        $this->assertEquals(new DateTimeImmutable('2026-12-10T09:00:00Z'), $refundRequest->linkExpiresAt);
        $this->assertNull($refundRequest->canceledAt);
        $refund = $refundRequest->refund;
        $this->assertNotNull($refund);
        $this->assertSame('CN-0007', $refund->number);
        $this->assertSame('30.00', $refund->fiatAmount);
        $this->assertSame('https://velirapay.com/c/k3v9x2m7q8wz/credit-notes/CN-0007', $refund->creditNoteUrl);
        $this->assertEquals(new DateTimeImmutable('2026-11-26T10:00:00Z'), $refund->confirmedOnChainAt);
    }

    public function test_a_started_refund_is_listed_given_its_address_and_hash_completed_resent_and_canceled(): void
    {
        $open = ['data' => [...self::fixture('refund_request'), 'status' => 'awaiting_address', 'refund' => null]];

        $this->http->json(['data' => [$open['data']], 'links' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 1]])
            ->json($open)->json($open)->json($open)->json($open)->json($open)->json($open)->json($open);

        $page = $this->client()->charges->refundRequests('k3v9 x2', ['per_page' => 25]);
        $this->assertTrue($page->data[0]->isOpen());
        $this->assertNull($page->data[0]->refund);
        $this->client()->charges->retrieveRefundRequest('k3v9x2m7q8wz', 'r8k2m4q7xw3e');
        $this->client()->charges->setRefundAddress('k3v9x2m7q8wz', 'r8k2m4q7xw3e', ['address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq']);
        $this->client()->charges->markRefundSent('k3v9x2m7q8wz', 'r8k2m4q7xw3e', ['txid' => 'c1f0e2d3'], 'sent-1');
        $this->client()->charges->completeRefund('k3v9x2m7q8wz', 'r8k2m4q7xw3e');
        $this->client()->charges->completeRefund('k3v9x2m7q8wz', 'r8k2m4q7xw3e', ['txid' => 'c1f0e2d3']);
        $this->client()->charges->resendRefundLink('k3v9x2m7q8wz', 'r8k2m4q7xw3e');
        $this->client()->charges->cancelRefund('k3v9x2m7q8wz', 'r8k2m4q7xw3e', 'cancel-1');

        $sent = array_map(static fn ($request): array => [$request->getMethod(), $request->getUri()->getPath(), (string) $request->getBody(), $request->getHeaderLine('Idempotency-Key')], $this->http->requests);

        $this->assertSame([
            ['GET', '/v1/charges/k3v9%20x2/refund-requests', '', ''],
            ['GET', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e', '', ''],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/address', '{"address":"bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq"}', ''],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/sent', '{"txid":"c1f0e2d3"}', 'sent-1'],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/complete', '', ''],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/complete', '{"txid":"c1f0e2d3"}', ''],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/resend', '', ''],
            ['POST', '/v1/charges/k3v9x2m7q8wz/refund-requests/r8k2m4q7xw3e/cancel', '', 'cancel-1'],
        ], $sent);
        $this->assertSame('per_page=25', $this->http->requests[0]->getUri()->getQuery());
    }
}
