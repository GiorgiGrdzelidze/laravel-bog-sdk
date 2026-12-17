<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\SplitStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The state of an order's split payment (split in the payment details).
 */
final readonly class OrderSplitDto
{
    /**
     * @param  array<string, mixed>  $rawData  The object as the bank sent it.
     */
    public function __construct(
        public ?string $splitStatus = null,
        public ?string $currency = null,
        public ?string $requestChannel = null,
        public array $rawData = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            splitStatus: Read::text($data['split_status'] ?? null),
            currency: Read::text($data['currency'] ?? null),
            requestChannel: Read::text($data['request_channel'] ?? null),
            rawData: $data,
        );
    }

    /**
     * Null for a status the docs do not list.
     */
    public function status(): ?SplitStatus
    {
        return SplitStatus::tryFrom((string) $this->splitStatus);
    }
}
