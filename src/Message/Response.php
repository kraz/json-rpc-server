<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Message;

use JsonSerializable;

final readonly class Response implements JsonSerializable
{
    private function __construct(
        public string|int|float|null $id,
        public mixed $result,
        public Error|null $error,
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
        return $this->error !== null;
    }

    /** @return array{jsonrpc: string, result?: mixed, error?: Error, id: string|int|float|null} */
    public function jsonSerialize(): array
    {
        if ($this->error !== null) {
            return ['jsonrpc' => '2.0', 'error' => $this->error, 'id' => $this->id];
        }

        return ['jsonrpc' => '2.0', 'result' => $this->result, 'id' => $this->id];
    }
}
