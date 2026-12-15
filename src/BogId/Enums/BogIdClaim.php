<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\BogId\Enums;

enum BogIdClaim: string
{
    case FPI = 'FPI';
    case DI = 'DI';
    case BI = 'BI';
    case CI = 'CI';
    case BPI = 'BPI';
    case PI = 'PI';

    public function description(): string
    {
        return match ($this) {
            self::FPI => 'Full personal info',
            self::DI => 'Document info',
            // the bank's BOG-ID documentation (now only archived) names BI "Birth info"
            self::BI => 'Birth info',
            self::CI => 'Contact info',
            self::BPI => 'Basic personal info',
            self::PI => 'Personal info',
        };
    }
}
