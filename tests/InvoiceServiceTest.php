<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use DateTimeImmutable;
use DateTimeZone;
use VeliraPay\Enums\InvoiceStatus;
use VeliraPay\Resources\Invoice;

final class InvoiceServiceTest extends TestCase
{
    public function test_invalid_invoice_dates_are_not_rolled_forward_or_read_relative_to_today(): void
    {
        $invoice = Invoice::fromArray([
            'due_at' => '2026-02-29',
            'expires_at' => '2026-04-31T12:30:45Z',
            'paid_at' => 'now',
            'voided_at' => '2026-11-20T24:00:00Z',
            'sent_at' => '2026-11-20T09:00:00+24:00',
        ]);

        $this->assertNull($invoice->dueAt);
        $this->assertNull($invoice->expiresAt);
        $this->assertNull($invoice->paidAt);
        $this->assertNull($invoice->voidedAt);
        $this->assertNull($invoice->sentAt);
    }

    public function test_invoice_times_without_offsets_are_utc_while_explicit_offsets_and_fractions_are_kept(): void
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            $invoice = Invoice::fromArray([
                'due_at' => '2028-02-29',
                'created_at' => '2028-02-28 09:00:00',
                'sent_at' => '2028-02-28T15:15:00.123456+05:30',
            ]);
        } finally {
            date_default_timezone_set($timezone);
        }

        $this->assertEquals(new DateTimeImmutable('2028-02-29T00:00:00Z'), $invoice->dueAt);
        $this->assertEquals(new DateTimeImmutable('2028-02-28T09:00:00Z'), $invoice->createdAt);
        $this->assertSame('2028-02-28T15:15:00.123456+05:30', $invoice->sentAt?->format('Y-m-d\TH:i:s.uP'));
    }

    public function test_an_invoice_is_created_with_its_due_date_as_a_day(): void
    {
        $this->http->json(['data' => self::fixture('legacy_invoice')], 201);

        $invoice = $this->client()->invoices->create([
            'customer_name' => 'Grace Hopper',
            'customer_email' => 'grace@example.com',
            'currency' => 'USD',
            'items' => [
                ['description' => 'Consulting', 'quantity' => 10, 'unit_amount' => '100.00'],
                ['description' => 'Hosting', 'quantity' => '2.5', 'unit_amount' => '100.00'],
            ],
            'due_at' => new DateTimeImmutable('2026-10-15 22:30:00', new DateTimeZone('America/New_York')),
            'success_url' => 'https://example.com/orders/1042',
            'cancel_url' => 'https://example.com/checkout',
            'send_email' => true,
        ]);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/invoices', $request->getUri()->getPath());
        $this->assertSame('2026-10-15', self::body($request)['due_at']);
        $this->assertTrue(self::body($request)['send_email']);
        $this->assertSame('https://example.com/orders/1042', self::body($request)['success_url']);
        $this->assertSame('https://example.com/checkout', self::body($request)['cancel_url']);
        $this->assertSame('w7c2h5j9d3kx', $invoice->id);
    }

    public function test_an_invoice_is_created_for_a_username_alone_with_its_expiry_in_utc_and_a_success_message(): void
    {
        $this->http
            ->json(['data' => ['customer_name' => 'buyer_1042', 'customer_email' => null] + self::fixture('legacy_invoice')], 201)
            ->json(['data' => self::fixture('legacy_invoice')], 201);
        $expiresAt = new DateTimeImmutable('2026-10-31 20:00:00', new DateTimeZone('America/New_York'));

        $invoice = $this->client()->invoices->create([
            'customer_name' => 'buyer_1042',
            'currency' => 'USD',
            'amount' => '1250.00',
            'expires_at' => $expiresAt,
            'success_message' => 'Thank you, your order is on its way.',
        ]);

        $this->assertSame([
            'customer_name' => 'buyer_1042',
            'currency' => 'USD',
            'amount' => '1250.00',
            'expires_at' => '2026-11-01T00:00:00+00:00',
            'success_message' => 'Thank you, your order is on its way.',
        ], self::body($this->http->lastRequest()));
        $this->assertSame('buyer_1042', $invoice->customerName);
        $this->assertNull($invoice->customerEmail);

        $this->client()->invoices->create(['customer_name' => 'buyer_1042', 'currency' => 'USD', 'amount' => '1250.00', 'expires_at' => '2026-10-31']);

        $this->assertSame('2026-10-31', self::body($this->http->lastRequest())['expires_at']);
    }

    public function test_an_invoices_float_amounts_are_sent_as_plain_decimal_strings(): void
    {
        $this->http->json(['data' => self::fixture('legacy_invoice')], 201)->json(['data' => self::fixture('legacy_invoice')], 201);

        $this->client()->invoices->create([
            'customer_name' => 'Grace Hopper',
            'customer_email' => 'grace@example.com',
            'currency' => 'USD',
            'items' => [['description' => 'Hosting', 'quantity' => 2.5, 'unit_amount' => 99.99]],
        ]);

        $this->assertSame([['description' => 'Hosting', 'quantity' => '2.5', 'unit_amount' => '99.99']], self::body($this->http->lastRequest())['items']);

        $this->client()->invoices->create(['customer_name' => 'Grace Hopper', 'customer_email' => 'grace@example.com', 'currency' => 'USD', 'amount' => 350.0]);

        $this->assertSame('350', self::body($this->http->lastRequest())['amount']);
    }

    public function test_an_invoice_is_created_with_tax_and_a_discount_and_reads_its_breakdown(): void
    {
        $this->http->json(['data' => [...self::fixture('legacy_invoice'), 'subtotal' => '1250.00', 'discount' => '125.00', 'discount_percent' => '10.00', 'tax' => '225.00', 'amount' => '1350.00', 'items' => [
            ['description' => 'Consulting', 'quantity' => '10', 'unit_amount' => '100.00', 'tax_rate' => '20.00', 'total' => '1000.00'],
            ['description' => 'Hosting', 'quantity' => '2.5', 'unit_amount' => '100.00', 'tax_rate' => null, 'total' => '250.00'],
        ]]], 201);

        $invoice = $this->client()->invoices->create([
            'customer_name' => 'Grace Hopper',
            'currency' => 'USD',
            'items' => [['description' => 'Consulting', 'quantity' => 10, 'unit_amount' => '100.00', 'tax_rate' => 20.0], ['description' => 'Hosting', 'quantity' => 2.5, 'unit_amount' => '100.00']],
            'discount_percent' => 10.0,
        ]);

        $body = self::body($this->http->lastRequest());
        $this->assertSame([['description' => 'Consulting', 'quantity' => 10, 'unit_amount' => '100.00', 'tax_rate' => '20'], ['description' => 'Hosting', 'quantity' => '2.5', 'unit_amount' => '100.00']], $body['items']);
        $this->assertSame('10', $body['discount_percent']);
        $this->assertSame('1250.00', $invoice->subtotal);
        $this->assertSame('125.00', $invoice->discount);
        $this->assertSame('10.00', $invoice->discountPercent);
        $this->assertSame('225.00', $invoice->tax);
        $this->assertSame('20.00', $invoice->items[0]->taxRate);
        $this->assertNull($invoice->items[1]->taxRate);
    }

    public function test_an_invoice_is_created_with_billing_details(): void
    {
        $this->http->json(['data' => self::fixture('legacy_invoice')], 201);

        $this->client()->invoices->create([
            'customer_name' => 'Grace Hopper',
            'customer_business_name' => 'Compilers Inc',
            'customer_tax_id' => 'DE123456789',
            'customer_address' => ['line1' => '1 Analytical Way', 'city' => 'Austin', 'state' => 'TX', 'country' => 'US'],
            'collect_billing_details' => true,
            'currency' => 'USD',
            'amount' => '1250.00',
        ]);

        $body = self::body($this->http->lastRequest());
        $this->assertSame('Compilers Inc', $body['customer_business_name']);
        $this->assertSame('DE123456789', $body['customer_tax_id']);
        $this->assertSame(['line1' => '1 Analytical Way', 'city' => 'Austin', 'state' => 'TX', 'country' => 'US'], $body['customer_address']);
        $this->assertTrue($body['collect_billing_details']);
    }

    public function test_an_invoice_without_billing_details_reads_them_as_null(): void
    {
        $this->http->json(['data' => ['customer_business_name' => null, 'customer_tax_id' => null, 'customer_address' => null, 'collect_billing_details' => false] + self::fixture('legacy_invoice')]);

        $invoice = $this->client()->invoices->retrieve('w7c2h5j9d3kx');

        $this->assertNull($invoice->customerBusinessName);
        $this->assertNull($invoice->customerTaxId);
        $this->assertNull($invoice->customerAddress);
        $this->assertFalse($invoice->collectBillingDetails);
    }

    public function test_an_invoice_is_read_into_typed_properties(): void
    {
        $this->http->json(['data' => self::fixture('legacy_invoice')]);

        $invoice = $this->client()->invoices->retrieve('w7c2h5j9d3kx');

        $this->assertSame('/v1/invoices/w7c2h5j9d3kx', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame('INV-0042', $invoice->number);
        $this->assertSame(InvoiceStatus::Open->value, $invoice->status);
        $this->assertTrue($invoice->isOpen());
        $this->assertFalse($invoice->overdue);
        $this->assertSame('Grace Hopper', $invoice->customerName);
        $this->assertSame('grace@example.com', $invoice->customerEmail);
        $this->assertSame('Compilers Inc', $invoice->customerBusinessName);
        $this->assertSame('DE123456789', $invoice->customerTaxId);
        $this->assertSame('1 Analytical Way', $invoice->customerAddress?->line1);
        $this->assertNull($invoice->customerAddress->line2);
        $this->assertSame('Austin', $invoice->customerAddress->city);
        $this->assertSame('78701', $invoice->customerAddress->postalCode);
        $this->assertSame('TX', $invoice->customerAddress->state);
        $this->assertSame('US', $invoice->customerAddress->country);
        $this->assertTrue($invoice->collectBillingDetails);
        $this->assertSame('1250.00', $invoice->amount);
        $this->assertCount(2, $invoice->items);
        $this->assertSame('2.5', $invoice->items[1]->quantity);
        $this->assertSame('250.00', $invoice->items[1]->total);
        $this->assertEquals(new DateTimeImmutable('2026-10-15T00:00:00Z'), $invoice->dueAt);
        $this->assertEquals(new DateTimeImmutable('2026-10-31T23:59:59Z'), $invoice->expiresAt);
        $this->assertSame('https://velirapay.com/i/w7c2h5j9d3kx', $invoice->hostedUrl);
        $this->assertSame('https://velirapay.com/i/w7c2h5j9d3kx/document', $invoice->documentUrl);
        $this->assertSame('https://example.com/orders/1042', $invoice->successUrl);
        $this->assertNull($invoice->cancelUrl);
        $this->assertSame('Thank you, your order is on its way.', $invoice->successMessage);
        $this->assertNull($invoice->subtotal);
        $this->assertNull($invoice->discountPercent);
        $this->assertNull($invoice->tax);
        $this->assertSame([['id' => 'm2q7w4e9r1ty', 'status' => 'expired', 'asset' => 'ETH', 'paid_at' => null, 'accepted_at' => null]], $invoice->charges);
        $this->assertEquals(new DateTimeImmutable('2026-09-21T08:00:00Z'), $invoice->sentAt);
        $this->assertNull($invoice->paidAt);
    }

    public function test_an_invoice_is_sent_and_voided(): void
    {
        $this->http
            ->json(['data' => self::fixture('legacy_invoice')])
            ->json(['data' => ['status' => 'void'] + self::fixture('legacy_invoice')]);

        $this->client()->invoices->send('w7c2h5j9d3kx');

        $this->assertSame('POST', $this->http->lastRequest()->getMethod());
        $this->assertSame('/v1/invoices/w7c2h5j9d3kx/send', $this->http->lastRequest()->getUri()->getPath());

        $invoice = $this->client()->invoices->void('w7c2h5j9d3kx');

        $this->assertSame('POST', $this->http->lastRequest()->getMethod());
        $this->assertSame('/v1/invoices/w7c2h5j9d3kx/void', $this->http->lastRequest()->getUri()->getPath());
        $this->assertTrue($invoice->isVoid());
    }

    public function test_invoices_are_listed_by_status(): void
    {
        $this->http->json(self::listResponse([self::fixture('legacy_invoice')]));

        $page = $this->client()->invoices->list(['status' => InvoiceStatus::Open]);

        $this->assertSame(['status' => 'open'], self::query($this->http->lastRequest()));
        $this->assertInstanceOf(Invoice::class, $page->data[0]);
    }
}
