<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;

/**
 * A single item in the basket of an order request (purchase_units.basket[]).
 */
final readonly class BasketItemDto
{
    /**
     * @param  string|null  $description  Left out of the request when null or empty.
     * @param  int|float  $quantity  At least 1.
     * @param  float|null  $unitDiscountPrice  The amount taken off one unit by a discount.
     * @param  string|null  $image  Address of the product's image.
     * @param  string|null  $productDiscountId  A promotion registered at the bank under this id is applied to the order.
     *
     * @throws BogPaymentValidationException
     */
    public function __construct(
        public string $productId,
        public ?string $description,
        public int|float $quantity,
        public float $unitPrice,
        public ?float $unitDiscountPrice = null,
        public ?float $vat = null,
        public ?float $vatPercent = null,
        public ?float $totalPrice = null,
        public ?string $image = null,
        public ?string $packageCode = null,
        public ?string $tin = null,
        public ?string $pinfl = null,
        public ?string $productDiscountId = null,
    ) {
        if ($productId === '') {
            throw new BogPaymentValidationException('A basket item needs a product_id.');
        }
        if ($quantity < 1) {
            throw new BogPaymentValidationException("The quantity of basket item '{$productId}' must be at least 1.");
        }
    }

    /**
     * @param  array<string, mixed>  $data  An item in the shape of the order request.
     */
    public static function fromArray(array $data): self
    {
        $number = static fn (string $key): ?float => isset($data[$key]) ? (float) $data[$key] : null;
        $text = static fn (string $key): ?string => isset($data[$key]) ? (string) $data[$key] : null;
        $quantity = $data['quantity'] ?? 1;
        if (is_string($quantity) && is_numeric($quantity)) {
            // "1.500" is one and a half, "2" is two
            $quantity = $quantity + 0;
        }

        return new self(
            productId: (string) ($data['product_id'] ?? ''),
            description: $text('description'),
            quantity: is_float($quantity) ? $quantity : (int) $quantity,
            unitPrice: (float) ($data['unit_price'] ?? 0),
            unitDiscountPrice: $number('unit_discount_price'),
            vat: $number('vat'),
            vatPercent: $number('vat_percent'),
            totalPrice: $number('total_price'),
            image: $text('image'),
            packageCode: $text('package_code'),
            tin: $text('tin'),
            pinfl: $text('pinfl'),
            productDiscountId: $text('product_discount_id'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'product_id' => $this->productId,
            'description' => $this->description === '' ? null : $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice,
            'unit_discount_price' => $this->unitDiscountPrice,
            'vat' => $this->vat,
            'vat_percent' => $this->vatPercent,
            'total_price' => $this->totalPrice,
            'image' => $this->image,
            'package_code' => $this->packageCode,
            'tin' => $this->tin,
            'pinfl' => $this->pinfl,
            'product_discount_id' => $this->productDiscountId,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
