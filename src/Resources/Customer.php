<?php

declare(strict_types=1);

namespace VeliraPay\Resources;

/**
 * What is known about the customer paying a charge, including the signals that help spot fraud.
 */
final class Customer extends ApiResource
{
    /**
     * Create a new customer.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        array $attributes,
        /** The customer's email address. */
        public readonly ?string $email,
        /** The customer's name. */
        public readonly ?string $name,
        /** The IP address the customer paid from, recorded by the checkout or passed when the charge was created. */
        public readonly ?string $ipAddress,
        /** The user agent of the browser the customer paid from. */
        public readonly ?string $userAgent,
        /** Your own id for the customer. */
        public readonly ?string $reference,
        /** The customer's phone number. */
        public readonly ?string $phone,
        /** The customer's country, as an ISO 3166 two-letter code. */
        public readonly ?string $country,
        /** Anything else you passed about the customer. */
        public readonly array $metadata,
        /** The country the checkout's IP address is in, as an ISO 3166 two-letter code, or "T1" for Tor; null for a charge created through the API. */
        public readonly ?string $ipCountry = null,
        /** The number of the network (autonomous system) the IP address belongs to, such as 24940; null when it is not known. */
        public readonly ?int $ipAsn = null,
        /** Who runs that network, such as "Hetzner Online GmbH"; a customer on a hosting company's network is often a bot or someone hiding behind a server. */
        public readonly ?string $ipNetwork = null,
        /** The customer's business name, when they gave one. */
        public readonly ?string $businessName = null,
        /** The customer's tax or VAT number; a European VAT number comes back in upper case, without separators, with its country prefix, such as "DE123456789". */
        public readonly ?string $taxId = null,
        /** The customer's billing address, or null when none was given; when present, every part is read, null where it was not given. */
        public readonly ?Address $address = null,
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create a customer from its API attributes.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            attributes: $data,
            email: self::nullableString($data, 'email'),
            name: self::nullableString($data, 'name'),
            ipAddress: self::nullableString($data, 'ip_address'),
            userAgent: self::nullableString($data, 'user_agent'),
            reference: self::nullableString($data, 'reference'),
            phone: self::nullableString($data, 'phone'),
            country: self::nullableString($data, 'country'),
            metadata: self::map($data, 'metadata'),
            ipCountry: self::nullableString($data, 'ip_country'),
            ipAsn: self::nullableInt($data, 'ip_asn'),
            ipNetwork: self::nullableString($data, 'ip_network'),
            businessName: self::nullableString($data, 'business_name'),
            taxId: self::nullableString($data, 'tax_id'),
            address: self::object($data, 'address', Address::fromArray(...)),
        );
    }
}
