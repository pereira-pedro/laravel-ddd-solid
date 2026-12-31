<?php

declare(strict_types=1);

namespace LaravelDddSolid\Example;

use DomainException;
use InvalidArgumentException;

final readonly class StockBalance
{
    public function __construct(public int $onHand, public int $held)
    {
        if ($held < 0 || $held > $onHand) {
            throw new InvalidArgumentException('Inconsistent stock counts.');
        }
    }

    public function available(): int
    {
        return $this->onHand - $this->held;
    }

    public function reserve(int $units, int $buffer = 0): self
    {
        if ($units < 1) {
            throw new InvalidArgumentException('Reservations require a positive quantity.');
        }
        if ($buffer < 0) {
            throw new InvalidArgumentException('A stock buffer cannot be negative.');
        }
        if ($units > $this->available() - $buffer) {
            throw new DomainException('Insufficient stock.');
        }

        return new self($this->onHand, $this->held + $units);
    }
}
