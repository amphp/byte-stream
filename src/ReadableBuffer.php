<?php declare(strict_types=1);

namespace Amp\ByteStream;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Amp\ForbidCloning;
use Amp\ForbidSerialization;

/**
 * ReadableStream with a single already known data chunk.
 *
 * @implements \IteratorAggregate<int, string>
 */
final class ReadableBuffer implements ReadableStream, \IteratorAggregate
{
    use ReadableStreamIteratorAggregate;
    use ForbidCloning;
    use ForbidSerialization;

    private ?DeferredFuture $onClose = null;

    /**
     * @param string|null $contents Data chunk or `null` for no data chunk.
     */
    public function __construct(private ?string $contents = null)
    {
    }

    #[\Override]
    public function read(?Cancellation $cancellation = null): ?string
    {
        $contents = $this->contents !== '' ? $this->contents : null;
        $this->close();

        return $contents;
    }

    #[\Override]
    public function isReadable(): bool
    {
        return $this->contents !== null;
    }

    #[\Override]
    public function close(): void
    {
        $this->contents = null;
        if ($this->onClose && !$this->onClose->isComplete()) {
            $this->onClose->complete();
        }
    }

    #[\Override]
    public function isClosed(): bool
    {
        return !$this->isReadable();
    }

    #[\Override]
    public function onClose(\Closure $onClose): void
    {
        if (!$this->onClose) {
            $this->onClose = new DeferredFuture;
            if ($this->contents === null) {
                $this->onClose->complete();
            }
        }

        $this->onClose->getFuture()->finally($onClose);
    }
}
