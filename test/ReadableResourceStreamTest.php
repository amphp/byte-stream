<?php declare(strict_types=1);

namespace Amp\ByteStream;

use function Amp\async;
use function Amp\delay;

final class ReadableResourceStreamTest extends TlsStreamTestCase
{
    public function testGetResource(): void
    {
        $stream = new ReadableResourceStream(\STDIN);

        self::assertSame(\STDIN, $stream->getResource());
    }

    public function testNonStream(): void
    {
        $this->expectException(\Error::class);
        $this->expectExceptionMessage("Expected a valid stream");

        /** @noinspection PhpParamsInspection */
        new ReadableResourceStream(42);
    }

    public function testNotReadable(): void
    {
        $this->expectException(\Error::class);
        $this->expectExceptionMessage("Expected a readable stream");

        new ReadableResourceStream(\STDOUT);
    }

    public function testClosedRemoteSocketWithFork(): void
    {
        $server = \stream_socket_server("tcp://127.0.0.1:0");
        $address = \stream_socket_get_name($server, false);

        $a = \stream_socket_client("tcp://" . $address);
        $b = \stream_socket_accept($server);

        // Creates a fork without having to deal with it…
        // The fork inherits the FDs of the current process.
        $proc = \proc_open("sleep 3", [
            ['pipe', 'r'],
            ['pipe', 'w'],
            ['pipe', 'w'],
        ], $pipes);

        $stream = new ReadableResourceStream($a);
        \stream_socket_shutdown($b, \STREAM_SHUT_RDWR);
        \fclose($b);

        try {
            // Read must succeed before the sub-process exits
            $start = \microtime(true);
            self::assertNull($stream->read());
            self::assertLessThanOrEqual(1, \microtime(true) - $start);
        } finally {
            \proc_terminate($proc);
            \proc_close($proc);
        }
    }

    public function testTlsStreamReadAndWrite(): void
    {
        $this->setTimeout(2);

        [$read, $write] = $this->createTlsPair();

        $input = new ReadableResourceStream($read);
        $output = new WritableResourceStream($write);

        $output->write('test');

        self::assertFalse(\feof($read), 'feof should return false, but will buffer data');

        $data = $input->read();

        self::assertSame('test', $data);

        $future = async(fn () => $input->read());

        delay(0.1); // Allow read operation above to suspend in event-loop.

        self::assertFalse($future->isComplete());

        $output->write('test');
        $output->close();

        self::assertFalse(\feof($read), 'feof should return false, but will buffer data');

        self::assertSame('test', $future->await());
        self::assertNull($input->read());

        self::assertTrue(\feof($read));
    }

    public function testTcpReadWithDataPendingIssuesSingleRead(): void
    {
        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);

        \fwrite($write, 'test');
        \fclose($write);
        $this->waitUntilReadable($read);

        self::assertSame('test', $stream->read());

        // Reading the data must not have consumed the pending FIN: a second recv() or a liveness check (MSG_PEEK)
        // after the data, as issued by stream_get_contents() and feof(), would have set the eof flag.
        self::assertFalse(\stream_get_meta_data($read)['eof']);
        self::assertTrue($stream->isReadable());

