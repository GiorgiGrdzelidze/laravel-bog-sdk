<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The card's scheme (payment_detail.card_type).
 */
enum CardType: string
{
    case AMEX = 'amex';
    case MC = 'mc';
    case VISA = 'visa';
}
