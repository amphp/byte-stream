<?php declare(strict_types=1);

namespace Amp\ByteStream;

use Amp\PHPUnit\AsyncTestCase;
use function Amp\async;
use function Amp\delay;

final class WritableBufferTest extends AsyncTestCase
{
    public function testWrite(): void
    {
        $output = new WritableBuffer();
        $output->write('foo');
        $output->end();

        self::assertSame('foo', $output->buffer());
    }

    public function testEnd(): void
    {
        $output = new WritableBuffer();
        $output->write('foo');
        $output->write('bar');
        $output->end();

        self::assertSame('foobar', $output->buffer());
    }

    public function testBufferBeforeAndAfterClose(): void
    {
        $output = new WritableBuffer();
        $pending = async($output->buffer(...));
        delay(0);
        self::assertFalse($pending->isComplete());

        $output->write('foo');
        $output->close();

        self::assertSame('foo', $pending->await());
        self::assertSame('foo', $output->buffer());
    }

    public function testCloseCallbacksRunInOrder(): void
    {
        $output = new WritableBuffer();
        $events = [];
        $output->onClose(static function () use (&$events): void {
            $events[] = 'early';
        });
        $output->end();
        $output->onClose(static function () use (&$events): void {
            $events[] = 'late';
        });

        self::assertSame([], $events);
        delay(0);
        self::assertSame(['early', 'late'], $events);
    }

    public function testDoubleClose(): void
    {
        $output = new WritableBuffer();
        $output->close();
        $output->close();

        $this->expectNotToPerformAssertions();
    }

    public function testThrowsOnWritingToClosedBuffer(): void
    {
        $this->expectException(ClosedException::class);

        $output = new WritableBuffer();
        $output->write('foo');
        $output->end();
        $output->write('bar');
    }

    public function testThrowsOnEndingToClosedBuffer(): void
    {
        $this->expectException(ClosedException::class);

        $output = new WritableBuffer();
        $output->write('foo');
        $output->end();
        $output->end();
    }
}
