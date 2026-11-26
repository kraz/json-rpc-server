<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Kraz\JsonRpcServer\Auth\IdentityInterface;

use function array_key_exists;
use function implode;
use function is_array;
use function mb_strtolower;

/**
 * Everything the server knows about where a payload came from. The server
 * itself is transport-agnostic: whatever received the payload (an HTTP
 * endpoint, a queue consumer, a console command) describes it here.
 *
 * A method receives the context of its call by declaring a parameter of this type.
 */
final readonly class Context
{
    public const string ATTRIBUTE_HTTP_REQUEST = 'http.request';

    /**
     * The query parameters of the URI the payload was sent to, as an array.
     */
    public const string ATTRIBUTE_HTTP_QUERY = 'http.query';

    /** @var array<string, string> */
    public array $headers;

    /**
     * @param array<string, string|list<string>> $headers       transport headers; the names are case-insensitive
     * @param string|null                        $clientAddress network address of the caller, if there is one
     * @param array<string, mixed>               $attributes    anything else the transport or a middleware wants to pass along
     * @param IdentityInterface|null             $identity      the caller, when the transport has already authenticated it
     * @param string                             $transport     informative: "http", "cli", ...
     */
    public function __construct(
        array $headers = [],
        public string|null $clientAddress = null,
        public array $attributes = [],
        public IdentityInterface|null $identity = null,
        public string $transport = 'unknown',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[mb_strtolower($name)] = is_array($value) ? implode(', ', $value) : $value;
        }

        $this->headers = $normalized;
    }

    public function getHeader(string $name): string|null
    {
        return $this->headers[mb_strtolower($name)] ?? null;
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        return new self($this->headers, $this->clientAddress, [$name => $value] + $this->attributes, $this->identity, $this->transport);
    }

    public function withIdentity(IdentityInterface|null $identity): self
    {
        return new self($this->headers, $this->clientAddress, $this->attributes, $identity, $this->transport);
    }
}
