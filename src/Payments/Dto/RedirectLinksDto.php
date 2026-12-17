<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * Where the customer is sent after paying (redirect_links in the payment details).
 */
final readonly class RedirectLinksDto
{
    public function __construct(
        public ?string $success = null,
        public ?string $fail = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            success: Read::text($data['success'] ?? null),
            fail: Read::text($data['fail'] ?? null),
        );
    }
}
