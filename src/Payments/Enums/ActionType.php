<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The kind of an action on an order (actions[].action).
 */
enum ActionType: string
{
    case AUTHORIZE = 'authorize';
    case PARTIAL_AUTHORIZE = 'partial_authorize';
    case CANCEL_AUTHORIZE = 'cancel_authorize';
    case REFUND = 'refund';
    case PARTIAL_REFUND = 'partial_refund';
}
