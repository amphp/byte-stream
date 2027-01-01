<?php declare(strict_types=1);

namespace Amp\ByteStream;

use Amp\PHPUnit\AsyncTestCase;

final class BufferTest extends AsyncTestCase
{
    private ReadableStream $stream;

    public function setUp(): void
    {
        parent::setUp();
        $this->stream = new ReadableIterableStream(["abc", "def", "g"]);
    }

    public function testBuffer(): void
    {
        self::assertSame("abcdefg", buffer($this->stream));
    }

    public function testResourceBufferLimitIncludesTheChunkExceedingIt(): void
    {
        $resource = \fopen('php://temp', 'w+');
        \fwrite($resource, 'abcdefg');
        \rewind($resource);
        $stream = new ReadableResourceStream($resource, 3);

        try {
            buffer($stream, limit: 4);
            self::fail('Expected the buffer limit to be exceeded');
        } catch (BufferException $exception) {
            self::assertSame('abcdef', $exception->getBuffer());
        }

        self::assertSame('g', buffer($stream, limit: 1));
    }

    public function testBufferLimit(): void
    {
        try {
            buffer($this->stream, limit: 4);
        } catch (BufferException $exception) {
            self::assertSame("abcdef", $exception->getBuffer());
        }
    }
}
