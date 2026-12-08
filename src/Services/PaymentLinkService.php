<?php

declare(strict_types=1);

namespace VeliraPay\Services;

use DateTimeInterface;
use Generator;
use VeliraPay\Enums\Asset;
use VeliraPay\Enums\Currency;
use VeliraPay\Enums\FeePayer;
use VeliraPay\Enums\PaymentLinkStatus;
use VeliraPay\Enums\PricingType;
use VeliraPay\Enums\QuestionType;
use VeliraPay\Exceptions\ApiException;
use VeliraPay\Exceptions\ConnectionException;
use VeliraPay\Page;
use VeliraPay\Resources\PaymentLink;

/**
 * The /v1/payment-links endpoints.
 */
final class PaymentLinkService extends Service
{
    /**
     * Create a payment link. A DateTimeInterface given as expires_at is sent as the same moment in UTC, and a YYYY-MM-DD date closes the link at the end of that day. Each of up to ten custom_fields needs only its label: a question without a type is short text, and min and max are strings, such as "1" or "2026-12-31".
     *
     * @param  array{title: string, pricing_type: PricingType|string, currency: Currency|string, amount?: numeric-string|int|float|null, description?: string|null, suggested_amounts?: list<numeric-string|int|float>|null, min_amount?: numeric-string|int|float|null, max_amount?: numeric-string|int|float|null, accepted_assets?: list<Asset|string>|null, success_url?: string|null, cancel_url?: string|null, collect_name?: bool, require_email?: bool, collect_billing_details?: bool, processing_fee_paid_by?: FeePayer|string|null, success_message?: string|null, custom_fields?: list<array{label: string, type?: QuestionType|string, required?: bool, placeholder?: string|null, help?: string|null, options?: list<string>|null, min?: string|null, max?: string|null, pattern?: string|null, pattern_hint?: string|null}>, expires_at?: DateTimeInterface|string|null, max_payments?: int|null}  $params
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function create(array $params, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('POST', '/v1/payment-links', self::decimals($params, 'amount', 'suggested_amounts', 'min_amount', 'max_amount'), $idempotencyKey));
    }

    /**
     * Retrieve a payment link by its id.
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function retrieve(string $id): PaymentLink
    {
        return PaymentLink::fromArray($this->request('GET', self::path('/v1/payment-links/%s', $id)));
    }

    /**
     * Change any of a payment link's fields. A DateTimeInterface given as expires_at is sent as the same moment in UTC, and custom_fields replaces every question the link asks.
     *
     * @param  array{title?: string, pricing_type?: PricingType|string, currency?: Currency|string, amount?: numeric-string|int|float|null, description?: string|null, suggested_amounts?: list<numeric-string|int|float>|null, min_amount?: numeric-string|int|float|null, max_amount?: numeric-string|int|float|null, accepted_assets?: list<Asset|string>|null, success_url?: string|null, cancel_url?: string|null, collect_name?: bool, require_email?: bool, collect_billing_details?: bool, processing_fee_paid_by?: FeePayer|string|null, success_message?: string|null, custom_fields?: list<array{label: string, type?: QuestionType|string, required?: bool, placeholder?: string|null, help?: string|null, options?: list<string>|null, min?: string|null, max?: string|null, pattern?: string|null, pattern_hint?: string|null}>, expires_at?: DateTimeInterface|string|null, max_payments?: int|null}  $params
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function update(string $id, array $params, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('PATCH', self::path('/v1/payment-links/%s', $id), self::decimals($params, 'amount', 'suggested_amounts', 'min_amount', 'max_amount'), $idempotencyKey));
    }

    /**
     * List payment links, newest first.
     *
     * @param  array{status?: PaymentLinkStatus|string, accepting_payments?: bool, search?: string, page?: int, per_page?: int}  $params
     * @return Page<PaymentLink>
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function list(array $params = []): Page
    {
        return $this->page('/v1/payment-links', $params, PaymentLink::fromArray(...));
    }

    /**
     * Iterate over every payment link, newest first, fetching pages as they are reached.
     *
     * @param  array{status?: PaymentLinkStatus|string, search?: string, per_page?: int}  $params
     * @return Generator<int, PaymentLink>
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function iterator(array $params = []): Generator
    {
        yield from $this->list($params)->autoPagingIterator();
    }

    /**
     * Archive a payment link so it stops taking payments.
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function archive(string $id, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('POST', self::path('/v1/payment-links/%s/archive', $id), null, $idempotencyKey));
    }

    /**
     * Restore an archived payment link.
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function restore(string $id, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('DELETE', self::path('/v1/payment-links/%s/archive', $id), null, $idempotencyKey));
    }
}
