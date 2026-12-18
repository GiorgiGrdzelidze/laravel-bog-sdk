<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The state of an order's split payment request (split.split_status).
 */
enum SplitStatus: string
{
    case CREATED = 'created';
    case PROCESSING = 'processing';
    case CANCELED = 'canceled';
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
}
