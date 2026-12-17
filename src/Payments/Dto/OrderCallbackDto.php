<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * A verified callback of the bank: { "event": "order_payment", "zoned_request_time": "...", "body": { ...order... } }.
 */
final readonly class OrderCallbackDto
{
    /**
     * @param  string  $id  The order's id (body.order_id); empty when the callback names none.
     * @param  array<string, mixed>  $rawData  The whole callback as the bank sent it, with the order under `body`.
     * @param  string|null  $event  Always "order_payment" by the docs.
     * @param  string|null  $zonedRequestTime  When the bank sent the callback, UTC.
     * @param  OrderDetailsDto  $order  The callback's body: the same fields as the payment details.
     */
    public function __construct(
        public string $id,
        public array $rawData,
        public ?string $event,
        public ?string $zonedRequestTime,
        public OrderDetailsDto $order,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $order = OrderDetailsDto::fromArray(Read::object($data, 'body'));

        return new self(
            id: $order->id,
            rawData: $data,
            event: Read::text($data['event'] ?? null),
            zonedRequestTime: Read::text($data['zoned_request_time'] ?? null),
            order: $order,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rawData;
    }
}
