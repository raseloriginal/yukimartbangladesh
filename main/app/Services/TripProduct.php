<?php

namespace App\Services;

/** One product on a trip, in units. */
final class TripProduct
{
    public int $need = 0;

    public int $delivered = 0;

    /** @var array<int, int> collection point => units taken there */
    public array $got = [];

    /** @var array<int, int> collection point => what those units cost */
    public array $cost = [];

    public int $outside = 0;

    public int $outsidePaid = 0;

    /** @var array<int, int> collection point => units given back after delivery */
    public array $returned = [];

    public int $outsideReturned = 0;

    public ?int $outsideStore = null;

    public function __construct(public readonly int $id) {}

    public function fromPoints(): int
    {
        return array_sum($this->got);
    }

    public function collected(): int
    {
        return $this->fromPoints() + $this->outside;
    }

    /** আরও লাগবে */
    public function remaining(): int
    {
        return max(0, $this->need - $this->collected());
    }

    /** Units nobody needs any more: not taken at a door, or an order became smaller. */
    public function leftover(): int
    {
        return max(0, $this->collected() - $this->need - $this->delivered);
    }

    /** Units from suppliers and own stores go back first. */
    public function leftoverForPoints(): int
    {
        return min($this->leftover(), $this->fromPoints());
    }

    /** Only what cannot have come from a supplier is the outside purchase's. */
    public function leftoverOutside(): int
    {
        return $this->leftover() - $this->leftoverForPoints();
    }

    public function returnsDone(): bool
    {
        return array_sum($this->returned) === $this->leftoverForPoints() && $this->outsideReturned === $this->leftoverOutside();
    }
}
