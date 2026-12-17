<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * Where an action on an order was started from (actions[].request_channel).
 */
enum RequestChannel: string
{
    case PUBLIC_API = 'public_api';
    case BUSINESS_MANAGER = 'business_manager';
    case SUPPORT = 'support';
}
