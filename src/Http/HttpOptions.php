<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Http;

final readonly class HttpOptions
{
    /**
     * @param bool $smd         whether "GET <endpoint>?smd" answers with the service mapping description
     * @param int  $maxBodySize size limit of a request body, in bytes; 0 turns the limit off
     */
    public function __construct(
        public bool $smd = true,
        public int $maxBodySize = 1_048_576,
    ) {
    }
}
