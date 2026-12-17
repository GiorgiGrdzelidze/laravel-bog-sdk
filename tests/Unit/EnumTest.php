<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogId\Enums\BogIdClaim;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ApplicationType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignCard;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CardType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentOption;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RejectReason;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RequestChannel;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SplitStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Theme;
use GiorgiGrdzelidze\BogSdk\Support\CurrencyCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnumTest extends TestCase
{
    public function test_bog_id_claims(): void
    {
        // the bank's BOG-ID scope BI is birth info
        $this->assertSame('Birth info', BogIdClaim::BI->description());
    }

    public function test_payment_response_codes_follow_the_banks_list(): void
    {
        $this->assertSame(
            [100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 111, 112, 122, 123, 199, 200],
            array_column(PaymentResponseCode::cases(), 'value'),
        );
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, PaymentResponseCode::from(107));
        $this->assertSame('Payment declined due to insufficient funds in the account', PaymentResponseCode::from(107)->description());
        $this->assertSame('გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო', PaymentResponseCode::from(107)->description('ka'));
        $this->assertSame(PaymentResponseCode::GENERAL_ERROR, PaymentResponseCode::from(112));
        $this->assertSame('General Error', PaymentResponseCode::from(112)->description());
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PREAUTHORIZATION, PaymentResponseCode::from(200));
        $this->assertSame('წარმატებული პრეავტორიზაცია', PaymentResponseCode::from(200)->description('ka'));
        $this->assertSame('Successful payment', PaymentResponseCode::from(100)->description('de'));
        $this->assertNull(PaymentResponseCode::tryFrom(113));

        foreach (PaymentResponseCode::cases() as $code) {
            $this->assertNotSame('', $code->description());
            $this->assertNotSame('', $code->description('ka'));
            $this->assertStringNotContainsString('Effective from', $code->description().$code->description('ka'));
            $this->assertSame(in_array($code->value, [100, 200], true), $code->isSuccessful(), (string) $code->value);
        }
    }

    public function test_action_response_codes_follow_the_banks_list(): void
    {
        $this->assertSame(
            [161, 162, 163, 164, 165, 166, 167, 168, 169, 179],
            array_column(ActionResponseCode::cases(), 'value'),
        );
        $this->assertSame('The card issuing bank declined the refund.', ActionResponseCode::from(162)->description());
        $this->assertSame('ანგარიშზე არ გაქვთ საკმარისი ნაშთი.', ActionResponseCode::from(163)->description('ka'));
        $this->assertNull(ActionResponseCode::tryFrom(100));

        foreach (ActionResponseCode::cases() as $code) {
            $this->assertNotSame('', $code->description());
            $this->assertNotSame('', $code->description('ka'));
        }
    }

    #[DataProvider('paymentCodes')]
    public function test_every_payment_code_carries_the_banks_wording(int $code, string $english, string $georgian): void
    {
        $case = PaymentResponseCode::from($code);

        $this->assertSame($english, $case->description());
        $this->assertSame($english, $case->description('en'));
        $this->assertSame($georgian, $case->description('ka'));
        $this->assertSame($georgian, $case->description('ka_GE'));
        $this->assertStringNotContainsString('15', $english.$georgian);
    }

    /**
     * @return list<array{int, string, string}>
     */
    public static function paymentCodes(): array
    {
        return [
            [100, 'Successful payment', 'წარმატებული გადახდა'],
            [101, 'Payment declined because card usage is limited. For detailed information, contact the card issuer bank', 'გადახდა უარყოფილია, რადგან ბარათის გამოყენება შეზღუდულია. დეტალური ინფორმაციისთვის დაუკავშირდით ბარათის მომსახურე ბანკს'],
            [102, 'Saved card wasn\'t found', 'დამახსოვრებული ბარათი ვერ მოიძებნა'],
            [103, 'Payment declined due to invalid card', 'გადახდა უარყოფილია, რადგან ბარათი არ არის ვალიდური'],
            [104, 'Payment declined due to exceeding transaction limit', 'გადახდა უარყოფილია ტრანზაქციის რაოდენობის ლიმიტის გადაჭარბების გამო'],
            [105, 'Payment declined because the card has expired', 'გადახდა უარყოფილია, რადგან ბარათი ვადაგასულია'],
            [106, 'Payment declined due to exceeding the limit of the amount', 'გადახდა უარყოფილია თანხის ლიმიტის გადაჭარბების გამო'],
            [107, 'Payment declined due to insufficient funds in the account', 'გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო'],
            [108, 'Authentication Declined', 'გადახდის ავტორიზაციის უარყოფა'],
            [109, 'Technical Issue', 'დაფიქსირდა ტექნიკური ხარვეზი'],
            [110, 'Transaction Expired', 'ოპერაციის შესრულების დრო ამოიწურა'],
            [111, 'Authentication timeout', 'გადახდის ავტორიზაციის დრო ამოიწურა'],
            [112, 'General Error', 'საერთო შეცდომა'],
            [122, 'Payment declined by the acquirer bank', 'გადახდა უარყოფილია მომსახურე ბანკის მიერ'],
            [123, 'You cannot withdraw money because you do not have enough funds in your account.', 'თანხის გატანა ვერ ხერხდება, რადგან ანგარიშზე საკმარისი ნაშთი არ გაქვთ.'],
            [199, 'Unknown Response', 'უცნობი პასუხი'],
            [200, 'Successful preauthorization', 'წარმატებული პრეავტორიზაცია'],
        ];
    }

    #[DataProvider('actionCodes')]
    public function test_every_action_code_carries_the_banks_wording(int $code, string $english, string $georgian): void
    {
        $case = ActionResponseCode::from($code);

        $this->assertSame($english, $case->description());
        $this->assertSame($georgian, $case->description('ka'));
        $this->assertSame($georgian, $case->description('KA'));
    }

    /**
     * @return list<array{int, string, string}>
     */
    public static function actionCodes(): array
    {
        return [
            [161, 'Refund could not be completed. Please contact the card issuing bank for more details.', 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.'],
            [162, 'The card issuing bank declined the refund.', 'ბარათის გამცემი ბანკი უარყოფს თანხის დაბრუნებას.'],
            [163, 'Not enough funds available in the account', 'ანგარიშზე არ გაქვთ საკმარისი ნაშთი.'],
            [164, 'Refund could not be completed. Please contact the card issuing bank for more details.', 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.'],
            [165, 'Refund could not be completed. Please contact the card issuing bank for more details.', 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.'],
            [166, 'Refund could not be completed. Please contact the card issuing bank for more details.', 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.'],
            [167, 'Card expired. Contact the customer and refund the amount to an active card.', 'ბარათი ვადაგასულია. დაუკავშირდით მომხმარებელს და დაუბრუნეთ თანხა აქტიურ ბარათზე.'],
            [168, 'Refund could not be completed. Please contact the card issuing bank for more details.', 'თანხის დაბრუნება ვერ მოხერხდა. მეტი დეტალისთვის დაუკავშირდით ბარათის გამცემ ბანკს.'],
            [169, 'The card is expired or the details are incorrect. Please verify the information with the customer and try again.', 'ბარათი ვადაგასულია ან მონაცემები არასწორია. გადაამოწმეთ ინფორმაცია მომხმარებელთან და თავიდან ცადეთ.'],
            [179, 'Unknown Response', 'Unknown Response'],
        ];
    }

    public function test_a_code_is_read_as_the_bank_sends_it(): void
    {
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, PaymentResponseCode::fromCode('107'));
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, PaymentResponseCode::fromCode(107));
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, PaymentResponseCode::fromCode('0100'));
        $this->assertSame(ActionResponseCode::DECLINED_BY_ISSUER, ActionResponseCode::fromCode('162'));

        foreach (['1e2', '107abc', '107.9', ' 107', '107 ', '-107', '', 'abc', null, 107.0, true, ['107'], '161', 999] as $odd) {
            $this->assertNull(PaymentResponseCode::fromCode($odd), var_export($odd, true));
        }
        $this->assertNull(ActionResponseCode::fromCode('100'));
        $this->assertNull(ActionResponseCode::fromCode('1e2'));
    }

    public function test_order_status_values(): void
    {
        $this->assertSame('created', OrderStatus::CREATED->value);
        $this->assertSame('completed', OrderStatus::COMPLETED->value);
        $this->assertSame('blocked', OrderStatus::BLOCKED->value);
        $this->assertSame('refunded_partially', OrderStatus::REFUNDED_PARTIALLY->value);
        $this->assertSame(OrderStatus::REFUND_REQUESTED, OrderStatus::from('refund_requested'));
        $this->assertSame(
            ['created', 'processing', 'completed', 'rejected', 'refund_requested', 'refunded', 'refunded_partially', 'auth_requested', 'blocked', 'partial_completed'],
            array_column(OrderStatus::cases(), 'value'),
        );
    }

    public function test_payment_method_values(): void
    {
        $this->assertSame('card', PaymentMethod::CARD->value);
        $this->assertSame('apple_pay', PaymentMethod::APPLE_PAY->value);
        $this->assertSame('google_pay', PaymentMethod::GOOGLE_PAY->value);
        $this->assertSame('bnpl', PaymentMethod::BNPL->value);
        $this->assertSame(PaymentMethod::BOG_LOAN, PaymentMethod::from('bog_loan'));
        $this->assertSame(PaymentMethod::GIFT_CARD, PaymentMethod::from('gift_card'));
        $this->assertEqualsCanonicalizing(
            ['card', 'google_pay', 'apple_pay', 'bog_p2p', 'bog_loyalty', 'bnpl', 'bog_loan', 'gift_card'],
            array_column(PaymentMethod::cases(), 'value'),
        );
    }

    public function test_capture_method_values(): void
    {
        $this->assertSame('automatic', CaptureMethod::AUTOMATIC->value);
        $this->assertSame('manual', CaptureMethod::MANUAL->value);
    }

    public function test_the_enums_of_the_payments_docs_hold_the_listed_values_and_no_other(): void
    {
        foreach ([
            [SaveCardType::class, ['recurrent', 'subscription']],
            [ApplicationType::class, ['web', 'mobile']],
            [PaymentOption::class, ['direct_debit', 'recurrent', 'subscription']],
            [CardType::class, ['amex', 'mc', 'visa']],
            [CampaignCard::class, ['visa', 'mc', 'solo']],
            [CampaignType::class, ['restrict', 'client_discount']],
            [ActionType::class, ['authorize', 'partial_authorize', 'cancel_authorize', 'refund', 'partial_refund']],
            [ActionStatus::class, ['completed', 'rejected']],
            [RequestChannel::class, ['public_api', 'business_manager', 'support']],
            [SplitStatus::class, ['created', 'processing', 'canceled', 'completed', 'rejected']],
            [RejectReason::class, ['expiration', 'unknown']],
            [Language::class, ['ka', 'en']],
            [Theme::class, ['light', 'dark']],
            [CaptureMethod::class, ['automatic', 'manual']],
        ] as [$enum, $values]) {
            $this->assertSame($values, array_column($enum::cases(), 'value'), $enum);
        }
    }

    public function test_a_response_code_is_found_by_the_banks_wording_of_it(): void
    {
        $this->assertSame(PaymentResponseCode::CARD_EXPIRED, PaymentResponseCode::fromDescription('Payment declined because the card has expired'));
        $this->assertSame(PaymentResponseCode::CARD_EXPIRED, PaymentResponseCode::fromDescription(" Payment declined because the card has expired\n"));
        $this->assertSame(PaymentResponseCode::CARD_EXPIRED, PaymentResponseCode::fromDescription('გადახდა უარყოფილია, რადგან ბარათი ვადაგასულია'));

        foreach (PaymentResponseCode::cases() as $code) {
            $this->assertSame($code, PaymentResponseCode::fromDescription($code->description()), (string) $code->value);
            $this->assertSame($code, PaymentResponseCode::fromDescription($code->description('ka')), (string) $code->value);
        }

        foreach ([null, '', ' ', 'Error during request', 'payment declined because the card has expired', 'Payment declined'] as $other) {
            $this->assertNull(PaymentResponseCode::fromDescription($other), var_export($other, true));
        }
    }

    public function test_currency_code_values(): void
    {
        $this->assertSame('GEL', CurrencyCode::GEL->value);
        $this->assertSame('USD', CurrencyCode::USD->value);
        $this->assertSame('EUR', CurrencyCode::EUR->value);
    }
}
