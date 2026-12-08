<?php

declare(strict_types=1);

namespace VeliraPay\Enums;

/**
 * Who pays VeliraPay's processing fee: the merchant, out of what they are paid, or the customer, on top of the price.
 */
enum FeePayer: string
{
    case Merchant = 'merchant';
    case Customer = 'customer';
}
