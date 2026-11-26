<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\AuthenticationException;

use function hash_equals;
use function is_array;
use function is_string;
use function preg_match;

/**
 * Authenticates a caller by a static API key sent in a header, either in a
 * dedicated one ("X-API-Key: <key>") or as "Authorization: Bearer <key>".
 *
 * For clients which cannot set a header the key may also be accepted as a
 * query parameter of the URI ("/rpc?key=<key>"). That is off by default, and
 * for a reason: a URI ends up in access logs, in proxy logs and in the history
 * of whatever made the request, and the key with it. Turn it on only where
 * the network between the clients and the server is trusted.
 */
final readonly class ApiKeyAuthenticator implements AuthenticatorInterface
{
    /**
     * @param array<string, IdentityInterface> $identities     the identities, indexed by their API key
     * @param string|null                      $header         the dedicated header; null to accept the "Authorization" header only
     * @param string|null                      $queryParameter the query parameter which may carry the key instead of a header;
     *                                                         null (the default) to accept headers only
     */
    public function __construct(
        private array $identities,
        private string|null $header = 'X-API-Key',
        private string|null $queryParameter = null,
    ) {
    }

    public function authenticate(Context $context): IdentityInterface|null
    {
        $key = $this->header === null ? null : $context->getHeader($this->header);

        if ($key === null && preg_match('/^Bearer\s+(\S+)$/i', $context->getHeader('Authorization') ?? '', $matches) === 1) {
            $key = $matches[1];
        }

        // A header wins: the query parameter is only the fallback of the clients which cannot send one.
        if ($key === null && $this->queryParameter !== null) {
            $query = $context->getAttribute(Context::ATTRIBUTE_HTTP_QUERY, []);
            $value = is_array($query) ? $query[$this->queryParameter] ?? null : null;
            $key   = is_string($value) && $value !== '' ? $value : null;
        }

        if ($key === null) {
            return null;
        }

        $found = null;
        // No early exit: every key is compared, in constant time.
        foreach ($this->identities as $candidate => $identity) {
            if (! hash_equals((string) $candidate, $key)) {
                continue;
            }

            $found = $identity;
        }

        return $found ?? throw new AuthenticationException('Invalid API key');
    }
}
