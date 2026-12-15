<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CardPaymentDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TransactionDto;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CardPaymentTest extends TestCase
{
    private const CURRENT = 'გადახდა - თარიღი: 01/02/2026 10:15:00; თანხა:GEL 100.00; საკომისიო: GEL 1.50; ბარათი: MC, 520000***0000; კოდი: 000002; ტერმინალის ID: POS0TEST; დეპოზ:POS0TESTR01; SHOP;  ID:; მისამართი: სატესტო ქ. 1';

    private const LEGACY = 'გადახდა - თარიღი: 03/02/2023 09:30:00; თანხა:GEL 20.5; საკომისიო: GEL 0.30; ბარათი: MC, 520000123***0000; კოდი: 000003; ტერმინალის ID: POS0TEST; დეპოზ:POS0TESTR03; SHOP; მისამართი: სატესტო ქ. 1';

    public function test_current_format_is_parsed_field_by_field(): void
    {
        $payment = CardPaymentDto::fromText(self::CURRENT);

        $this->assertNotNull($payment);
        $this->assertSame('2026-02-01 10:15:00', $payment->purchasedAt->format('Y-m-d H:i:s'));
        $this->assertSame('GEL', $payment->currency);
        $this->assertSame(100.00, $payment->amount);
        $this->assertSame(1.50, $payment->commission);
        $this->assertSame(98.50, $payment->netAmount());
        $this->assertSame('POS0TEST', $payment->terminalId);
        $this->assertSame('MC, 520000***0000', $payment->card);
        $this->assertSame('000002', $payment->authCode);
        $this->assertSame('POS0TESTR01', $payment->depositId);
        $this->assertSame('SHOP', $payment->merchant);
        $this->assertSame('სატესტო ქ. 1', $payment->address);
        $this->assertSame([
            'purchased_at' => '2026-02-01 10:15:00', 'currency' => 'GEL', 'amount' => 100.00, 'commission' => 1.50, 'net_amount' => 98.50,
            'terminal_id' => 'POS0TEST', 'card' => 'MC, 520000***0000', 'auth_code' => '000002', 'deposit_id' => 'POS0TESTR01',
            'merchant' => 'SHOP', 'address' => 'სატესტო ქ. 1',
        ], $payment->toArray());
    }

    public function test_legacy_format_without_the_empty_id_segment(): void
    {
        $payment = CardPaymentDto::fromText(self::LEGACY);

        $this->assertSame('2023-02-03 09:30:00', $payment?->purchasedAt->format('Y-m-d H:i:s'));
        $this->assertSame(20.5, $payment->amount);
        $this->assertSame(20.20, $payment->netAmount());
        $this->assertSame('სატესტო ქ. 1', $payment->address);
    }

    public function test_other_currencies_and_minimal_narratives(): void
    {
        $payment = CardPaymentDto::fromText('გადახდა - თარიღი: 01/02/2026 09:05:00; თანხა:USD 40; საკომისიო: USD 0.6; ტერმინალის ID: POS2XX01');

        $this->assertSame('USD', $payment?->currency);
        $this->assertSame(40.0, $payment->amount);
        $this->assertSame('POS2XX01', $payment->terminalId);
        $this->assertNull($payment->card);
        $this->assertNull($payment->merchant);
        $this->assertNull($payment->address);
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function notACardPayment(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'transfer' => ['საკუთარ ანგარიშზე გადარიცხვა საქართველოს ბანკში'],
            'cash deposit at terminal' => ['ტერმინალის საშუალებით ნავაჭრი თანხის შეტანა სალაროს ნაშთი'],
            'own card spent abroad' => ['გადახდა - თანხა: USD0.80; ობიექტი: ADS EXAMPLE, Ireland; MCC:7311; თარიღი: 24/10/2023 00:00; ბარათის No: ****0000;'],
            'subscription' => ['გადახდა - თანხა: USD 12; MCC: 5734; მერჩანტის დასახელება: EXAMPLE SAAS'],
            'no terminal' => ['გადახდა - თარიღი: 01/02/2026 10:15:00; თანხა:GEL 100.00; საკომისიო: GEL 1.50; ბარათი: MC, 520000***0000'],
            'empty terminal' => ['გადახდა - თარიღი: 01/02/2026 10:15:00; თანხა:GEL 100.00; საკომისიო: GEL 1.50; ტერმინალის ID: '],
            'impossible date' => ['გადახდა - თარიღი: 32/13/2026 25:61:00; თანხა:GEL 1; საკომისიო: GEL 0.01; ტერმინალის ID: POS1'],
        ];
    }

    #[DataProvider('notACardPayment')]
    public function test_anything_else_is_not_a_card_payment(?string $text): void
    {
        $this->assertNull(CardPaymentDto::fromText($text));
    }

    public function test_statement_transactions_expose_their_card_payment(): void
    {
        $base = ['EntryId' => 1, 'EntryAmountCredit' => 98.50, 'EntryAmountDebit' => 0];

        $this->assertSame(100.00, TransactionDto::fromArray($base + ['DocumentNomination' => self::CURRENT])->cardPayment()?->amount);
        $this->assertSame(20.5, TransactionDto::fromArray($base + ['DocumentNomination' => null, 'EntryComment' => self::LEGACY])->cardPayment()?->amount);
        $this->assertNull(TransactionDto::fromArray(['EntryAmountCredit' => 0, 'EntryAmountDebit' => 12.0, 'DocumentNomination' => self::CURRENT])->cardPayment());
        $this->assertNull(TransactionDto::fromArray($base + ['DocumentNomination' => 'პროდუქციის საფასური'])->cardPayment());
    }
}
