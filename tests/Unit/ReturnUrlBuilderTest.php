<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\PrestaShop\ReturnParams;
use Qasimha\PrestaShop\ReturnUrlBuilder;
use Qasimha\Request\CreateSessionRequest;

final class ReturnUrlBuilderTest extends TestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef';

    private static function builder(): ReturnUrlBuilder
    {
        return new ReturnUrlBuilder(
            static fn (string $controller, array $params): string => 'https://shop.example/module/qasimha/' . $controller
                . '?' . http_build_query($params)
        );
    }

    public function testTheThreeUrlsCarryTheOrderTokenAndOutcome(): void
    {
        $urls = self::builder()->urls(1001, self::TOKEN);

        self::assertSame(
            'https://shop.example/module/qasimha/return?qasimha_order=1001&qasimha_token=' . self::TOKEN . '&qasimha_outcome=success',
            $urls['success']
        );
        self::assertStringContainsString('/return?', $urls['failure']);
        self::assertStringContainsString('qasimha_outcome=failure', $urls['failure']);
        self::assertStringContainsString('/cancel?', $urls['cancel']);
        self::assertStringContainsString('qasimha_outcome=cancel', $urls['cancel']);
    }

    public function testTheUrlsPassTheSdkValidation(): void
    {
        $urls = self::builder()->urls(1001, self::TOKEN);
        $request = [
            'orderReferenceId' => 'ORDER-1',
            'totalAmount' => 10.0,
            'items' => [['referenceId' => 'a', 'name' => 'A', 'type' => 'physical', 'quantity' => 1, 'unitPrice' => 10.0, 'totalAmount' => 10.0]],
            'consumer' => ['firstName' => 'N', 'lastName' => 'A', 'phoneNumber' => '+966512349999'],
            'shippingAddress' => ['firstName' => 'N', 'lastName' => 'A', 'line1' => 'x', 'city' => 'Riyadh', 'countryCode' => 'SA'],
            'merchantUrl' => $urls,
        ];

        self::assertSame($urls, CreateSessionRequest::fromArray($request)->toArray()['merchantUrl']);
    }

    public function testTokensAreThirtyTwoHexCharactersAndUnique(): void
    {
        $token = ReturnUrlBuilder::token();

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);
        self::assertNotSame($token, ReturnUrlBuilder::token());
    }

    public function testParamsRoundTrip(): void
    {
        $query = [
            ReturnUrlBuilder::PARAM_ORDER => '1001',
            ReturnUrlBuilder::PARAM_TOKEN => self::TOKEN,
            ReturnUrlBuilder::PARAM_OUTCOME => 'cancel',
        ];

        $params = ReturnParams::fromQuery($query);

        self::assertNotNull($params);
        self::assertSame(1001, $params->idOrder);
        self::assertSame(self::TOKEN, $params->token);
        self::assertTrue($params->isCancel());
        self::assertTrue($params->matches(self::TOKEN));
        self::assertFalse($params->matches(strrev(self::TOKEN)));
        self::assertFalse($params->matches(''));
    }

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function rejected(): iterable
    {
        yield 'missing everything' => [[]];
        yield 'missing token' => [[ReturnUrlBuilder::PARAM_ORDER => '1', ReturnUrlBuilder::PARAM_OUTCOME => 'success']];
        yield 'short token' => [[ReturnUrlBuilder::PARAM_ORDER => '1', ReturnUrlBuilder::PARAM_TOKEN => 'abc', ReturnUrlBuilder::PARAM_OUTCOME => 'success']];
        yield 'unknown outcome' => [[ReturnUrlBuilder::PARAM_ORDER => '1', ReturnUrlBuilder::PARAM_TOKEN => self::TOKEN, ReturnUrlBuilder::PARAM_OUTCOME => 'paid']];
        yield 'non-numeric order' => [[ReturnUrlBuilder::PARAM_ORDER => '1 OR 1', ReturnUrlBuilder::PARAM_TOKEN => self::TOKEN, ReturnUrlBuilder::PARAM_OUTCOME => 'success']];
        yield 'zero order' => [[ReturnUrlBuilder::PARAM_ORDER => '0', ReturnUrlBuilder::PARAM_TOKEN => self::TOKEN, ReturnUrlBuilder::PARAM_OUTCOME => 'success']];
        yield 'array values' => [[ReturnUrlBuilder::PARAM_ORDER => ['1'], ReturnUrlBuilder::PARAM_TOKEN => self::TOKEN, ReturnUrlBuilder::PARAM_OUTCOME => 'success']];
    }

    /**
     * @dataProvider rejected
     * @param array<string, mixed> $query
     */
    public function testMalformedParamsAreRejected(array $query): void
    {
        self::assertNull(ReturnParams::fromQuery($query));
    }
}
