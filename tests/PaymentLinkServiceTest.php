<?php

declare(strict_types=1);

namespace VeliraPay\Tests;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use VeliraPay\Enums\Asset;
use VeliraPay\Enums\FeePayer;
use VeliraPay\Enums\PricingType;
use VeliraPay\Enums\QuestionType;
use VeliraPay\Resources\PaymentLink;

final class PaymentLinkServiceTest extends TestCase
{
    public function test_a_payment_link_is_created_with_enums_and_dates_converted(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')], 201);

        $link = $this->client()->paymentLinks->create([
            'title' => 'Tip jar',
            'pricing_type' => PricingType::Open,
            'currency' => 'USD',
            'suggested_amounts' => ['5.00', '10.00', '25.00'],
            'accepted_assets' => [Asset::BTC, 'ETH'],
            'custom_fields' => [['label' => 'Message', 'required' => false]],
            'expires_at' => new DateTimeImmutable('2026-12-31T23:59:59+00:00'),
        ]);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/payment-links', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Tip jar',
            'pricing_type' => 'open',
            'currency' => 'USD',
            'suggested_amounts' => ['5.00', '10.00', '25.00'],
            'accepted_assets' => ['BTC', 'ETH'],
            'custom_fields' => [['label' => 'Message', 'required' => false]],
            'expires_at' => '2026-12-31T23:59:59+00:00',
        ], self::body($request));
        $this->assertSame('p4n8r2t6y1ua', $link->id);
    }

    public function test_a_payment_links_expiry_is_sent_in_utc_and_the_date_given_is_left_alone(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')], 201)->json(['data' => self::fixture('payment_link')]);
        $expiresAt = new DateTime('2026-07-01 12:00:00', new DateTimeZone('America/New_York'));

        $this->client()->paymentLinks->create(['title' => 'Tip jar', 'pricing_type' => PricingType::Open, 'currency' => 'USD', 'expires_at' => $expiresAt]);

        $this->assertSame('2026-07-01T16:00:00+00:00', self::body($this->http->lastRequest())['expires_at']);
        $this->assertSame('America/New_York', $expiresAt->getTimezone()->getName());

        $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['expires_at' => new DateTimeImmutable('2026-12-31 23:59:59', new DateTimeZone('Europe/Paris'))]);

        $this->assertSame('2026-12-31T22:59:59+00:00', self::body($this->http->lastRequest())['expires_at']);
    }

    public function test_a_payment_links_float_amounts_are_sent_as_plain_decimal_strings(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')], 201)->json(['data' => self::fixture('payment_link')]);

        $this->client()->paymentLinks->create(['title' => 'Tip jar', 'pricing_type' => PricingType::Open, 'currency' => 'USD', 'suggested_amounts' => [5.0, '10.00', 25.5], 'min_amount' => 0.5, 'max_amount' => 500]);

        $body = self::body($this->http->lastRequest());
        $this->assertSame(['5', '10.00', '25.5'], $body['suggested_amounts']);
        $this->assertSame('0.5', $body['min_amount']);
        $this->assertSame(500, $body['max_amount']);

        $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['pricing_type' => PricingType::Fixed, 'amount' => 19.99]);

        $this->assertSame('19.99', self::body($this->http->lastRequest())['amount']);
    }

    public function test_typed_questions_are_sent_with_their_settings(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')], 201)->json(['data' => self::fixture('payment_link')]);

        $this->client()->paymentLinks->create([
            'title' => 'Tip jar',
            'pricing_type' => PricingType::Open,
            'currency' => 'USD',
            'custom_fields' => [
                ['label' => 'Plan', 'type' => QuestionType::Select, 'required' => true, 'options' => ['Monthly', 'Yearly']],
                ['label' => 'Order number', 'type' => 'text', 'pattern' => 'ORD-[0-9]{6}', 'pattern_hint' => 'Write it as ORD-123456.'],
                ['label' => 'Message'],
            ],
        ]);

        $this->assertSame([
            ['label' => 'Plan', 'type' => 'select', 'required' => true, 'options' => ['Monthly', 'Yearly']],
            ['label' => 'Order number', 'type' => 'text', 'pattern' => 'ORD-[0-9]{6}', 'pattern_hint' => 'Write it as ORD-123456.'],
            ['label' => 'Message'],
        ], self::body($this->http->lastRequest())['custom_fields']);

        $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['custom_fields' => [['label' => 'Seats', 'type' => QuestionType::Number, 'min' => '1', 'max' => '20']]]);

        $this->assertSame([['label' => 'Seats', 'type' => 'number', 'min' => '1', 'max' => '20']], self::body($this->http->lastRequest())['custom_fields']);
    }

    public function test_a_question_saved_before_types_reads_as_short_text(): void
    {
        $this->http->json(['data' => [...self::fixture('payment_link'), 'custom_fields' => [['label' => 'Message', 'required' => false]]]]);

        $link = $this->client()->paymentLinks->retrieve('p4n8r2t6y1ua');

        $this->assertSame([['label' => 'Message', 'type' => 'text', 'required' => false, 'placeholder' => null, 'help' => null, 'options' => null, 'min' => null, 'max' => null, 'pattern' => null, 'pattern_hint' => null]], $link->customFields);
    }

    public function test_a_payment_link_is_created_and_updated_with_collect_billing_details(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')], 201)->json(['data' => self::fixture('payment_link')]);

        $this->client()->paymentLinks->create(['title' => 'Tip jar', 'pricing_type' => 'open', 'currency' => 'USD', 'collect_billing_details' => true]);
        $this->assertTrue(self::body($this->http->lastRequest())['collect_billing_details']);

        $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['collect_billing_details' => false]);
        $this->assertFalse(self::body($this->http->lastRequest())['collect_billing_details']);
    }

    public function test_a_payment_link_says_who_pays_the_processing_fee_and_can_follow_the_account_again(): void
    {
        $this->http->json(['data' => [...self::fixture('payment_link'), 'processing_fee_paid_by' => 'customer']], 201)->json(['data' => [...self::fixture('payment_link'), 'processing_fee_paid_by' => null]]);

        $link = $this->client()->paymentLinks->create(['title' => 'Tip jar', 'pricing_type' => 'open', 'currency' => 'USD', 'processing_fee_paid_by' => FeePayer::Customer]);
        $this->assertSame('customer', self::body($this->http->lastRequest())['processing_fee_paid_by']);
        $this->assertSame(FeePayer::Customer->value, $link->processingFeePaidBy);

        $link = $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['processing_fee_paid_by' => null]);
        $this->assertArrayHasKey('processing_fee_paid_by', self::body($this->http->lastRequest()));
        $this->assertNull($link->processingFeePaidBy);
    }

    public function test_a_payment_link_from_before_billing_details_reads_them_as_off(): void
    {
        $data = self::fixture('payment_link');
        unset($data['collect_billing_details']);
        $this->http->json(['data' => $data]);

        $this->assertFalse($this->client()->paymentLinks->retrieve('p4n8r2t6y1ua')->collectBillingDetails);
    }

    public function test_a_payment_link_is_read_into_typed_properties(): void
    {
        $this->http->json(['data' => self::fixture('payment_link')]);

        $link = $this->client()->paymentLinks->retrieve('p4n8r2t6y1ua');

        $this->assertSame('/v1/payment-links/p4n8r2t6y1ua', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame('Tip jar', $link->title);
        $this->assertSame(PricingType::Open->value, $link->pricingType);
        $this->assertFalse($link->hasFixedAmount());
        $this->assertNull($link->amount);
        $this->assertSame(['5.00', '10.00', '25.00'], $link->suggestedAmounts);
        $this->assertSame('1.00', $link->minAmount);
        $this->assertSame('500.00', $link->maxAmount);
        $this->assertNull($link->acceptedAssets);
        $this->assertTrue($link->isActive());
        $this->assertTrue($link->collectName);
        $this->assertFalse($link->requireEmail);
        $this->assertTrue($link->collectBillingDetails);
        $this->assertSame([
            ['label' => 'Message', 'type' => 'textarea', 'required' => false, 'placeholder' => 'Say something nice', 'help' => null, 'options' => null, 'min' => null, 'max' => '500', 'pattern' => null, 'pattern_hint' => null],
            ['label' => 'Plan', 'type' => 'select', 'required' => true, 'placeholder' => null, 'help' => 'You can change it later.', 'options' => ['Monthly', 'Yearly'], 'min' => null, 'max' => null, 'pattern' => null, 'pattern_hint' => null],
        ], $link->customFields);
        $this->assertNull($link->expiresAt);
        $this->assertSame(100, $link->maxPayments);
        $this->assertTrue($link->acceptingPayments);
        $this->assertSame(12, $link->viewsCount);
        $this->assertSame('https://velirapay.com/pay/p4n8r2t6y1ua', $link->checkoutUrl);
        $this->assertEquals(new DateTimeImmutable('2026-09-02T08:30:00Z'), $link->updatedAt);
    }

    public function test_a_payment_link_is_updated(): void
    {
        $this->http->json(['data' => ['title' => 'Coffee'] + self::fixture('payment_link')]);

        $link = $this->client()->paymentLinks->update('p4n8r2t6y1ua', ['title' => 'Coffee', 'accepted_assets' => null]);

        $request = $this->http->lastRequest();
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/payment-links/p4n8r2t6y1ua', $request->getUri()->getPath());
        $this->assertSame(['title' => 'Coffee', 'accepted_assets' => null], self::body($request));
        $this->assertSame('Coffee', $link->title);
    }

    public function test_a_payment_link_is_archived_and_restored(): void
    {
        $this->http
            ->json(['data' => ['status' => 'archived'] + self::fixture('payment_link')])
            ->json(['data' => self::fixture('payment_link')]);

        $archived = $this->client()->paymentLinks->archive('p4n8r2t6y1ua');

        $this->assertSame('POST', $this->http->lastRequest()->getMethod());
        $this->assertSame('/v1/payment-links/p4n8r2t6y1ua/archive', $this->http->lastRequest()->getUri()->getPath());
        $this->assertTrue($archived->isArchived());

        $restored = $this->client()->paymentLinks->restore('p4n8r2t6y1ua');

        $this->assertSame('DELETE', $this->http->lastRequest()->getMethod());
        $this->assertSame('/v1/payment-links/p4n8r2t6y1ua/archive', $this->http->lastRequest()->getUri()->getPath());
        $this->assertTrue($restored->isActive());
    }

    public function test_payment_links_are_listed(): void
    {
        $this->http->json(self::listResponse([self::fixture('payment_link')]));

        $page = $this->client()->paymentLinks->list(['per_page' => 10]);

        $this->assertSame(['per_page' => '10'], self::query($this->http->lastRequest()));
        $this->assertInstanceOf(PaymentLink::class, $page->data[0]);
    }
}
