<?php declare(strict_types=1);

namespace Amp\ByteStream;

use Amp\Cancellation;
use Amp\DeferredFuture;
use Amp\ForbidCloning;
use Amp\ForbidSerialization;
use Amp\Future;

/**
 * @implements \IteratorAggregate<int, string>
 */
final class ReadableStreamChain implements ReadableStream, \IteratorAggregate
{
    use ReadableStreamIteratorAggregate;
    use ForbidCloning;
    use ForbidSerialization;

    /** @var ReadableStream[] */
    private array $sources;

    private bool $reading = false;

    /** False after explicit close, which may occur after EOF. */
    private DeferredFuture|false|null $onClose = null;

    public function __construct(ReadableStream ...$sources)
    {
        $this->sources = $sources;

        if (empty($this->sources)) {
            $this->close();
        }
    }

    #[\Override]
    public function read(?Cancellation $cancellation = null): ?string
    {
        if ($this->reading) {
            throw new PendingReadError;
        }

        if (!$this->sources) {
            return null;
        }

        $this->reading = true;

        try {
            while ($this->sources) {
                $chunk = $this->sources[0]->read($cancellation);
                if ($chunk === null) {
                    \array_shift($this->sources);
                    continue;
                }

                return $chunk;
            }

            return null;
        } finally {
            $this->reading = false;
        }
    }

    #[\Override]
    public function isReadable(): bool
    {
        return !empty($this->sources);
    }

    #[\Override]
    public function close(): void
    {
        $sources = $this->sources;
        $this->sources = [];

        foreach ($sources as $source) {
            $source->close();
        }

        if ($this->onClose !== false) {
            $this->onClose?->complete();
            $this->onClose = false;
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
        $future = $this->onClose === false
            ? Future::complete()
            : ($this->onClose ??= new DeferredFuture)->getFuture();

        $future->finally($onClose);
    }
}
