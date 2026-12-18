<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Support;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Theme;

/**
 * The optional request headers of the Payments API.
 *
 * @internal
 */
final class Headers
{
    /**
     * An empty string counts as not given.
     *
     * @return array<string, string>
     *
     * @throws BogPaymentValidationException For a language or theme the bank does not list.
     */
    public static function of(?string $idempotencyKey = null, Language|string|null $language = null, Theme|string|null $theme = null): array
    {
        $headers = [];

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        if ($language !== null && $language !== '') {
            $case = $language instanceof Language ? $language : Language::tryFrom($language);
            if ($case === null) {
                throw new BogPaymentValidationException("The payment page language is 'ka' or 'en', not '{$language}'.");
            }
            $headers['Accept-Language'] = $case->value;
        }

        if ($theme !== null && $theme !== '') {
            $case = $theme instanceof Theme ? $theme : Theme::tryFrom($theme);
            if ($case === null) {
                throw new BogPaymentValidationException("The payment page theme is 'light' or 'dark', not '{$theme}'.");
            }
            $headers['Theme'] = $case->value;
        }

        return $headers;
    }
}
