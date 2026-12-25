<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Slot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Which delivery slots can be used now. A slot closes by its own clock; dispatching never closes it. */
class Slots
{
    public const CLOSES_BEFORE_MINUTES = 15;

    /** Customers: today's open slots and tomorrow's. $slots: a partner's slots, for someone who is not logged in as that partner. */
    public function forCustomers(?Collection $slots = null): Collection
    {
        return $this->choices(fn (Carbon $start) => now()->lt($start->copy()->subMinutes(self::CLOSES_BEFORE_MINUTES)), $slots);
    }

    /** Phone orders: any slot that has not ended, even after it has closed for customers. */
    public function forOffice(): Collection
    {
        return $this->choices(fn (Carbon $start, Carbon $end) => now()->lt($end));
    }

    /** The last moment a customer can still order for this slot, or null when it is closed to them. */
    public function openForCustomersUntil(Slot $slot, string $date): ?Carbon
    {
        $until = Carbon::parse($date)->setTimeFromTimeString($slot->starts_at)->subMinutes(self::CLOSES_BEFORE_MINUTES);

        return $slot->active && now()->lt($until) && in_array($until->dayOfWeek, $slot->days, true) ? $until : null;
    }

    /** The slot fields to copy onto an order. */
    public function pick(Collection $choices, ?string $key): array
    {
        $choice = $choices->firstWhere('key', $key) ?? throw new UserError(t('errors.slot_closed'), 'slot');

        return [
            'delivery_date' => $choice['date'],
            'slot_id' => $choice['slot']->id,
            'slot_name' => $choice['slot']->name,
            'slot_starts_at' => $choice['slot']->starts_at,
            'slot_ends_at' => $choice['slot']->ends_at,
        ];
    }

    private function choices(callable $open, ?Collection $slots = null): Collection
    {
        $slots ??= Slot::where('active', true)->orderBy('starts_at')->get();

        return collect([now()->startOfDay(), now()->addDay()->startOfDay()])->flatMap(
            fn (Carbon $day) => $slots
                ->filter(fn (Slot $slot) => in_array($day->dayOfWeek, $slot->days, true)
                    && $open($day->copy()->setTimeFromTimeString($slot->starts_at), $day->copy()->setTimeFromTimeString($slot->ends_at)))
                ->map(fn (Slot $slot) => [
                    'key' => $day->toDateString().'_'.$slot->id,
                    'date' => $day->toDateString(),
                    'slot' => $slot,
                    'label' => day_label($day).' '.$slot->label(),
                ])
        )->values();
    }
}
