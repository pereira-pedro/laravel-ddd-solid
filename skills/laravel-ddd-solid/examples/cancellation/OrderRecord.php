<?php

declare(strict_types=1);

namespace LaravelDddSolid\Cancellation;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use PDO;
use PDOException;
use RuntimeException;

final class IncompleteCancellation extends RuntimeException {}

// Ownership is the entire access rule. One local hold per order, no stock counter.
final class OrderRecord extends Model
{
    protected $table = 'orders';

    public $timestamps = false;

    /** @param Closure(): Outcome $work */
    public static function inCancellationTransaction(Closure $work): Outcome
    {
        $connection = (new self)->getConnection();
        $callerLevel = $connection->transactionLevel();
        $committingPdo = null;
        try {
            return $connection->transaction(static function (Connection $db) use ($work, &$committingPdo): Outcome {
                $outcome = $work();
                // Only an outermost successful callback proceeds to a physical commit.
                if ($db->transactionLevel() === 1) {
                    $committingPdo = $db->getRawPdo();
                }

                return $outcome;
            });
        } catch (PDOException $failure) {
            if ($committingPdo instanceof PDO) {
                self::recoverFailedCommit($connection, $committingPdo);
            } elseif ($connection->transactionLevel() > $callerLevel) {
                // Rollback itself failed. A lost savepoint can leave both Laravel and PDO
                // reporting a transaction that the engine already aborted.
                $connection->disconnect();
            }

            throw $failure;
        }
    }

    private static function recoverFailedCommit(Connection $connection, PDO $pdo): void
    {
        // A deferred constraint can leave SQLite in a transaction even when Laravel reports level zero.
        if ($connection->transactionLevel() !== 0 || $connection->getRawPdo() !== $pdo) {
            return;
        }

        try {
            if ($pdo->inTransaction() && ! $pdo->rollBack()) {
                $connection->disconnect();
            }
        } catch (PDOException) {
            // Discard the uncertain connection and preserve the original commit error.
            $connection->disconnect();
        }
    }

    private static function owned(BuyerOrder $key): Builder
    {
        return self::query()
            ->where('account_id', $key->account)
            ->where('buyer_id', $key->buyer)
            ->whereKey($key->order);
    }

    public static function lockOwnedState(BuyerOrder $key): ?OrderState
    {
        $record = self::owned($key)->lockForUpdate()->first(['state']);
        if ($record === null) {
            return null;
        }

        $raw = $record->getRawOriginal('state');
        $state = is_string($raw) ? OrderState::tryFrom($raw) : null;

        return $state ?? throw new IncompleteCancellation('Unsupported order state.');
    }

    // Only call after a successful decision inside the locking transaction.
    // These conditional updates deliberately require no model observers.
    public static function persistCancellation(BuyerOrder $key, OrderState $observed): void
    {
        $connection = (new self)->getConnection();
        if ($connection->transactionLevel() === 0) {
            throw new IncompleteCancellation('Cancellation requires a transaction.');
        }
        if ($observed->cancellation() !== Outcome::Cancelled) {
            throw new IncompleteCancellation('Order cannot be cancelled.');
        }

        $changed = self::owned($key)->where('state', $observed->value)
            ->update(['state' => OrderState::Cancelled->value]);
        if ($changed !== 1) {
            throw new IncompleteCancellation('Expected one unchanged order.');
        }

        $released = $connection->table('holds')
            ->where('account_id', $key->account)
            ->where('order_id', $key->order)
            ->where('active', true)
            ->update(['active' => false]);
        if ($released !== 1) {
            throw new IncompleteCancellation('Expected one active hold.');
        }
    }
}
