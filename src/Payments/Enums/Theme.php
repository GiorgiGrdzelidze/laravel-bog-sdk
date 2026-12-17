<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * The theme of the payment page (Theme header).
 */
enum Theme: string
{
    case LIGHT = 'light';
    case DARK = 'dark';
}
