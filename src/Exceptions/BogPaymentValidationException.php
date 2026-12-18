<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Exceptions;

/**
 * Thrown before anything is sent, when a payment request does not fit the limits the bank documents.
 */
final class BogPaymentValidationException extends BogSdkException {}
