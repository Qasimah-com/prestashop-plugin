<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Support;

use LogicException;
use Qasimha\Exception\ConnectionException;
use Qasimha\Http\TransportInterface;
use Qasimha\Http\TransportRequest;
use Qasimha\Http\TransportResponse;
use Throwable;

/**
 * Scripted responses for the SDK's transport, so no HTTP leaves the test process.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<TransportResponse|Throwable> */
    private array $queue = [];

    /** @var list<TransportRequest> */
    public array $requests = [];

    /** @param array<string, mixed> $envelope */
    public function json(int $status, array $envelope): self
    {
        $body = json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        $this->queue[] = new TransportResponse($status, ['content-type' => ['application/json; charset=utf-8']], $body);

        return $this;
    }

    /** @param list<array{field: string, message: string}>|null $errors */
    public function envelope(
        int $status,
        string $code,
        mixed $data,
        bool $success = true,
        string $uuid = 'req-0001',
        string $message = 'ok',
        ?array $errors = null
    ): self {
        return $this->json($status, [
            'success' => $success,
            'uuid' => $uuid,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
        ]);
    }

    public function networkFailure(string $message = 'connection refused'): self
    {
        $this->queue[] = new ConnectionException($message);

        return $this;
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new LogicException('No scripted response left for ' . $request->method . ' ' . $request->url);
        }
        $next = array_shift($this->queue);
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    public function last(): TransportRequest
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new LogicException('No request was sent');
        }

        return $last;
    }

    /** @return array<string, mixed> */
    public function lastJson(): array
    {
        $decoded = json_decode((string) $this->last()->body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new LogicException('Request body is not a JSON object');
        }

        return $decoded;
    }

    public function lastPath(): string
    {
        return (string) parse_url($this->last()->url, PHP_URL_PATH);
    }

    public function pending(): int
    {
        return count($this->queue);
    }
}
