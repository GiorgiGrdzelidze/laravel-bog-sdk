<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * What a card is saved for (save_card in the order request, payment_detail.saved_card_type in the details).
 */
enum SaveCardType: string
{
    case RECURRENT = 'recurrent';
    case SUBSCRIPTION = 'subscription';
}
