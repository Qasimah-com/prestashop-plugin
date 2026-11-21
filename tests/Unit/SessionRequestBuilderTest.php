<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\Exception\ValidationException;
use Qasimha\Money;
use Qasimha\PrestaShop\SessionRequestBuilder;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;
use Qasimha\Request\CreateSessionRequest;

final class SessionRequestBuilderTest extends ModuleTestCase
{
    /** @param array<string, mixed> $request */
    private static function assertIdentities(array $request): void
    {
        $sum = 0;
        foreach ($request['items'] as $item) {
            self::assertSame(
                Money::halalas($item['totalAmount']),
                $item['quantity'] * Money::halalas($item['unitPrice']) - Money::halalas($item['discountAmount']),
                'line identity for ' . $item['referenceId']
            );
            $sum += Money::halalas($item['totalAmount']);
        }
        self::assertSame(
            Money::halalas($request['totalAmount']),
            $sum + Money::halalas($request['taxAmount']) + Money::halalas($request['shippingAmount'])
                - Money::halalas($request['discountAmount']),
            'order identity'
        );
        $body = CreateSessionRequest::fromArray($request)->toArray();
        self::assertSame($request['orderReferenceId'], $body['orderReferenceId']);
    }

    public function testTheThreeLineBasketHoldsBothIdentities(): void
    {
        $request = SessionRequestBuilder::build(self::basket());

        self::assertIdentities($request);
        self::assertSame('XKBKNABJK', $request['orderReferenceId']);
        self::assertSame(1094.0, $request['totalAmount']);
        self::assertSame(0.0, $request['taxAmount']);
        self::assertSame(25.0, $request['shippingAmount']);
        self::assertSame(50.0, $request['discountAmount']);
        self::assertSame('SAR', $request['currencyCode']);
        self::assertSame('SA', $request['countryCode']);
        self::assertSame('Demo Store - XKBKNABJK', $request['description']);
        self::assertCount(3, $request['items']);

        $cable = $request['items'][1];
        self::assertSame('12-3', $cable['referenceId']);
        self::assertSame('SKU-2', $cable['sku']);
        self::assertSame(3, $cable['quantity']);
        self::assertSame(33.34, $cable['unitPrice']);
        self::assertSame(100.0, $cable['totalAmount']);
        self::assertSame(0.02, $cable['discountAmount']);
        self::assertSame(13.04, $cable['taxAmount']);
        self::assertSame('physical', $cable['type']);
        self::assertSame('digital', $request['items'][2]['type']);
        self::assertNull($request['items'][2]['sku']);
    }

