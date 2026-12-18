<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * Where an Apple Pay order of the business's own page or app is created from (application_type).
 */
enum ApplicationType: string
{
    case WEB = 'web';
    case MOBILE = 'mobile';
}
