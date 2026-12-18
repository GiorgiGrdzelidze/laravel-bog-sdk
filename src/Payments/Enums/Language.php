<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The language of the payment page (Accept-Language header; lang in the details).
 */
enum Language: string
{
    case KA = 'ka';
    case EN = 'en';
}