    public function testConsumerAddressesAndRiskSignals(): void
    {
        $request = SessionRequestBuilder::build(self::basket());

        self::assertSame(['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'phoneNumber' => '+966512349999', 'email' => 'cart-shopper@qasimha.test', 'nationalId' => null], $request['consumer']);
        self::assertSame('SA', $request['shippingAddress']['countryCode']);
        self::assertSame('Apt 4', $request['shippingAddress']['line2']);
        self::assertSame('+966512349999', $request['shippingAddress']['phoneNumber']);
        self::assertNull($request['billingAddress']['line2']);
        self::assertNull($request['billingAddress']['region']);
        self::assertNull($request['billingAddress']['phoneNumber']);
        self::assertSame(['orderIsDigital' => false, 'isExistingCustomer' => true, 'totalOrderCount' => 3], $request['riskAssessment']);
        self::assertSame(self::basket()['urls'], $request['merchantUrl']);
    }

    public function testAPositiveRoundingResidualBecomesTax(): void
    {
        $request = SessionRequestBuilder::build(self::basket(['total' => 1094.01]));

        self::assertSame(0.01, $request['taxAmount']);
        self::assertSame(50.0, $request['discountAmount']);
        self::assertIdentities($request);
    }

    public function testANegativeRoundingResidualBecomesDiscount(): void
    {
        $request = SessionRequestBuilder::build(self::basket(['total' => 1093.99]));

        self::assertSame(0.0, $request['taxAmount']);
        self::assertSame(50.01, $request['discountAmount']);
        self::assertIdentities($request);
    }

    public function testGiftWrappingIsADigitalItem(): void
    {
        $request = SessionRequestBuilder::build(self::basket(['wrapping' => 10.0, 'total' => 1104.0]));

        self::assertCount(4, $request['items']);
        self::assertSame(['gift-wrapping', 'Gift wrapping', 'digital', 10.0], [
            $request['items'][3]['referenceId'],
            $request['items'][3]['name'],
            $request['items'][3]['type'],
            $request['items'][3]['totalAmount'],
        ]);
        self::assertIdentities($request);
    }

    public function testADigitalOnlyBasketIsFlagged(): void
    {
        $basket = self::basket(['total' => 120.0, 'shipping' => 0.0, 'discount' => 0.0]);
        $basket['lines'] = [$basket['lines'][2]];

        $request = SessionRequestBuilder::build($basket);

        self::assertTrue($request['riskAssessment']['orderIsDigital']);
        self::assertIdentities($request);
    }

    public function testStoreAmountsWithSixDecimalsAreRoundedFirst(): void
    {
        $basket = self::basket();
        $basket['lines'][0]['total'] = 898.999999;
        $basket['lines'][0]['tax'] = 117.260869;

        $request = SessionRequestBuilder::build($basket);

        self::assertSame(899.0, $request['items'][0]['totalAmount']);
        self::assertSame(117.26, $request['items'][0]['taxAmount']);
        self::assertIdentities($request);
    }

    public function testAnEmptyBasketIsRefused(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Items');

        SessionRequestBuilder::build(self::basket(['lines' => []]));
    }

    public function testANegativeLineIsRefused(): void
    {
        $basket = self::basket();
        $basket['lines'][1]['total'] = -1;

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Items[1].TotalAmount');

        SessionRequestBuilder::build($basket);
    }

    public function testTheSdkNamesAMissingConsumerField(): void
    {
        $basket = self::basket();
        $basket['consumer']['firstName'] = '';

        $request = SessionRequestBuilder::build($basket);

        try {
            CreateSessionRequest::fromArray($request);
            self::fail('expected a validation error');
        } catch (ValidationException $exception) {
            self::assertSame('is required', $exception->fieldMessage('Consumer.FirstName'));
        }
    }

    public function testBillingAddressStandsInForAMissingShippingAddress(): void
    {
        $request = SessionRequestBuilder::build(self::basket(['shippingAddress' => null]));

        self::assertSame('King Fahd Rd', $request['shippingAddress']['line1']);
        self::assertIdentities($request);
    }

    public function testLongTextIsBoundedAndEmptyReferencesAreNumbered(): void
    {
        $basket = self::basket();
        $basket['lines'][0]['name'] = str_repeat('x', 600);
        $basket['lines'][0]['reference'] = '';

        $request = SessionRequestBuilder::build($basket);

        self::assertSame(500, mb_strlen($request['items'][0]['name']));
        self::assertSame('line-0', $request['items'][0]['referenceId']);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function phones(): iterable
    {
        yield 'local mobile' => ['0512349999', '+966512349999'];
        yield 'spaced' => ['051 234 9999', '+966512349999'];
        yield 'nine digits' => ['512349999', '+966512349999'];
        yield 'e164' => ['+966512349999', '+966512349999'];
        yield 'double zero' => ['00966512349999', '+966512349999'];
        yield 'other country' => ['+971501234567', '+971501234567'];
        yield 'empty' => ['', ''];
    }

    /** @dataProvider phones */
    public function testPhoneNormalisation(string $input, string $expected): void
    {
        self::assertSame($expected, SessionRequestBuilder::phone($input));
    }
}
