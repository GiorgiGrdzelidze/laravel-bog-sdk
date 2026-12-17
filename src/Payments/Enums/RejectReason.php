<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The two fixed values of reject_reason; any other value is the payment response code's description.
 */
enum RejectReason: string
{
    case EXPIRATION = 'expiration';
    case UNKNOWN = 'unknown';
}
