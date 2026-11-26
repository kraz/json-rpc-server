<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Protocol;

use JsonException;
use Kraz\JsonRpcServer\Exception\InvalidRequestException;
use Kraz\JsonRpcServer\Exception\ParseErrorException;
use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Message\Response;
use stdClass;

use function array_key_exists;
use function array_map;
use function array_values;
use function count;
use function get_object_vars;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function max;

use const JSON_THROW_ON_ERROR;

/**
 * Decodes a JSON document into JSON-RPC 2.0 requests, following the rules of
 * the specification for everything which is not one.
 */
final readonly class MessageParser
{
    /**
     * @param int $maxDepth     nesting limit of the JSON document
     * @param int $maxBatchSize number of calls allowed in a batch; 0 turns the limit off
     */
    public function __construct(
        private int $maxDepth = 64,
        private int $maxBatchSize = 100,
    ) {
    }

    public function parse(string $json): Payload
    {
        try {
            $data = json_decode($json, false, max(1, $this->maxDepth), JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new Payload([Response::failure(null, new ParseErrorException()->toError())], false);
        }

        if ($data instanceof stdClass) {
            return new Payload([$this->parseRequest($data)], false);
        }

        if (! is_array($data) || $data === []) {
            return new Payload([$this->invalid(null)], false);
        }

        if ($this->maxBatchSize > 0 && count($data) > $this->maxBatchSize) {
            return new Payload([$this->invalid(null, 'Invalid Request: the batch is too large', ['maxBatchSize' => $this->maxBatchSize])], false);
        }

        return new Payload(array_map($this->parseRequest(...), array_values($data)), true);
    }

    private function parseRequest(mixed $data): Request|Response
    {
        if (! $data instanceof stdClass) {
            return $this->invalid(null);
        }

        $members = get_object_vars($data);

        $id = $members['id'] ?? null;
        if ($id !== null && ! is_string($id) && ! is_int($id) && ! is_float($id)) {
            return $this->invalid(null);
        }

        if (($members['jsonrpc'] ?? null) !== '2.0') {
            return $this->invalid($id);
        }

        $method = $members['method'] ?? null;
        if (! is_string($method) || $method === '') {
            return $this->invalid($id);
        }

        $params = array_key_exists('params', $members) ? $members['params'] : [];
        if (! is_array($params) && ! $params instanceof stdClass) {
            return $this->invalid($id);
        }

        return new Request(
            $method,
            self::toArray($params),
            $id,
            ! array_key_exists('id', $members),
            $params instanceof stdClass,
        );
    }

    /** @param array<string, mixed>|null $data */
    private function invalid(string|int|float|null $id, string $message = 'Invalid Request', array|null $data = null): Response
    {
        return Response::failure($id, new InvalidRequestException($message, $data)->toError());
    }

    /**
     * @param array<array-key, mixed>|stdClass $value
     *
     * @return array<array-key, mixed>
     */
    private static function toArray(array|stdClass $value): array
    {
        $result = [];
        foreach ($value instanceof stdClass ? get_object_vars($value) : $value as $key => $item) {
            $result[$key] = is_array($item) || $item instanceof stdClass ? self::toArray($item) : $item;
        }

        return $result;
    }
}
