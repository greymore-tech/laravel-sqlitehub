<?php

namespace SQLiteHub\Laravel;

use Countable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * An embedding, sent to the database as a float32 blob: the format of libSQL's F32_BLOB columns, 4 bytes a number
 * (about a third of the same vector stored as JSON text).
 *
 * @implements Arrayable<int, float>
 */
final class Vector implements Arrayable, Countable, JsonSerializable
{
    /** @var list<float> */
    public readonly array $values;

    /** @param  iterable<mixed>  $values */
    public function __construct(iterable $values)
    {
        $floats = [];
        foreach ($values as $value) {
            if (! is_int($value) && ! is_float($value) || ! is_finite((float) $value)) {
                throw new InvalidArgumentException('A vector holds finite numbers only.');
            }
            $floats[] = (float) $value;
        }
        if ($floats === []) {
            throw new InvalidArgumentException('A vector needs at least one number.');
        }
        $this->values = $floats;
    }

    /** A vector read back from an F32_BLOB column. */
    public static function fromBinary(string $bytes): self
    {
        return new self(array_values((array) unpack('g*', $bytes)));
    }

    public function toBinary(): string
    {
        return pack('g*', ...$this->values);
    }

    /** @return list<float> */
    public function toArray(): array
    {
        return $this->values;
    }

    public function count(): int
    {
        return count($this->values);
    }

    /** @return list<float> */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
