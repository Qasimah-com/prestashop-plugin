<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\PrestaShop\Logger;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;

final class LoggerTest extends ModuleTestCase
{
    public function testInfoAndDebugNeedTheDebugSetting(): void
    {
        $quiet = $this->logger(false);
        $quiet->info('hidden');
        $quiet->debug('hidden');
        $quiet->warning('shown');
        $quiet->error('shown too');

        self::assertSame(['warning', 'error'], array_column($this->logs, 0));

        $this->logs = [];
        $this->logger(true)->info('now shown');

        self::assertSame([['info', 'now shown', []]], $this->logs);
    }

    public function testKeysAreRedactedInMessagesAndContext(): void
    {
        $this->logger()->error('key sk_live_ABCDEF1234 leaked', [
            'nested' => ['secret' => 'whsec_test_0123456789abcdef', 'ok' => 'fine'],
            'publishable' => 'pk_test_Widget123',
            'number' => 12,
        ]);

        self::assertSame('key [redacted] leaked', $this->logs[0][1]);
        self::assertSame([
            'nested' => ['secret' => '[redacted]', 'ok' => 'fine'],
            'publishable' => '[redacted]',
            'number' => 12,
        ], $this->logs[0][2]);
    }

    public function testTheSdkCallbackMapsWarnToWarning(): void
    {
        $callback = $this->logger()->sdkCallback();
        $callback('warn', 'request completed', ['method' => 'GET', 'status' => 503]);

        self::assertSame(['warning', '[sdk] request completed', ['method' => 'GET', 'status' => 503]], $this->logs[0]);
    }
}