        self::assertNull($stream->read());
        self::assertTrue(\stream_get_meta_data($read)['eof']);
    }

    public function testTcpEofAfterData(): void
    {
        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);
        $closed = false;
        $stream->onClose(function () use (&$closed): void {
            $closed = true;
        });

        \fwrite($write, 'test');
        $this->waitUntilReadable($read);

        self::assertSame('test', $stream->read());

        \fclose($write);
        $this->waitUntilReadable($read);

        self::assertNull($stream->read());
        self::assertFalse($stream->isReadable());
        self::assertTrue($stream->isClosed());

        delay(0); // onClose callbacks are invoked asynchronously.
        self::assertTrue($closed);

        self::assertNull($stream->read());
    }

    public function testTcpPeerClosesDuringPendingRead(): void
    {
        $this->setTimeout(2);

        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);

        $future = async(fn () => $stream->read());
        delay(0.01);
        self::assertFalse($future->isComplete());

        \fwrite($write, 'partial');
        \fclose($write);

        self::assertSame('partial', $future->await());

        $future = async(fn () => $stream->read());
        self::assertNull($future->await());
        self::assertFalse($stream->isReadable());
    }

    public function testTcpPeerClosesWithNoDataDuringPendingRead(): void
    {
        $this->setTimeout(2);

        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);

        $future = async(fn () => $stream->read());
        delay(0.01);
        self::assertFalse($future->isComplete());

        \fclose($write);

        self::assertNull($future->await());
        self::assertFalse($stream->isReadable());
    }

    public function testTcpConnectionReset(): void
    {
        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);

        $this->resetConnection($read, $write);

        self::assertNull($stream->read());
        self::assertFalse($stream->isReadable());
    }

    public function testTcpConnectionResetDuringPendingRead(): void
    {
        $this->setTimeout(2);

        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);

        $future = async(fn () => $stream->read());
        delay(0.01);
        self::assertFalse($future->isComplete());

        $this->resetConnection($read, $write);

        self::assertNull($future->await());
        self::assertFalse($stream->isReadable());
    }

    public function testTcpLargePayloadReadAcrossManyReads(): void
    {
        $this->setTimeout(5);

        [$read, $write] = $this->createTcpPair();

        $stream = new ReadableResourceStream($read);
        $output = new WritableResourceStream($write);

        $payload = \random_bytes(256 * 1024 + 7);

        $writer = async(function () use ($output, $payload): void {
            $output->write($payload);
            $output->close();
        });

        $buffer = '';
        $reads = 0;
        while (null !== $chunk = $stream->read()) {
            self::assertLessThanOrEqual(ReadableResourceStream::DEFAULT_CHUNK_SIZE, \strlen($chunk));
            $buffer .= $chunk;
            ++$reads;
        }

        $writer->await();

        self::assertSame($payload, $buffer);
        self::assertGreaterThanOrEqual(\intdiv(\strlen($payload), ReadableResourceStream::DEFAULT_CHUNK_SIZE), $reads);
    }

    public function testTlsEnabledAfterConstruction(): void
    {
        $this->setTimeout(2);

        $input = null;
        $output = null;

        // TLS is enabled after the stream objects have been created, as amphp/socket does, so the stream must not
        // take the plain TCP read path chosen for the socket at construction.
        [$read, $write] = $this->createTlsPair(function ($server, $client) use (&$input, &$output): void {
            $input = new ReadableResourceStream($server);
            $output = new WritableResourceStream($client);
        });

        \assert($input instanceof ReadableResourceStream && $output instanceof WritableResourceStream);

        \stream_set_blocking($read, false);

        // Each write is sent as a separate TLS record. A TLS read keeps using stream_get_contents(), which returns
        // all records available up to the limit, while a single fread() would only return the first record.
        $output->write('te');
        $output->write('st');
        $this->waitUntilReadable($read);
        delay(0.01);

        self::assertSame('test', $input->read());

        $output->write('test');

        self::assertFalse(\feof($read), 'feof should return false, but will buffer data');

        self::assertSame('test', $input->read());

        $future = async(fn () => $input->read());

        delay(0.1); // Allow read operation above to suspend in event-loop.

        self::assertFalse($future->isComplete());

        $output->write('test');
        $output->close();

        self::assertFalse(\feof($read), 'feof should return false, but will buffer data');

        self::assertSame('test', $future->await());
        self::assertNull($input->read());
    }

    /**
     * @return array{resource, resource} Server side and client TCP pair.
     */
    private function createTcpPair(): array
    {
        $server = \stream_socket_server('tcp://127.0.0.1:0');
        if ($server === false) {
            self::fail('Failed to create TCP server');
        }

        $client = \stream_socket_client('tcp://' . \stream_socket_get_name($server, false));
        $connection = \stream_socket_accept($server, 5);
        \fclose($server);

        if ($client === false || $connection === false) {
            self::fail('Failed to connect TCP pair');
        }

        return [$connection, $client];
    }

    /**
     * Closes $peer while it has unread data, so the kernel resets the connection: a recv() on $stream then fails
     * with ECONNRESET, for which fread() returns false.
     *
     * @param resource $stream
     * @param resource $peer
     */
    private function resetConnection($stream, $peer): void
    {
        \fwrite($stream, 'unread');
        $this->waitUntilReadable($peer);
        \fclose($peer);
        $this->waitUntilReadable($stream);
    }

    /**
     * @param resource $stream
     */
    private function waitUntilReadable($stream): void
    {
        $r = [$stream];
        $w = $e = null;
        self::assertSame(1, \stream_select($r, $w, $e, 1), 'Stream did not become readable');
    }
}
