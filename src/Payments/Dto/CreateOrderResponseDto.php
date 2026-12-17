<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The bank's answer to an order request, a payment by a saved card or an automatic payment.
 */
final readonly class CreateOrderResponseDto
{
    /**
     * @param  string|null  $redirectUrl  The payment page to send the customer to. For Google Pay from the business's own page: the 3DS page, only when 3DS is needed. Absent for an automatic payment.
     * @param  string|null  $detailsUrl  The address of the order's payment details.
     * @param  string|null  $status  Google Pay from the business's own page only: the order's status.
     * @param  OrderDetailsDto|null  $orderDetails  Google Pay from the business's own page only: the payment details, when the payment ended without 3DS.
     * @param  array<array-key, mixed>|null  $applePayResult  Apple Pay from the business's own page only: what Apple returned when the payment was started (result).
     * @param  string|null  $acceptUrl  Apple Pay from the business's own page only: the address that accepts the payment (see ApplePayEndpoint::accept()).
     * @param  array<string, mixed>  $rawData  The answer as the bank sent it.
     */
    public function __construct(
        public string $id,
        public ?string $redirectUrl = null,
        public ?string $detailsUrl = null,
        public ?string $status = null,
        public ?OrderDetailsDto $orderDetails = null,
        public ?array $applePayResult = null,
        public ?string $acceptUrl = null,
        public array $rawData = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $links = Read::object($data, '_links');
        $details = Read::object($data, 'order_details');

        return new self(
            id: (string) Read::text($data['id'] ?? null),
            redirectUrl: Read::text(Read::object($links, 'redirect')['href'] ?? null),
            detailsUrl: Read::text(Read::object($links, 'details')['href'] ?? null),
            status: Read::text($data['status'] ?? null),
            orderDetails: $details !== [] ? OrderDetailsDto::fromArray($details) : null,
            applePayResult: is_array($data['result'] ?? null) ? $data['result'] : null,
            acceptUrl: Read::text(Read::object($links, 'accept')['href'] ?? null),
            rawData: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'redirect_url' => $this->redirectUrl,
            'details_url' => $this->detailsUrl,
            'status' => $this->status,
            'accept_url' => $this->acceptUrl,
        ];
    }
}
