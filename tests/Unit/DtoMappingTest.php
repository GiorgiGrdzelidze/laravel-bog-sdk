<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Auth\Dto\AccessToken;
use GiorgiGrdzelidze\BogSdk\BogId\Dto\BogIdTokenDto;
use GiorgiGrdzelidze\BogSdk\BogId\Dto\BogIdUserDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\BalanceDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CurrencyRateDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementPageDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TransactionDto;
use GiorgiGrdzelidze\BogSdk\OpenBanking\Identity\Dto\IdentityAssuranceDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderCallbackDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use PHPUnit\Framework\TestCase;

final class DtoMappingTest extends TestCase
{
    public function test_access_token_roundtrip(): void
    {
        $data = ['access_token' => 'abc', 'expires_in' => 3600, 'token_type' => 'Bearer'];
        $dto = AccessToken::fromArray($data);
        $this->assertSame('abc', $dto->accessToken);
        $this->assertSame(3600, $dto->expiresIn);
        $this->assertSame($data, $dto->toArray());
    }

    public function test_transaction_dto_roundtrip(): void
    {
        $data = [
            'EntryDate' => '2025-01-01T00:00:00',
            'EntryDocumentNumber' => 'DOC1', 'EntryAccountNumber' => 'GE00',
            'EntryAmountDebit' => 10.5, 'EntryAmountDebitBase' => 10.5,
            'EntryAmountCredit' => 0.0, 'EntryAmountCreditBase' => null,
            'EntryAmountBase' => 10.5, 'EntryAmount' => 10.5,
            'EntryComment' => 'Test', 'DocumentProductGroup' => 'TRF',
            'DocumentValueDate' => '2025-01-01',
            'SenderDetails' => ['Name' => 'Payer', 'Inn' => '111', 'AccountNumber' => 'GE01', 'BankCode' => 'BAGAGE22', 'BankName' => 'BOG'],
            'BeneficiaryDetails' => ['Name' => 'Ben', 'Inn' => '222', 'AccountNumber' => 'GE02', 'BankCode' => 'BAGAGE22', 'BankName' => 'BOG'],
            'DocumentTreasuryCode' => null, 'DocumentNomination' => 'Pay',
            'DocumentInformation' => 'Info',
            'DocumentSourceAmount' => 10.5, 'DocumentSourceCurrency' => 'GEL',
            'DocumentDestinationAmount' => 10.5, 'DocumentDestinationCurrency' => 'GEL',
            'DocumentReceiveDate' => '2025-01-01T01:00:00',
            'DocumentRate' => null, 'DocumentKey' => 123456, 'EntryId' => 999,
            'DocumentPayerName' => 'Payer', 'DocumentPayerInn' => '111',
            'DocComment' => 'Comment', 'AuthDate' => null,
        ];

        $dto = TransactionDto::fromArray($data);
        $this->assertSame(999, $dto->entryId);
        $this->assertSame('Test', $dto->entryComment);
        $this->assertSame('Payer', $dto->senderName());
        $this->assertSame('Ben', $dto->beneficiaryName());
        $this->assertEquals($data, $dto->toArray());
    }

    public function test_statement_page_dto(): void
    {
        $data = [
            'Id' => 'cursor-1',
            'Count' => 1,
            'TotalCount' => 5,
            'Records' => [
                ['EntryDate' => '', 'EntryDocumentNumber' => '', 'EntryAccountNumber' => '', 'EntryAmountDebit' => 0, 'EntryAmountDebitBase' => 0, 'EntryAmountCredit' => 0, 'EntryAmountCreditBase' => null, 'EntryAmountBase' => 0, 'EntryAmount' => 0, 'EntryComment' => '', 'DocumentProductGroup' => '', 'DocumentValueDate' => '', 'SenderDetails' => [], 'BeneficiaryDetails' => [], 'DocumentTreasuryCode' => null, 'DocumentNomination' => '', 'DocumentInformation' => '', 'DocumentSourceAmount' => 0, 'DocumentSourceCurrency' => '', 'DocumentDestinationAmount' => 0, 'DocumentDestinationCurrency' => '', 'DocumentReceiveDate' => '', 'DocumentRate' => null, 'DocumentKey' => 0, 'EntryId' => 1, 'DocumentPayerName' => '', 'DocumentPayerInn' => '', 'DocComment' => '', 'AuthDate' => null],
            ],
        ];

        $dto = StatementPageDto::fromArray($data);
        $this->assertSame('cursor-1', $dto->id);
        $this->assertSame(1, $dto->count);
        $this->assertSame(5, $dto->totalCount);
        $this->assertCount(1, $dto->records);
        $this->assertInstanceOf(TransactionDto::class, $dto->records[0]);
    }

