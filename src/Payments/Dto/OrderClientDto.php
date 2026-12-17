<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The business an order belongs to (client in the payment details).
 */
final readonly class OrderClientDto
{
    public function __construct(
        public ?string $id = null,
        public ?string $brandKa = null,
        public ?string $brandEn = null,
        public ?string $url = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Read::text($data['id'] ?? null),
            brandKa: Read::text($data['brand_ka'] ?? null),
            brandEn: Read::text($data['brand_en'] ?? null),
            url: Read::text($data['url'] ?? null),
        );
    }
}
