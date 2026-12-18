<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * How a card payment was made (payment_detail.payment_option).
 */
enum PaymentOption: string
{
    case DIRECT_DEBIT = 'direct_debit';
    case RECURRENT = 'recurrent';
    case SUBSCRIPTION = 'subscription';
}
