<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Exceptions;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;

/**
 * Thrown when the bank refuses a payment by a saved card outright: HTTP 400 whose message is one of its
 * payment response code descriptions, as documented for an expired card.
 */
final class BogPaymentDeclinedException extends BogHttpException
{
    public function __construct(BogHttpException $answer, public readonly PaymentResponseCode $responseCode)
    {
        parent::__construct(
            status: $answer->status,
            body: $answer->body,
            url: $answer->url,
            bogErrorCode: $answer->bogErrorCode,
            previous: $answer,
            bogMessage: $answer->bogMessage,
            retryAfter: $answer->retryAfter,
            correlationId: $answer->correlationId,
        );
    }
}
