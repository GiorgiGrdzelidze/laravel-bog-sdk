<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignCard;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignType;

/**
 * The config object of an order request. Only what is given is sent.
 */
final readonly class OrderConfigDto
{
    public const int MAX_SPLIT_PARTS = 10;

    /**
     * @param  string|null  $loanType  config.loan.type: the discount_code the bank's calculator returned. For an order paid only by bog_loan or only by bnpl.
     * @param  int|null  $loanMonth  config.loan.month: the month the bank's calculator returned.
     * @param  CampaignCard|null  $campaignCard  config.campaign.card.
     * @param  CampaignType|null  $campaignType  config.campaign.type.
     * @param  string|null  $googlePayToken  config.google_pay.google_pay_token: the whole string the Google Pay SDK gave, unchanged. The docs' prose once calls it "token"; their field list and sample say google_pay_token.
     * @param  bool|null  $googlePayExternal  config.google_pay.external: true when the Google Pay button is on the business's own page.
     * @param  bool|null  $applePayExternal  config.apple_pay.external: true when the Apple Pay button is on the business's own page.
     * @param  string|null  $accountTag  config.account.tag: which of the business's e-commerce POS terminals takes the payment.
     * @param  SplitPaymentDto[]  $splitPayments  config.split.split_payments: at most 10 parts.
     * @param  array<string, mixed>  $extra  Anything else to send in config, as the bank names it; laid over the fields above.
     *
     * @throws BogPaymentValidationException
     */
    public function __construct(
        public ?string $loanType = null,
        public ?int $loanMonth = null,
        public ?CampaignCard $campaignCard = null,
        public ?CampaignType $campaignType = null,
        public ?string $googlePayToken = null,
        public ?bool $googlePayExternal = null,
        public ?bool $applePayExternal = null,
        public ?string $accountTag = null,
        public array $splitPayments = [],
        public array $extra = [],
    ) {
        foreach ($splitPayments as $part) {
            if (! $part instanceof SplitPaymentDto) {
                throw new BogPaymentValidationException('Every split payment part must be a SplitPaymentDto.');
            }
        }
        if (count($splitPayments) > self::MAX_SPLIT_PARTS) {
            throw new BogPaymentValidationException('An order can be split into at most '.self::MAX_SPLIT_PARTS.' parts, '.count($splitPayments).' given.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $present = static fn (mixed $value): bool => $value !== null;

        $config = array_filter([
            'loan' => array_filter(['type' => $this->loanType, 'month' => $this->loanMonth], $present),
            'campaign' => array_filter(['card' => $this->campaignCard?->value, 'type' => $this->campaignType?->value], $present),
            'google_pay' => array_filter(['external' => $this->googlePayExternal, 'google_pay_token' => $this->googlePayToken], $present),
            'apple_pay' => array_filter(['external' => $this->applePayExternal], $present),
            'account' => array_filter(['tag' => $this->accountTag], $present),
        ]);

        if ($this->splitPayments !== []) {
            $config['split'] = ['split_payments' => array_map(
                static fn (SplitPaymentDto $part): array => $part->toArray(),
                array_values($this->splitPayments),
            )];
        }

        return array_replace_recursive($config, $this->extra);
    }
}
