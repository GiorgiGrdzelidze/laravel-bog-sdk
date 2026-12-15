<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline;

/**
 * One Business Online login: the company whose accounts a Bonline client reads.
 *
 * The credentials themselves are never held here.
 */
final readonly class BonlineConnection
{
    /** The name of the connection configured directly under `bog-sdk.bonline`. */
    public const DEFAULT = 'default';

    /**
     * @param  string  $name  The connection's name: `default`, or a key of `bog-sdk.bonline.connections`.
     * @param  string  $domain  The token domain its requests are signed with: `bonline`, or `bonline@{name}`.
     * @param  list<string>  $accounts  The accounts configured for it, trimmed, without blanks or repeats.
     * @param  list<string>  $currencies  The currencies configured for it, upper-cased, without blanks or repeats.
     */
    public function __construct(
        public string $name,
        public string $domain,
        public string $baseUrl,
        public array $accounts,
        public ?string $defaultAccount,
        public string $defaultCurrency,
        public array $currencies,
    ) {}

    public function isDefault(): bool
    {
        return $this->name === self::DEFAULT;
    }
}