    public function test_balance_dto_roundtrip(): void
    {
        $data = ['AccountNumber' => 'GE00', 'Currency' => 'GEL', 'AccountKey' => 42, 'AvailableBalance' => 500.0, 'CurrentBalance' => 500.0, 'BlockedAmount' => 0.0, 'StatementBalance' => null];
        $dto = BalanceDto::fromArray($data);
        $this->assertSame('GE00', $dto->accountNumber);
        $this->assertSame($data, $dto->toArray());
        $this->assertSame($dto->toArray(), BalanceDto::fromArray($dto->toArray())->toArray());
    }

    public function test_currency_rate_dto_from_array(): void
    {
        $dto = CurrencyRateDto::fromArray(['Sell' => 2.72, 'Buy' => 2.65], 'USD');
        $this->assertSame('USD', $dto->currency);
        $this->assertSame(2.65, $dto->buy);
        $this->assertSame(2.72, $dto->sell);
        $this->assertSame(['Currency' => 'USD', 'Buy' => 2.65, 'Sell' => 2.72], $dto->toArray());
        $this->assertEquals($dto, CurrencyRateDto::fromArray(['sell' => 2.72, 'buy' => 2.65], 'USD'));

        // names the bank does not document are not read
        $undocumented = CurrencyRateDto::fromArray(['FromCurrency' => 'EUR', 'BuyRate' => 2.9, 'SellRate' => 3.0, 'Currency' => 'EUR'], 'USD');
        $this->assertSame(['Currency' => 'USD', 'Buy' => 0.0, 'Sell' => 0.0], $undocumented->toArray());

        // what toArray() gave reads back, the currency with it
        $this->assertEquals($dto, CurrencyRateDto::fromArray($dto->toArray()));
        $this->assertSame('USD', CurrencyRateDto::fromArray(['currency' => 'USD', 'buy' => 2.65, 'sell' => 2.72])->currency);
        $this->assertSame('', CurrencyRateDto::fromArray(['Buy' => 2.65])->currency);
    }

    public function test_basket_item_dto_roundtrip(): void
    {
        $data = ['product_id' => 'p1', 'description' => 'Test', 'quantity' => 2, 'unit_price' => 10.5];
        $dto = BasketItemDto::fromArray($data);
        $this->assertSame('p1', $dto->productId);
        $this->assertSame(2, $dto->quantity);
        $this->assertSame($data, $dto->toArray());
    }

    public function test_buyer_dto_excludes_nulls(): void
    {
        $dto = new BuyerDto(fullName: 'Test');
        $array = $dto->toArray();
        $this->assertSame(['full_name' => 'Test'], $array);
    }

    public function test_buyer_dto_includes_all_fields(): void
    {
        $dto = new BuyerDto('Test', 'test@example.com', '+995599000000');
        $array = $dto->toArray();
        $this->assertSame('Test', $array['full_name']);
        $this->assertSame('test@example.com', $array['masked_email']);
        $this->assertSame('+995599000000', $array['masked_phone']);
    }

    public function test_buyer_dto_reads_masked_fields_from_array(): void
    {
        $dto = BuyerDto::fromArray([
            'full_name' => 'Test',
            'masked_email' => 't***@example.com',
            'masked_phone' => '+9955*****00',
        ]);
        $this->assertSame('Test', $dto->fullName);
        $this->assertSame('t***@example.com', $dto->email);
        $this->assertSame('+9955*****00', $dto->phoneNumber);
    }

