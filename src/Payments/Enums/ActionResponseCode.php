<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * Response codes of an action on a payment (actions[].code), such as a refund, as listed in the bank's Payments documentation.
 */
enum ActionResponseCode: int
{
    case REFUND_NOT_COMPLETED_161 = 161;
    case DECLINED_BY_ISSUER = 162;
    case INSUFFICIENT_FUNDS = 163;
    case REFUND_NOT_COMPLETED_164 = 164;
    case REFUND_NOT_COMPLETED_165 = 165;
    case REFUND_NOT_COMPLETED_166 = 166;
    case CARD_EXPIRED = 167;
    case REFUND_NOT_COMPLETED_168 = 168;
    case CARD_EXPIRED_OR_DETAILS_INCORRECT = 169;
    case UNKNOWN_RESPONSE = 179;

    /**
     * The case for a code as the bank sends it (a string of digits or an integer), or null when it is not a listed code.
     */
    public static function fromCode(mixed $code): ?self
    {
        if (is_int($code)) {
            return self::tryFrom($code);
        }

        return is_string($code) && ctype_digit($code) ? self::tryFrom((int) $code) : null;
    }

    /**
     * The bank's own wording of the code: Georgian for a locale starting with 'ka' (ka, ka_GE), English otherwise.
     */
    public function description(string $locale = 'en'): string
    {
        return str_starts_with(strtolower($locale), 'ka') ? $this->georgian() : $this->english();
    }

    private function english(): string
    {
        return match ($this) {
            self::REFUND_NOT_COMPLETED_161 => 'Refund could not be completed. Please contact the card issuing bank for more details.',
            self::DECLINED_BY_ISSUER => 'The card issuing bank declined the refund.',
            self::INSUFFICIENT_FUNDS => 'Not enough funds available in the account',
            self::REFUND_NOT_COMPLETED_164 => 'Refund could not be completed. Please contact the card issuing bank for more details.',
            self::REFUND_NOT_COMPLETED_165 => 'Refund could not be completed. Please contact the card issuing bank for more details.',
            self::REFUND_NOT_COMPLETED_166 => 'Refund could not be completed. Please contact the card issuing bank for more details.',
            self::CARD_EXPIRED => 'Card expired. Contact the customer and refund the amount to an active card.',
            self::REFUND_NOT_COMPLETED_168 => 'Refund could not be completed. Please contact the card issuing bank for more details.',
            self::CARD_EXPIRED_OR_DETAILS_INCORRECT => 'The card is expired or the details are incorrect. Please verify the information with the customer and try again.',
            self::UNKNOWN_RESPONSE => 'Unknown Response',
        };
    }

    private function georgian(): string
    {
        return match ($this) {
            self::REFUND_NOT_COMPLETED_161 => 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.',
            self::DECLINED_BY_ISSUER => 'ბარათის გამცემი ბანკი უარყოფს თანხის დაბრუნებას.',
            self::INSUFFICIENT_FUNDS => 'ანგარიშზე არ გაქვთ საკმარისი ნაშთი.',
            self::REFUND_NOT_COMPLETED_164 => 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.',
            self::REFUND_NOT_COMPLETED_165 => 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.',
            self::REFUND_NOT_COMPLETED_166 => 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.',
            self::CARD_EXPIRED => 'ბარათი ვადაგასულია. დაუკავშირდით მომხმარებელს და დაუბრუნეთ თანხა აქტიურ ბარათზე.',
            self::REFUND_NOT_COMPLETED_168 => 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.',
            self::CARD_EXPIRED_OR_DETAILS_INCORRECT => 'ბარათი ვადაგასულია ან მონაცემები არასწორია. გადაამოწმეთ ინფორმაცია მომხმარებელთან და თავიდან ცადეთ.',
            self::UNKNOWN_RESPONSE => 'Unknown Response',
        };
    }
}
