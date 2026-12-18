<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The discount applied to a payment (discount in the payment details), every value the bank's own string.
 */
final readonly class OrderDiscountDto
{
    public function __construct(
        public ?string $bankDiscountAmount = null,
        public ?string $bankDiscountDesc = null,
        public ?string $systemDiscountAmount = null,
        public ?string $systemDiscountDesc = null,
        public ?string $discountedAmount = null,
        public ?string $originalOrderAmount = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            bankDiscountAmount: Read::text($data['bank_discount_amount'] ?? null),
            bankDiscountDesc: Read::text($data['bank_discount_desc'] ?? null),
            systemDiscountAmount: Read::text($data['system_discount_amount'] ?? null),
            systemDiscountDesc: Read::text($data['system_discount_desc'] ?? null),
            discountedAmount: Read::text($data['discounted_amount'] ?? null),
            originalOrderAmount: Read::text($data['original_order_amount'] ?? null),
        );
    }
}
