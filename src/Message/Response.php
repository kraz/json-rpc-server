<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Message;

final readonly class Response implements \JsonSerializable
{
    private function __construct(
        public string|int|float|null $id,
        public mixed $result,
        public ?Error $error,
    ) {
    }

    public static function success(string|int|float|null $id, mixed $result): self
    {
        return new self($id, $result, null);
    }

    public static function failure(string|int|float|null $id, Error $error): self
    {
        return new self($id, null, $error);
    }

    public function isError(): bool
    {
        return null !== $this->error;
    }

    /**
     * @return array{jsonrpc: string, result?: mixed, error?: Error, id: string|int|float|null}
     */
    public function jsonSerialize(): array
    {
        if (null !== $this->error) {
            return ['jsonrpc' => '2.0', 'error' => $this->error, 'id' => $this->id];
        }

        return ['jsonrpc' => '2.0', 'result' => $this->result, 'id' => $this->id];
    }
}
