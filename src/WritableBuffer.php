<?php declare(strict_types=1);

namespace Amp\ByteStream;

use Amp\DeferredFuture;
use Amp\ForbidCloning;
use Amp\ForbidSerialization;
use Amp\Future;

final class WritableBuffer implements WritableStream
{
    use ForbidCloning;
    use ForbidSerialization;

    /** @var DeferredFuture<null>|null */
    private ?DeferredFuture $deferredFuture = null;

    private string $contents;

    private bool $closed = false;

    public function __construct()
    {
        $this->contents = '';
    }

    #[\Override]
    public function write(string $bytes): void
    {
        if ($this->closed) {
            throw new ClosedException("The stream has already been closed");
        }

        $this->contents .= $bytes;
    }

    #[\Override]
    public function end(): void
    {
        if ($this->closed) {
            throw new ClosedException("The stream has already been closed");
        }

        $this->close();
    }

    #[\Override]
    public function isWritable(): bool
    {
        return !$this->closed;
    }

    public function buffer(): string
    {
        $this->getCloseFuture()->await();
        return $this->contents;
    }

    #[\Override]
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        $this->deferredFuture?->complete();
        $this->deferredFuture = null;
    }

    #[\Override]
    public function isClosed(): bool
    {
        return $this->closed;
    }

    #[\Override]
    public function onClose(\Closure $onClose): void
    {
        $this->getCloseFuture()->finally($onClose);
    }

    /** @return Future<null> */
    private function getCloseFuture(): Future
    {
        if ($this->closed) {
            static $complete;
            return $complete ??= Future::complete();
        }

        return ($this->deferredFuture ??= new DeferredFuture)->getFuture();
    }
}
