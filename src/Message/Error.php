<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Message;

use JsonSerializable;

final readonly class Error implements JsonSerializable
{
    public function __construct(
        public int $code,
        public string $message,
        public mixed $data = null,
    ) {
    }

    /** @return array{code: int, message: string, data?: mixed} */
    public function jsonSerialize(): array
    {
        $error = ['code' => $this->code, 'message' => $this->message];
        if ($this->data !== null) {
            $error['data'] = $this->data;
        }

        return $error;
    }
}
