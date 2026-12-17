<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RequestChannel;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * An action on an order (actions[] in the payment details): a refund or a pre-authorization step.
 * Every value is the bank's own string; the methods give the matching enum case, or null for a value
 * the docs do not list.
 */
final readonly class OrderActionDto
{
    /**
     * @param  string|null  $amount  As the bank sends it, e.g. "100.5".
     * @param  array<string, mixed>  $rawData  The action as the bank sent it.
     */
    public function __construct(
        public ?string $actionId = null,
        public ?string $requestChannel = null,
        public ?string $action = null,
        public ?string $status = null,
        public ?string $code = null,
        public ?string $codeDescription = null,
        public ?string $zonedActionDate = null,
        public ?string $amount = null,
        public array $rawData = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            actionId: Read::text($data['action_id'] ?? null),
            requestChannel: Read::text($data['request_channel'] ?? null),
            action: Read::text($data['action'] ?? null),
            status: Read::text($data['status'] ?? null),
            code: Read::text($data['code'] ?? null),
            codeDescription: Read::text($data['code_description'] ?? null),
            zonedActionDate: Read::text($data['zoned_action_date'] ?? null),
            amount: Read::text($data['amount'] ?? null),
            rawData: $data,
        );
    }

    public function channel(): ?RequestChannel
    {
        return RequestChannel::tryFrom((string) $this->requestChannel);
    }

    public function type(): ?ActionType
    {
        return ActionType::tryFrom((string) $this->action);
    }

    public function status(): ?ActionStatus
    {
        return ActionStatus::tryFrom((string) $this->status);
    }

    public function responseCode(): ?ActionResponseCode
    {
        return ActionResponseCode::fromCode($this->code);
    }
}
