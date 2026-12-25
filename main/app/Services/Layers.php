<?php

namespace App\Services;

/** A pile of units with their cost. The last units put on are the first taken off. */
final class Layers
{
    /** @var list<array{lot: ?int, quantity: int, cost: int}> */
    private array $pile = [];

    /** @param iterable<object{quantity: int, cost: int, lot?: ?int}> $rows */
    public static function from(iterable $rows): self
    {
        $layers = new self;
        foreach ($rows as $row) {
            if ($row->quantity > 0) {
                $layers->pile[] = ['lot' => $row->lot ?? null, 'quantity' => (int) $row->quantity, 'cost' => (int) $row->cost];
            } else {
                $layers->take(-$row->quantity, $row->lot ?? null);
            }
        }

        return $layers;
    }

    /** @return list<array{lot: ?int, quantity: int, cost: int}> */
    public function take(int $quantity, ?int $lot = null): array
    {
        $parts = [];
        for ($i = count($this->pile) - 1; $i >= 0 && $quantity > 0; $i--) {
            $layer = $this->pile[$i];
            if (! $layer['quantity'] || ($lot && $layer['lot'] !== $lot)) {
                continue;
            }
            $n = min($quantity, $layer['quantity']);
            $cost = $n === $layer['quantity'] ? $layer['cost'] : intdiv($layer['cost'] * $n, $layer['quantity']);
            $this->pile[$i] = ['lot' => $layer['lot'], 'quantity' => $layer['quantity'] - $n, 'cost' => $layer['cost'] - $cost];
            $parts[] = ['lot' => $layer['lot'], 'quantity' => $n, 'cost' => $cost];
            $quantity -= $n;
        }
        if ($quantity > 0) {
            throw new \LogicException('More units taken back than were collected.');
        }

        return $parts;
    }
}
