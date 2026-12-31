<?php

declare(strict_types=1);

namespace LaravelDddSolid\Cancellation;

use Closure;
use PDOException;

final class EloquentCancellations implements CancellationStore
{
    public function atomic(Closure $work): Outcome
    {
        try {
            return OrderRecord::inCancellationTransaction($work);
        } catch (IncompleteCancellation|PDOException) {
            // Database messages can contain SQL and bindings. Keep them out of the core.
            throw new CancellationFailed('Cancellation could not be confirmed.');
        }
    }

    public function lockOwnedOrder(BuyerOrder $order): ?OrderState
    {
        return OrderRecord::lockOwnedState($order);
    }

    public function cancelAndRelease(BuyerOrder $order, OrderState $observed): void
    {
        OrderRecord::persistCancellation($order, $observed);
    }
}
