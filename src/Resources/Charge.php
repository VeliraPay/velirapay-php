<?php

declare(strict_types=1);

namespace VeliraPay\Resources;

use DateTimeImmutable;
use VeliraPay\Enums\ChargeStatus;
use VeliraPay\Enums\QuestionType;

/**
 * A single payment in one coin, with the rate locked and a deposit address of its own.
 */
final class Charge extends ApiResource
{
    /**
     * Everything known about who pays, including the IP address and browser they paid from.
     */
    public readonly Customer $customer;

    /**
     * Create a new charge.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<Refund>  $refunds
     * @param  list<Transaction>  $transactions
     * @param  list<array{event: string, time: DateTimeImmutable|null}>  $timeline
     * @param  list<array{label: string, value: string, type: string}>  $customFields
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        array $attributes,
        /** The charge's public code, also the last segment of its checkout URL. */
        public readonly string $id,
        /** One of the ChargeStatus values: pending, underpaid, paid, expired or canceled. */
        public readonly string $status,
        /** The code of the payment link the charge was made through. */
        public readonly ?string $paymentLink,
        /** The code of the invoice the charge pays. */
        public readonly ?string $invoice,
        /** The merchant's description of the charge. */
        public readonly ?string $description,
        /** The price, in fiat: what the customer owes before any processing fee they pay on top (see processingSurcharge). */
        public readonly string $fiatAmount,
        /** One of the Currency values: the fiat currency, such as "USD". */
        public readonly string $fiatCurrency,
        /** One of the Asset values: the coin and network paid with, such as "BTC" or "USDT". It can change once, when the charge's address was paid in the other coin it takes: see switchedFrom. */
        public readonly string $asset,
        /** The exact amount of the coin to send, with any network surcharge and any processing fee the customer pays; after a switch, of the coin that arrived. */
        public readonly string $assetAmount,
        /** What has been credited so far, or null before anything arrived. */
        public readonly ?string $receivedAmount,
        /** What is still missing. */
        public readonly string $remainingAmount,
        /** Whether the customer sent more than the overpayment threshold allows. */
        public readonly bool $overpaid,
        /** How much has been recorded as refunded. */
        public readonly string $refundedAmount,
        /** The refunds recorded against the charge; absent from webhooks. */
        public readonly array $refunds,
        /** Fiat per one unit of the coin, locked when the charge was created, or when it was quoted again in the coin that arrived. */
        public readonly string $exchangeRate,
        /** The address the customer pays into. */
        public readonly string $depositAddress,
        /** The transfers seen into the deposit address. */
        public readonly array $transactions,
        /** The charge's history, oldest first; absent from webhooks and from charges embedded in events. */
        public readonly array $timeline,
        /** The customer's email address. */
        public readonly ?string $customerEmail,
        /** The customer's name. */
        public readonly ?string $customerName,
        /** Labelled details: the customer's answers to the payment link's questions, or what was passed when creating the charge. Each value is a string (a ticked checkbox is "yes", a phone number E.164, a country its two-letter code), and type is the question's QuestionType value, "text" for details passed when creating the charge or kept before types. */
        public readonly array $customFields,
        /** The merchant's own key-value data. */
        public readonly array $metadata,
        /** The hosted checkout page to send the customer to; absent from webhooks. */
        public readonly ?string $checkoutUrl,
        /** The customer's receipt, once the charge is paid; absent from webhooks. */
        public readonly ?string $receiptUrl,
        /** When the locked rate runs out. */
        public readonly ?DateTimeImmutable $expiresAt,
        /** When the charge was paid. */
        public readonly ?DateTimeImmutable $paidAt,
        /** When the charge was created. */
        public readonly ?DateTimeImmutable $createdAt,
        ?Customer $customer = null,
        /** The code of the coupon the customer used. */
        public readonly ?string $coupon = null,
        /** What the coupon took off, in fiat; fiatAmount is already the lower price. */
        public readonly ?string $discountAmount = null,
        /** The page the customer is offered a button back to once they have paid; absent from webhooks. */
        public readonly ?string $successUrl = null,
        /** The page the customer can go back to from the checkout without paying; absent from webhooks. */
        public readonly ?string $cancelUrl = null,
        /** What the customer is told once they have paid; absent from webhooks. */
        public readonly ?string $successMessage = null,
        /** What of assetAmount the customer pays on top of the price for the network, which VeliraPay keeps; null for a coin without one. After a switch, that of the coin that arrived. */
        public readonly ?string $networkSurcharge = null,
        /** The title of the payment link the charge was made through, in webhooks alone; null in the API's answers. */
        public readonly ?string $paymentLinkTitle = null,
        /** The number of the invoice the charge pays, such as "INV-0042", in webhooks alone; null in the API's answers. */
        public readonly ?string $invoiceNumber = null,
        /** The quote the charge first had, when it closed with nothing in its own coin while the other coin its address takes (TRX or USDT_TRON) arrived, and VeliraPay quoted it again in that one; null for almost every charge. A charge switches once at most. */
        public readonly ?OriginalQuote $switchedFrom = null,
        /** The processing fee and forwarding limit fixed when the charge was quoted; null for older charges and VeliraPay's own billing. */
        public readonly ?ProcessingTerms $processingTerms = null,
        /** When you accepted a short or late payment as paid, which is how the charge became paid; null for a charge the payment itself covered. */
        public readonly ?DateTimeImmutable $acceptedAt = null,
        /** What of assetAmount the customer pays on top of the price for the processing fee, when processingFeePaidBy is customer: worked out from the rate in processingTerms so that what is left once the fee is taken is the whole price. Null while the merchant pays the fee. */
        public readonly ?string $processingSurcharge = null,
        /** One of the FeePayer values: who pays the processing fee on this charge, fixed when it was made. fiatAmount stays the price either way. */
        public readonly string $processingFeePaidBy = 'merchant',
        /** Whether the requested payment email was queued, or null when no outcome was returned. */
        public readonly ?bool $paymentRequestQueued = null,
    ) {
        parent::__construct($attributes);

        $this->customer = $customer ?? Customer::fromArray(['email' => $customerEmail, 'name' => $customerName]);
    }

    /**
     * Create a charge from the API or from a webhook payload.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            attributes: $data,
            id: self::string($data, 'id', self::string($data, 'code')),
            status: self::string($data, 'status'),
            paymentLink: self::reference($data, 'payment_link'),
            invoice: self::reference($data, 'invoice'),
            description: self::nullableString($data, 'description'),
            fiatAmount: self::string($data, 'fiat_amount', '0'),
            fiatCurrency: self::string($data, 'fiat_currency'),
            asset: self::string($data, 'asset'),
            assetAmount: self::string($data, 'asset_amount', '0'),
            receivedAmount: self::nullableString($data, 'received_amount'),
            remainingAmount: self::string($data, 'remaining_amount', '0'),
            overpaid: self::bool($data, 'overpaid'),
            refundedAmount: self::string($data, 'refunded_amount', '0'),
            refunds: self::objects($data, 'refunds', Refund::fromArray(...)),
            exchangeRate: self::string($data, 'exchange_rate', '0'),
            depositAddress: self::string($data, 'deposit_address'),
            transactions: self::objects($data, 'transactions', Transaction::fromArray(...)),
            timeline: array_map(static fn (array $entry): array => [
                'event' => self::string($entry, 'event'),
                'time' => self::date($entry, 'time'),
            ], self::records($data, 'timeline')),
            customerEmail: self::nullableString($data, 'customer_email'),
            customerName: self::nullableString($data, 'customer_name'),
            customer: Customer::fromArray(self::map($data, 'customer') + [
                'email' => self::nullableString($data, 'customer_email'),
                'name' => self::nullableString($data, 'customer_name'),
            ]),
            customFields: array_map(static fn (array $field): array => [
                'label' => self::string($field, 'label'),
                'value' => self::string($field, 'value'),
                'type' => self::string($field, 'type', QuestionType::Text->value),
            ], self::records($data, 'custom_fields')),
            metadata: self::map($data, 'metadata'),
            checkoutUrl: self::nullableString($data, 'checkout_url'),
            receiptUrl: self::nullableString($data, 'receipt_url'),
            expiresAt: self::date($data, 'expires_at'),
            paidAt: self::date($data, 'paid_at'),
            createdAt: self::date($data, 'created_at'),
            coupon: self::nullableString($data, 'coupon'),
            discountAmount: self::nullableString($data, 'discount_amount'),
            successUrl: self::nullableString($data, 'success_url'),
            cancelUrl: self::nullableString($data, 'cancel_url'),
            successMessage: self::nullableString($data, 'success_message'),
            networkSurcharge: self::nullableString($data, 'network_surcharge'),
            paymentLinkTitle: self::nullableString(self::map($data, 'payment_link'), 'title'),
            invoiceNumber: self::nullableString(self::map($data, 'invoice'), 'number'),
            switchedFrom: self::object($data, 'switched_from', OriginalQuote::fromArray(...)),
            processingTerms: self::object($data, 'processing_terms', ProcessingTerms::fromArray(...)),
            acceptedAt: self::date($data, 'accepted_at'),
            processingSurcharge: self::nullableString($data, 'processing_surcharge'),
            processingFeePaidBy: self::string($data, 'processing_fee_paid_by', 'merchant'),
            paymentRequestQueued: self::nullableBool($data, 'payment_request_queued'),
        );
    }

    /**
     * Determine whether the charge is waiting for its payment.
     */
    public function isPending(): bool
    {
        return $this->status === ChargeStatus::Pending->value;
    }

    /**
     * Determine whether less than the amount due has arrived.
     */
    public function isUnderpaid(): bool
    {
        return $this->status === ChargeStatus::Underpaid->value;
    }

    /**
     * Determine whether the charge is paid: its confirmed payment covered it, or you accepted a short or late payment, which sets acceptedAt.
     */
    public function isPaid(): bool
    {
        return $this->status === ChargeStatus::Paid->value;
    }

    /**
     * Determine whether the locked rate ran out before the charge was paid.
     */
    public function isExpired(): bool
    {
        return $this->status === ChargeStatus::Expired->value;
    }

    /**
     * Determine whether the charge was canceled.
     */
    public function isCanceled(): bool
    {
        return $this->status === ChargeStatus::Canceled->value;
    }

    /**
     * Determine whether the status is pending or underpaid, even if the rate lock has ended.
     */
    public function isOpen(): bool
    {
        return $this->isPending() || $this->isUnderpaid();
    }
}
