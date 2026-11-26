<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Attribute;

use Attribute;

use function array_values;

/**
 * Exposes a public method as a JSON-RPC method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class JsonRpcMethod
{
    /** @var list<string>|null */
    public array|null $servers;

    /**
     * @param string|null              $name        name within the namespace of the service; the name of the PHP method by default
     * @param string|null              $description shown in the service mapping description; the summary of the doc block by default
     * @param string|list<string>|null $servers     names of the servers which expose the method; those of the service by default
     */
    public function __construct(
        public string|null $name = null,
        public string|null $description = null,
        string|array|null $servers = null,
    ) {
        $this->servers = $servers === null ? null : array_values((array) $servers);
    }
}
