<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

/**
 * Error codes defined by the JSON-RPC 2.0 specification, plus the
 * implementation-defined server errors (-32000 to -32099) this library uses.
 */
final class ErrorCode
{
    public const int PARSE_ERROR      = -32700;
    public const int INVALID_REQUEST  = -32600;
    public const int METHOD_NOT_FOUND = -32601;
    public const int INVALID_PARAMS   = -32602;
    public const int INTERNAL_ERROR   = -32603;

    public const int AUTHENTICATION_REQUIRED = -32001;
    public const int ACCESS_DENIED           = -32003;
    public const int RATE_LIMIT_EXCEEDED     = -32029;

    private function __construct()
    {
    }
}
