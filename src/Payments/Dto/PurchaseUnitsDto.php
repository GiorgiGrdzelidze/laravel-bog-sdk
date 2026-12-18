<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * purchase_units of the payment details, the amounts as the bank's own strings ("100.5").
 */
final readonly class PurchaseUnitsDto
{
    /**
     * @param  string|null  $requestAmount  The amount the order asked for.
     * @param  string|null  $transferAmount  The amount processed; "0.0" in the docs' sample of a fully refunded order.
     * @param  string|null  $refundAmount  The amount refunded so far.
     * @param  list<PurchaseItemDto>  $items
     */
    public function __construct(
        public ?string $requestAmount = null,
        public ?string $transferAmount = null,
        public ?string $refundAmount = null,
        public ?string $currencyCode = null,
        public array $items = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            requestAmount: Read::text($data['request_amount'] ?? null),
            transferAmount: Read::text($data['transfer_amount'] ?? null),
            refundAmount: Read::text($data['refund_amount'] ?? null),
            currencyCode: Read::text($data['currency_code'] ?? null),
            items: array_map(PurchaseItemDto::fromArray(...), Read::objects($data, 'items')),
        );
    }
}
