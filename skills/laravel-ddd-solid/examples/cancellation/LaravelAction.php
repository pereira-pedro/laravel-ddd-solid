<?php

declare(strict_types=1);

namespace LaravelDddSolid\Cancellation;

use PDOException;

// The same small Eloquent action is sufficient for light and balanced here.
final class CancelOrderAction
{
    public function execute(BuyerOrder $order): Outcome
    {
        try {
            return OrderRecord::inCancellationTransaction(fn (): Outcome => $this->cancelOwnedOrder($order));
        } catch (PDOException) {
            throw new IncompleteCancellation('Cancellation could not be confirmed.');
        }
    }

    private function cancelOwnedOrder(BuyerOrder $order): Outcome
    {
        $state = OrderRecord::lockOwnedState($order);
        if ($state === null) {
            return Outcome::Missing;
        }

        $outcome = $state->cancellation();
        if ($outcome === Outcome::Cancelled) {
            OrderRecord::persistCancellation($order, $state);
        }

        return $outcome;
    }
}
