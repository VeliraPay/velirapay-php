<?php

declare(strict_types=1);

namespace VeliraPay\Enums;

/**
 * The plans an account can be on: free, or Pro, which keeps a lower fee of every payment: see feePercent on the account.
 */
enum PlanName: string
{
    case Free = 'free';
    case Pro = 'pro';
}
