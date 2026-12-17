<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Enums;

/**
 * Payment response codes (payment_detail.code), as listed in the bank's Payments documentation.
 */
enum PaymentResponseCode: int
{
    case SUCCESSFUL_PAYMENT = 100;
    case CARD_USAGE_LIMITED = 101;
    case SAVED_CARD_NOT_FOUND = 102;
    case INVALID_CARD = 103;
    case TRANSACTION_COUNT_LIMIT_EXCEEDED = 104;
    case CARD_EXPIRED = 105;
    case AMOUNT_LIMIT_EXCEEDED = 106;
    case INSUFFICIENT_FUNDS = 107;
    case AUTHENTICATION_DECLINED = 108;
    case TECHNICAL_ISSUE = 109;
    case TRANSACTION_EXPIRED = 110;
    case AUTHENTICATION_TIMEOUT = 111;
    case GENERAL_ERROR = 112;
    case DECLINED_BY_ACQUIRER = 122;
    case INSUFFICIENT_BALANCE_FOR_WITHDRAWAL = 123;
    case UNKNOWN_RESPONSE = 199;
    case SUCCESSFUL_PREAUTHORIZATION = 200;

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
     * The case whose description, English or Georgian, is exactly this text; null when there is none.
     */
    public static function fromDescription(?string $text): ?self
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        foreach (self::cases() as $case) {
            if ($text === $case->english() || $text === $case->georgian()) {
                return $case;
            }
        }

        return null;
    }

    /**
     * The bank's own wording of the code: Georgian for a locale starting with 'ka' (ka, ka_GE), English otherwise.
     */
    public function description(string $locale = 'en'): string
    {
        return str_starts_with(strtolower($locale), 'ka') ? $this->georgian() : $this->english();
    }

    /**
     * Whether the code stands for money taken or blocked: a successful payment or a successful pre-authorization.
     */
    public function isSuccessful(): bool
    {
        return $this === self::SUCCESSFUL_PAYMENT || $this === self::SUCCESSFUL_PREAUTHORIZATION;
    }

    private function english(): string
    {
        return match ($this) {
            self::SUCCESSFUL_PAYMENT => 'Successful payment',
            self::CARD_USAGE_LIMITED => 'Payment declined because card usage is limited. For detailed information, contact the card issuer bank',
            self::SAVED_CARD_NOT_FOUND => 'Saved card wasn\'t found',
            self::INVALID_CARD => 'Payment declined due to invalid card',
            self::TRANSACTION_COUNT_LIMIT_EXCEEDED => 'Payment declined due to exceeding transaction limit',
            self::CARD_EXPIRED => 'Payment declined because the card has expired',
            self::AMOUNT_LIMIT_EXCEEDED => 'Payment declined due to exceeding the limit of the amount',
            self::INSUFFICIENT_FUNDS => 'Payment declined due to insufficient funds in the account',
            self::AUTHENTICATION_DECLINED => 'Authentication Declined',
            self::TECHNICAL_ISSUE => 'Technical Issue',
            self::TRANSACTION_EXPIRED => 'Transaction Expired',
            self::AUTHENTICATION_TIMEOUT => 'Authentication timeout',
            self::GENERAL_ERROR => 'General Error',
            self::DECLINED_BY_ACQUIRER => 'Payment declined by the acquirer bank',
            self::INSUFFICIENT_BALANCE_FOR_WITHDRAWAL => 'You cannot withdraw money because you do not have enough funds in your account.',
            self::UNKNOWN_RESPONSE => 'Unknown Response',
            self::SUCCESSFUL_PREAUTHORIZATION => 'Successful preauthorization',
        };
    }

    private function georgian(): string
    {
        return match ($this) {
            self::SUCCESSFUL_PAYMENT => 'წარმატებული გადახდა',
            self::CARD_USAGE_LIMITED => 'გადახდა უარყოფილია, რადგან ბარათის გამოყენება შეზღუდულია. დეტალური ინფორმაციისთვის დაუკავშირდით ბარათის მომსახურე ბანკს',
            self::SAVED_CARD_NOT_FOUND => 'დამახსოვრებული ბარათი ვერ მოიძებნა',
            self::INVALID_CARD => 'გადახდა უარყოფილია, რადგან ბარათი არ არის ვალიდური',
            self::TRANSACTION_COUNT_LIMIT_EXCEEDED => 'გადახდა უარყოფილია ტრანზაქციის რაოდენობის ლიმიტის გადაჭარბების გამო',
            self::CARD_EXPIRED => 'გადახდა უარყოფილია, რადგან ბარათი ვადაგასულია',
            self::AMOUNT_LIMIT_EXCEEDED => 'გადახდა უარყოფილია თანხის ლიმიტის გადაჭარბების გამო',
            self::INSUFFICIENT_FUNDS => 'გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო',
            self::AUTHENTICATION_DECLINED => 'გადახდის ავტორიზაციის უარყოფა',
            self::TECHNICAL_ISSUE => 'დაფიქსირდა ტექნიკური ხარვეზი',
            self::TRANSACTION_EXPIRED => 'ოპერაციის შესრულების დრო ამოიწურა',
            self::AUTHENTICATION_TIMEOUT => 'გადახდის ავტორიზაციის დრო ამოიწურა',
            self::GENERAL_ERROR => 'საერთო შეცდომა',
            self::DECLINED_BY_ACQUIRER => 'გადახდა უარყოფილია მომსახურე ბანკის მიერ',
            self::INSUFFICIENT_BALANCE_FOR_WITHDRAWAL => 'თანხის გატანა ვერ ხერხდება, რადგან ანგარიშზე საკმარისი ნაშთი არ გაქვთ.',
            self::UNKNOWN_RESPONSE => 'უცნობი პასუხი',
            self::SUCCESSFUL_PREAUTHORIZATION => 'წარმატებული პრეავტორიზაცია',
        };
    }
}
