<?php declare(strict_types=1);
/** @noinspection PhpUnhandledExceptionInspection */

namespace Amp\ByteStream;

use Amp\PHPUnit\AsyncTestCase;
use Amp\Pipeline\Pipeline;
use function Amp\delay;

final class ReadableStreamChainTest extends AsyncTestCase
{
    public function testOnCloseAfterEof(): void
    {
        $stream = new ReadableStreamChain(new ReadableBuffer());
        self::assertNull($stream->read());

        $calls = [];
        $stream->onClose(static function () use (&$calls): void {
            $calls[] = 'first';
        });
        delay(0);
        self::assertSame([], $calls);

        $stream->close();
        $stream->close();
        $stream->onClose(static function () use (&$calls): void {
            $calls[] = 'second';
        });
        self::assertSame([], $calls);
        delay(0);
        self::assertSame(['first', 'second'], $calls);
    }

    public function testOnCloseOnEmptyChain(): void
    {
        $stream = new ReadableStreamChain();
        $stream->onClose($this->createCallback(1));
        delay(0);
    }

    public function test(): void
    {
        $stream = new ReadableStreamChain(
            $this->createStream(["abc", "def", "hi"]),
            new ReadableBuffer,
            $this->createStream(["kak"])
        );

        self::assertSame("abcdefhikak", buffer($stream));
    }

    private function createStream(array $chunks): ReadableStream
    {
        return new ReadableIterableStream(Pipeline::fromIterable($chunks)->tap(fn () => delay(0.01)));
    }
}
