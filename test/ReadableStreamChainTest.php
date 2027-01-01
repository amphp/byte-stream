<?php declare(strict_types=1);
/** @noinspection PhpUnhandledExceptionInspection */

namespace Amp\ByteStream;

use Amp\PHPUnit\AsyncTestCase;
use Amp\Pipeline\Pipeline;
use function Amp\delay;

final class ReadableStreamChainTest extends AsyncTestCase
{
    public function test(): void
    {
        $stream = new ReadableStreamChain(
            $this->createStream(["abc", "def", "hi"]),
            new ReadableBuffer,
            $this->createStream(["kak"])
        );

        self::assertSame("abcdefhikak", buffer($stream));
    }

    public function testExhaustedSourcesAreReleasedBeforeTheChainIsClosed(): void
    {
        $first = new ReadableBuffer("a");
        $reference = \WeakReference::create($first);
        $last = new ReadableBuffer("c");
        $chain = new ReadableStreamChain($first, new ReadableBuffer("b"), $last);
        unset($first);

        self::assertSame("a", $chain->read());
        self::assertSame("b", $chain->read());
        self::assertNull($reference->get());

        $chain->close();
        self::assertTrue($last->isClosed());
        self::assertNull($chain->read());
    }

    private function createStream(array $chunks): ReadableStream
    {
        return new ReadableIterableStream(Pipeline::fromIterable($chunks)->tap(fn () => delay(0.01)));
    }
}
