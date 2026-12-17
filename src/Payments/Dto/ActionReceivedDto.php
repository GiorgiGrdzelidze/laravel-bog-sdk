<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use ArrayAccess;
use ArrayIterator;
use Countable;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use LogicException;

/**
 * The bank's answer to a refund, a pre-authorization approval or a rejection: the request was received.
 * What became of it comes with the callback and in the order's actions, under the same action id.
 *
 * Stands in for the array it was before 2.0 where PHP lets an object do so: $answer['action_id'], foreach, count(),
 * json_encode() and collect() all give the bank's answer. It is still not an array to is_array(), an (array) cast,
 * the array_* functions, empty() or an array type hint; rawData is the array itself.
 *
 * @implements ArrayAccess<string, mixed>
 * @implements Arrayable<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 */
final readonly class ActionReceivedDto implements Arrayable, ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @param  string|null  $key  The docs' sample is "request_received".
     * @param  array<string, mixed>  $rawData  The answer as the bank sent it.
     */
    public function __construct(
        public ?string $key,
        public ?string $message,
        public ?string $actionId,
        public array $rawData = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: Read::text($data['key'] ?? null),
            message: Read::text($data['message'] ?? null),
            actionId: Read::text($data['action_id'] ?? null),
            rawData: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rawData;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->rawData;
    }

    /**
     * @return ArrayIterator<string, mixed>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->rawData);
    }

    public function count(): int
    {
        return count($this->rawData);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->rawData[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->rawData[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new LogicException('The bank\'s answer cannot be changed.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new LogicException('The bank\'s answer cannot be changed.');
    }
}
