<?php

declare(strict_types=1);

namespace LaravelDddSolid\Cancellation;

use InvalidArgumentException;

// The authenticated session supplies account and buyer. Only the order ID is requested.
final readonly class BuyerOrder
{
    public function __construct(public int $account, public int $buyer, public int $order)
    {
        if (min($account, $buyer, $order) < 1) {
            throw new InvalidArgumentException('Positive identifiers required.');
        }
    }
}

enum Outcome
{
    case Missing;
    case Refused;
    case AlreadyCancelled;
    case Cancelled;
}

enum OrderState: string
{
    case Packed = 'packed';
    case Dispatched = 'dispatched';
    case Cancelled = 'cancelled';

    public function cancellation(): Outcome
    {
        return match ($this) {
            self::Packed => Outcome::Cancelled,
            self::Dispatched => Outcome::Refused,
            self::Cancelled => Outcome::AlreadyCancelled,
        };
    }
}
