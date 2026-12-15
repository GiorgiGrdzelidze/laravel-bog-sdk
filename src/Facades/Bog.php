<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Facades;

use GiorgiGrdzelidze\BogSdk\BogClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \GiorgiGrdzelidze\BogSdk\Bonline\BonlineClient bonline(?string $connection = null)
 * @method static \GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections bonlineConnections()
 * @method static \GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient payments()
 * @method static \GiorgiGrdzelidze\BogSdk\Billing\BillingClient billing() Deprecated since 1.4.0: see BillingClient.
 * @method static \GiorgiGrdzelidze\BogSdk\IPay\IPayClient ipay() Deprecated since 1.4.0: see IPayClient.
 * @method static \GiorgiGrdzelidze\BogSdk\Installment\InstallmentClient installment() Deprecated since 1.4.0: see InstallmentClient.
 * @method static \GiorgiGrdzelidze\BogSdk\BogId\BogIdClient bogId() Deprecated since 1.4.0: see BogIdClient.
 * @method static \GiorgiGrdzelidze\BogSdk\OpenBanking\OpenBankingClient openBanking()
 *
 * Bonline connections (one per company read):
 * - Bog::bonline('second_company')->statement()->forPeriod(...)
 * - Bog::bonline('second_company')->connection()->accounts
 * - Bog::bonlineConnections()->names()
 *
 * Bonline sub-endpoints:
 * - Bog::bonline()->accounts()->checkInn($inn)
 * - Bog::bonline()->balance()->get($iban, $currency, $initStatementBalance)
 * - Bog::bonline()->statement()->forPeriod($from, $to, $currency, $acct)
 * - Bog::bonline()->statement()->stream($from, $to, $currency, $acct)
 * - Bog::bonline()->statement()->page($acct, $currency, $statementId, $page)
 * - Bog::bonline()->todayActivities()->get($iban, $currency)
 * - Bog::bonline()->summary()->get($iban, $currency, $statementId)
 * - Bog::bonline()->summary()->forPeriod($acct, $currency, $startDate, $endDate)
 * - Bog::bonline()->currencyRates()->commercial($currency)
 * - Bog::bonline()->currencyRates()->crossRate($sell, $buy)
 * - Bog::bonline()->currencyRates()->nbg($currency)
 * - Bog::bonline()->currencyRates()->nbgHistory($currency, $startDate, $endDate)
 * - Bog::bonline()->currencyRates()->list($currencies)
 * - Bog::bonline()->requisites()->get($iban, $currency)
 *
 * @see BogClient
 */
final class Bog extends Facade
{
    /**
     * {@inheritdoc}
     */
    protected static function getFacadeAccessor(): string
    {
        return 'bog';
    }
}
