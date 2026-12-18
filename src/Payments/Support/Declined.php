<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Support;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;

/**
 * Tells a refused saved-card payment from any other failed request.
 *
 * @internal
 */
final class Declined
{
    /**
     * The docs show one refusal: HTTP 400 {"message": "Payment declined because the card has expired"},
     * the wording of response code 105. A 400 whose message is the wording of a listed decline becomes
     * a BogPaymentDeclinedException; any other answer is returned as it came.
     */
    public static function orSame(BogHttpException $e): BogHttpException
    {
        if ($e->status !== 400) {
            return $e;
        }

        $code = PaymentResponseCode::fromDescription($e->bogMessage);

        return $code !== null && ! $code->isSuccessful() ? new BogPaymentDeclinedException($e, $code) : $e;
    }
}
