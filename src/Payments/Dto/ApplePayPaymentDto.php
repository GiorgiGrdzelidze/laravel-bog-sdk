<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The bank's answer to accepting an Apple Pay payment made on the business's own page.
 */
final readonly class ApplePayPaymentDto
{
    /**
     * @param  string|null  $status  The order's status as the bank words it; the docs' sample is "completed".
     * @param  array<string, mixed>  $rawData  The answer as the bank sent it.
     */
    public function __construct(
        public string $id,
        public ?string $status = null,
        public ?OrderDetailsDto $orderDetails = null,
        public ?string $detailsUrl = null,
        public array $rawData = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $details = Read::object($data, 'order_details');

        return new self(
            id: (string) Read::text($data['id'] ?? null),
            status: Read::text($data['status'] ?? null),
            orderDetails: $details !== [] ? OrderDetailsDto::fromArray($details) : null,
            detailsUrl: Read::text(Read::object(Read::object($data, '_links'), 'details')['href'] ?? null),
            rawData: $data,
        );
    }
}
