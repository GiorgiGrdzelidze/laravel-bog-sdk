<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The buyer as the payment details name it: email and phone_number, where the order request says
 * masked_email and masked_phone.
 */
final readonly class OrderBuyerDto
{
    public function __construct(
        public ?string $fullName = null,
        public ?string $email = null,
        public ?string $phoneNumber = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            fullName: Read::text($data['full_name'] ?? null),
            email: Read::text($data['email'] ?? null),
            phoneNumber: Read::text($data['phone_number'] ?? null),
        );
    }
}
