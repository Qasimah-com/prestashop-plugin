<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\PrestaShop\Widget;

final class WidgetTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: string|null}> */
    public static function amounts(): iterable
    {
        yield 'float' => [1200.0, '1200.00'];
        yield 'string' => ['300.5', '300.50'];
        yield 'rounded' => [1298.349, '1298.35'];
        yield 'zero' => [0, null];
        yield 'negative' => [-5, null];
        yield 'too large' => [1000000000, null];
        yield 'text' => ['abc', null];
        yield 'null' => [null, null];
    }

    /** @dataProvider amounts */
    public function testAmount(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, Widget::amount($value));
    }

    public function testConfigHoldsOnlyThePublishableKeyLanguageAndCountry(): void
    {
        self::assertSame(['publicKey' => 'pk_test_x', 'lang' => 'ar', 'country' => 'SA'], Widget::config('pk_test_x', 'ar'));
    }
}
