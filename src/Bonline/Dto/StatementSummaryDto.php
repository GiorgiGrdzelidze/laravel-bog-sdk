<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * Statement global and daily balances, as the bank documents them:
 * https://api.bog.ge/docs/en/bonline/statement/summary and .../statement/summaryV2.
 */
final readonly class StatementSummaryDto
{
    /**
     * @param  DailySummaryDto[]  $dailySummaries
     */
    public function __construct(
        public GlobalSummaryDto $globalSummary,
        public array $dailySummaries,
    ) {}

    /**
     * Keys are read in PascalCase or camelCase.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $days = (array) Keys::pick($data, 'DailySummaries', []);

        return new self(
            globalSummary: GlobalSummaryDto::fromArray((array) Keys::pick($data, 'GlobalSummary', [])),
            dailySummaries: array_map(
                static fn (array $day): DailySummaryDto => DailySummaryDto::fromArray($day),
                array_values(array_filter($days, 'is_array')),
            ),
        );
    }

    /**
     * Convert the DTO to an array matching the Bonline API format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'GlobalSummary' => $this->globalSummary->toArray(),
            'DailySummaries' => array_map(
                static fn (DailySummaryDto $day): array => $day->toArray(),
                $this->dailySummaries,
            ),
        ];
    }
}
