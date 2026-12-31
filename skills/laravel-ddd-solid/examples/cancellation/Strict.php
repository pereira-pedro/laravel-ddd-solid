<?php

declare(strict_types=1);

namespace LaravelDddSolid\Cancellation;

use Closure;
use RuntimeException;

final class CancellationFailed extends RuntimeException {}

// atomic() rolls back a failed write and maps storage errors to CancellationFailed.
// A lost commit acknowledgment leaves the outcome unknown. Recheck before retrying.
interface CancellationStore
{
    /** @param Closure(): Outcome $work */
    public function atomic(Closure $work): Outcome;

    public function lockOwnedOrder(BuyerOrder $order): ?OrderState;

    public function cancelAndRelease(BuyerOrder $order, OrderState $observed): void;
}

final readonly class CancelOrder
{
    public function __construct(private CancellationStore $store) {}

    public function execute(BuyerOrder $order): Outcome
    {
        return $this->store->atomic(function () use ($order): Outcome {
            $state = $this->store->lockOwnedOrder($order);
            $outcome = $state?->cancellation() ?? Outcome::Missing;
            if ($outcome === Outcome::Cancelled) {
                $this->store->cancelAndRelease($order, $state);
            }

            return $outcome;
        });
    }
}
