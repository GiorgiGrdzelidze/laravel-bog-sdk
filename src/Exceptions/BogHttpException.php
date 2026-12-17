<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Exceptions;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Thrown when a BOG API request returns an HTTP error response.
 */
class BogHttpException extends BogSdkException
{
    /** IMF-fixdate, RFC 850 and asctime, each read whole. */
    private const array HTTP_DATE_FORMATS = ['D, d M Y H:i:s \G\M\T', 'l, d-M-y H:i:s \G\M\T', 'D M j H:i:s Y'];

    /**
     * @param  string|null  $bogMessage  The bank's own words from a JSON error body: {"message": "..."}.
     * @param  int|null  $retryAfter  Seconds to wait before asking again, from the Retry-After header of a 429.
     * @param  string|null  $correlationId  The x-correlationid header: the bank's id of the request, to quote to its support.
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $body = null,
        public readonly ?string $url = null,
        public readonly ?string $bogErrorCode = null,
        ?Throwable $previous = null,
        public readonly ?string $bogMessage = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $correlationId = null,
    ) {
        $message = "BOG HTTP error {$status}";
        if ($url !== null) {
            $message .= " for {$url}";
        }
        if ($bogErrorCode !== null) {
            $message .= " (code: {$bogErrorCode})";
        }

        parent::__construct($message, $status, $previous);
    }

    /**
     * Create an exception from a failed HTTP response.
     */
    public static function fromResponse(Response $response, string $url): self
    {
        $body = $response->body();
        $json = $response->json();
        $bogCode = is_array($json) ? ($json['error']['code'] ?? $json['ResultCode'] ?? null) : null;
        $bogMessage = is_array($json) ? ($json['message'] ?? null) : null;
        $correlationId = trim($response->header('x-correlationid'));

        return new self(
            status: $response->status(),
            body: $body,
            url: $url,
            bogErrorCode: $bogCode !== null ? (string) $bogCode : null,
            bogMessage: is_string($bogMessage) && $bogMessage !== '' ? $bogMessage : null,
            retryAfter: self::seconds($response->header('Retry-After')),
            correlationId: $correlationId !== '' ? $correlationId : null,
        );
    }

    /**
     * A Retry-After value as seconds: the bank sends a number, HTTP also allows a date in one of its three
     * forms (RFC 7231). Anything else is not a time to wait and gives null.
     */
    private static function seconds(string $retryAfter): ?int
    {
        $retryAfter = trim($retryAfter);
        if ($retryAfter === '') {
            return null;
        }
        if (ctype_digit($retryAfter)) {
            return (int) $retryAfter;
        }

        // a date is taken only when it reads back as it was written: no other wording, no day that does not exist
        $written = (string) preg_replace('/\s+/', ' ', $retryAfter);
        foreach (self::HTTP_DATE_FORMATS as $format) {
            $at = DateTimeImmutable::createFromFormat('!'.$format, $written, new DateTimeZone('UTC'));
            if ($at !== false && $at->format($format) === $written) {
                return max(0, $at->getTimestamp() - Carbon::now()->getTimestamp());
            }
        }

        return null;
    }
}