    public function test_create_order_response_dto(): void
    {
        $data = [
            'id' => 'order-1',
            '_links' => ['redirect' => ['href' => 'https://pay.bog.ge/1'], 'details' => ['href' => 'https://api.bog.ge/1']],
        ];
        $dto = CreateOrderResponseDto::fromArray($data);
        $this->assertSame('order-1', $dto->id);
        $this->assertSame('https://pay.bog.ge/1', $dto->redirectUrl);
    }

    public function test_order_details_dto(): void
    {
        $data = [
            'order_id' => 'o1',
            'external_order_id' => 'EXT-1',
            'order_status' => ['key' => 'completed', 'value' => 'completed'],
            'purchase_units' => [
                'request_amount' => '99.00',
                'transfer_amount' => '99.00',
                'refund_amount' => '0.00',
                'currency_code' => 'GEL',
            ],
            'payment_detail' => [
                'transfer_method' => ['key' => 'card', 'value' => 'card'],
                'payer_identifier' => '520000****0000',
                'card_type' => 'visa',
            ],
        ];
        $dto = OrderDetailsDto::fromArray($data);
        $this->assertSame('o1', $dto->id);
        $this->assertSame('completed', $dto->statusKey);
        $this->assertSame('EXT-1', $dto->externalOrderId);
        $this->assertSame(99.0, $dto->requestAmount);
        $this->assertSame(99.0, $dto->transferAmount);
        $this->assertSame(0.0, $dto->refundAmount);
        $this->assertSame('99.00', $dto->purchaseUnits->transferAmount);
        $this->assertSame('GEL', $dto->currency);
        $this->assertSame('card', $dto->paymentMethod);
        $this->assertSame('520000****0000', $dto->payerIdentifier);
    }

    public function test_order_callback_dto(): void
    {
        $data = [
            'event' => 'order_payment',
            'zoned_request_time' => '2022-11-23T18:06:37.240559Z',
            'body' => [
                'order_id' => 'o1',
                'external_order_id' => 'EXT-1',
                'order_status' => ['key' => 'completed', 'value' => 'completed'],
                'purchase_units' => [
                    'request_amount' => '50.00',
                    'transfer_amount' => '50.00',
                    'currency_code' => 'GEL',
                ],
            ],
        ];
        $dto = OrderCallbackDto::fromArray($data);
        $this->assertSame('o1', $dto->id);
        $this->assertSame('order_payment', $dto->event);
        $this->assertSame($data, $dto->rawData);
        $this->assertSame('completed', $dto->order->statusKey);
        $this->assertSame('EXT-1', $dto->order->externalOrderId);
        $this->assertSame(50.0, $dto->order->transferAmount);
        $this->assertSame('GEL', $dto->order->currency);
    }

    public function test_bog_id_token_dto_roundtrip(): void
    {
        $data = ['access_token' => 'at', 'id_token' => 'it', 'expires_in' => 300, 'refresh_token' => 'rt', 'token_type' => 'Bearer'];
        $dto = BogIdTokenDto::fromArray($data);
        $this->assertSame('at', $dto->accessToken);
        $this->assertSame('it', $dto->idToken);
        $this->assertSame($data, $dto->toArray());
    }

    public function test_bog_id_user_dto(): void
    {
        $data = ['sub' => 'u1', 'name' => 'Test', 'given_name' => 'T', 'family_name' => 'U', 'email' => 'e@e.com', 'email_verified' => true, 'phone_number' => '+995', 'personal_number' => '01001012345'];
        $dto = BogIdUserDto::fromArray($data);
        $this->assertSame('u1', $dto->sub);
        $this->assertSame('Test', $dto->name);
        $this->assertTrue($dto->emailVerified);
        $this->assertSame($data, $dto->toArray());
    }

    public function test_identity_assurance_dto_roundtrip(): void
    {
        $data = ['verified' => true, 'first_name' => 'Test', 'last_name' => 'B', 'confidence' => 'HIGH'];
        $dto = IdentityAssuranceDto::fromArray($data);
        $this->assertTrue($dto->verified);
        $this->assertSame('Test', $dto->firstName);
        $this->assertSame($data, $dto->toArray());
    }
}
