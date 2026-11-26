<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Attribute;

use Attribute;

use function array_values;

/**
 * Marks a class whose methods carrying #[JsonRpcMethod] are exposed.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class JsonRpcService
{
    /** @var list<string> */
    public array $servers;

    /**
     * @param string|null         $namespace   prefix of the method names: "math" exposes add() as "math.add"
     * @param string|null         $description what the service is about; documentation only
     * @param string|list<string> $servers     names of the servers which expose the methods of the class
     */
    public function __construct(
        public string|null $namespace = null,
        public string|null $description = null,
        string|array $servers = ['default'],
    ) {
        $this->servers = array_values((array) $servers);
    }
}
