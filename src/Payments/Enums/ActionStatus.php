<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * How an action on an order ended (actions[].status).
 */
enum ActionStatus: string
{
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
}
