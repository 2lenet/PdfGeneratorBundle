<?php

namespace Lle\PdfGeneratorBundle\Lib;

/**
 * Lines of a table of a Word template (cloned rows). Any iterable is accepted (array, generator, Doctrine collection);
 * it is read once, in the order of its values, whatever its keys: a null value is an element like another.
 *
 * @implements \Iterator<int, mixed>
 */
class PdfIterable implements \Iterator, \Countable
{
    private int $position = 0;

    /** @var list<mixed> */
    private array $data;

    /** @param iterable<mixed> $data */
    public function __construct(iterable $data)
    {
        $this->data = array_values(is_array($data) ? $data : iterator_to_array($data, false));
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function current(): mixed
    {
        return $this->data[$this->position] ?? null;
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        ++$this->position;
    }

    public function valid(): bool
    {
        return $this->position < count($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }
}
