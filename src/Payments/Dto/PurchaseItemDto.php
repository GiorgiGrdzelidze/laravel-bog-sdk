<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * A purchased item in the payment details (purchase_units.items[]). The bank sends every value as a string.
 */
final readonly class PurchaseItemDto
{
    /**
     * @param  string|null  $productDiscountId  Listed by the docs under purchase_units.basket[], sent inside items[] in their sample; read from the item.
     */
    public function __construct(
        public ?string $externalItemId = null,
        public ?string $description = null,
        public ?string $quantity = null,
        public ?string $unitPrice = null,
        public ?string $unitDiscountPrice = null,
        public ?string $vat = null,
        public ?string $vatPercent = null,
        public ?string $totalPrice = null,
        public ?string $packageCode = null,
        public ?string $tin = null,
        public ?string $pinfl = null,
        public ?string $productDiscountId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            externalItemId: Read::text($data['external_item_id'] ?? null),
            description: Read::text($data['description'] ?? null),
            quantity: Read::text($data['quantity'] ?? null),
            unitPrice: Read::text($data['unit_price'] ?? null),
            unitDiscountPrice: Read::text($data['unit_discount_price'] ?? null),
            vat: Read::text($data['vat'] ?? null),
            vatPercent: Read::text($data['vat_percent'] ?? null),
            totalPrice: Read::text($data['total_price'] ?? null),
            packageCode: Read::text($data['package_code'] ?? null),
            tin: Read::text($data['tin'] ?? null),
            pinfl: Read::text($data['pinfl'] ?? null),
            productDiscountId: Read::text($data['product_discount_id'] ?? null),
        );
    }
}
