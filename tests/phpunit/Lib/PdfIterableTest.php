<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\PdfIterable;
use PHPUnit\Framework\TestCase;

class PdfIterableTest extends TestCase
{
    public function testArray(): void
    {
        $lines = new PdfIterable(['a', 'b']);

        $this->assertCount(2, $lines);
        $this->assertSame(['a', 'b'], iterator_to_array($lines));
    }

    public function testGeneratorIsReadOnceAndCanBeIteratedAgain(): void
    {
        $lines = new PdfIterable((static function () {
            yield 'x' => 'a';
            yield 'x' => 'b'; // same key: nothing lost
        })());

        $this->assertCount(2, $lines);
        $this->assertSame(['a', 'b'], iterator_to_array($lines));
        $this->assertSame(['a', 'b'], iterator_to_array($lines));
    }

    public function testNullValueDoesNotEndTheIteration(): void
    {
        $this->assertSame(['a', null, 'c'], iterator_to_array(new PdfIterable(['a', null, 'c'])));
    }

    public function testKeysOfTheSourceAreIgnored(): void
    {
        $this->assertSame(['a', 'b'], iterator_to_array(new PdfIterable([5 => 'a', 'k' => 'b'])));
    }

    public function testEmpty(): void
    {
        $lines = new PdfIterable(new \ArrayIterator([]));

        $this->assertCount(0, $lines);
        $this->assertSame([], iterator_to_array($lines));
    }
}
