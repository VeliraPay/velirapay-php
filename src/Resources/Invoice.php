<?php

declare(strict_types=1);

namespace VeliraPay\Resources;

use DateTimeImmutable;
use VeliraPay\Enums\InvoiceStatus;

/**
 * A bill, paid through a hosted page in the coin the customer chooses.
 */
final class Invoice extends ApiResource
{
    /**
     * Create a new invoice.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<InvoiceItem>  $items
     * @param  list<array{id: string, status: string, asset: string, paid_at: DateTimeImmutable|null, accepted_at: DateTimeImmutable|null}>  $charges
     */
    public function __construct(
        array $attributes,
        /** The invoice's public code, also the last segment of its hosted URL. */
        public readonly string $id,
        /** The invoice number shown to the customer. */
        public readonly string $number,
        /** One of the InvoiceStatus values: open, paid or void. */
        public readonly string $status,
        /** Whether the invoice is open past its due date; null in a webhook from before VeliraPay sent it. */
        public readonly ?bool $overdue,
        /** The customer's name, such as their username, or null when the invoice was given only an email. */
        public readonly ?string $customerName,
        /** The customer's email address, or null when the invoice was given only a name and can therefore not be sent or reminded. */
        public readonly ?string $customerEmail,
        /** A note shown on the invoice. */
        public readonly ?string $memo,
        /** The total due. */
        public readonly string $amount,
        /** One of the Currency values: the fiat currency, such as "USD". */
        public readonly string $currency,
        /** The lines of an itemised invoice. */
        public readonly array $items,
        /** The day the invoice is due. */
        public readonly ?DateTimeImmutable $dueAt,
        /** The page where the customer pays. */
        public readonly string $hostedUrl,
        /** The printable invoice; null in a webhook from before VeliraPay sent it. */
        public readonly ?string $documentUrl,
        /** The charges made to pay the invoice, one per coin the customer tried; accepted_at is set when the charge became paid because you accepted a short or late payment. */
        public readonly array $charges,
        /** When the queue accepted the first invoice email. */
        public readonly ?DateTimeImmutable $sentAt,
        /** When the customer first opened it. */
        public readonly ?DateTimeImmutable $viewedAt,
        /** When it was paid. */
        public readonly ?DateTimeImmutable $paidAt,
        /** When it was voided. */
        public readonly ?DateTimeImmutable $voidedAt,
        /** When it was created. */
        public readonly ?DateTimeImmutable $createdAt,
        /** The page the customer is offered a button back to once they have paid. */
        public readonly ?string $successUrl = null,
        /** The page the customer can go back to from the invoice without paying. */
        public readonly ?string $cancelUrl = null,
        /** When the invoice stops taking new payments; a payment already started can still be finished, and an invoice still unpaid then is voided. */
        public readonly ?DateTimeImmutable $expiresAt = null,
        /** What the customer is told once they have paid, or null when the account's own message applies. */
        public readonly ?string $successMessage = null,
        /** What the items came to before the discount and tax, or null for an invoice whose items carry neither. */
        public readonly ?string $subtotal = null,
        /** What the discount took off the items before tax, or null when there is none. */
        public readonly ?string $discount = null,
        /** The percentage the discount took off, or null for a fixed discount or none. */
        public readonly ?string $discountPercent = null,
        /** The tax added on top of the items at their tax rates, after the discount, or null for an invoice without a breakdown. */
        public readonly ?string $tax = null,
        /** The customer's business name, when they gave one. */
        public readonly ?string $customerBusinessName = null,
        /** The customer's tax or VAT number; a European VAT number comes back in upper case, without separators, with its country prefix. */
        public readonly ?string $customerTaxId = null,
        /** The customer's billing address, or null when none was given. */
        public readonly ?Address $customerAddress = null,
        /** Whether the invoice's checkout asks the customer for their billing details. */
        public readonly bool $collectBillingDetails = false,
        /** One of the FeePayer values: who pays the processing fee once the customer picks a coin, or null to follow the account's default when they pay. */
        public readonly ?string $processingFeePaidBy = null,
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create an invoice from the API or from a webhook payload.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            attributes: $data,
            id: self::string($data, 'id', self::string($data, 'code')),
            number: self::string($data, 'number'),
            status: self::string($data, 'status'),
            overdue: self::nullableBool($data, 'overdue'),
            customerName: self::nullableString($data, 'customer_name'),
            customerEmail: self::nullableString($data, 'customer_email'),
            memo: self::nullableString($data, 'memo'),
            amount: self::string($data, 'amount', '0'),
            currency: self::string($data, 'currency'),
            items: self::objects($data, 'items', InvoiceItem::fromArray(...)),
            dueAt: self::date($data, 'due_at'),
            hostedUrl: self::string($data, 'hosted_url'),
            documentUrl: self::nullableString($data, 'document_url'),
            charges: array_map(static fn (array $charge): array => [
                'id' => self::string($charge, 'id', self::string($charge, 'code')),
                'status' => self::string($charge, 'status'),
                'asset' => self::string($charge, 'asset'),
                'paid_at' => self::date($charge, 'paid_at'),
                'accepted_at' => self::date($charge, 'accepted_at'),
            ], self::records($data, 'charges')),
            sentAt: self::date($data, 'sent_at'),
            viewedAt: self::date($data, 'viewed_at'),
            paidAt: self::date($data, 'paid_at'),
            voidedAt: self::date($data, 'voided_at'),
            createdAt: self::date($data, 'created_at'),
            successUrl: self::nullableString($data, 'success_url'),
            cancelUrl: self::nullableString($data, 'cancel_url'),
            expiresAt: self::date($data, 'expires_at'),
            successMessage: self::nullableString($data, 'success_message'),
            subtotal: self::nullableString($data, 'subtotal'),
            discount: self::nullableString($data, 'discount'),
            discountPercent: self::nullableString($data, 'discount_percent'),
            tax: self::nullableString($data, 'tax'),
            customerBusinessName: self::nullableString($data, 'customer_business_name'),
            customerTaxId: self::nullableString($data, 'customer_tax_id'),
            customerAddress: self::object($data, 'customer_address', Address::fromArray(...)),
            collectBillingDetails: self::bool($data, 'collect_billing_details'),
            processingFeePaidBy: self::nullableString($data, 'processing_fee_paid_by'),
        );
    }

    /**
     * Determine whether the status is open. An expired invoice cannot start a new payment.
     */
    public function isOpen(): bool
    {
        return $this->status === InvoiceStatus::Open->value;
    }

    /**
     * Determine whether the invoice was paid.
     */
    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::Paid->value;
    }

    /**
     * Determine whether the invoice was voided.
     */
    public function isVoid(): bool
    {
        return $this->status === InvoiceStatus::Void->value;
    }
}
