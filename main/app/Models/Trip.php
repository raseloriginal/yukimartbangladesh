<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One delivery man, one area, one slot. Stages: collecting, delivering, submitted, closed. */
class Trip extends Model
{
    use BelongsToPartner;

    protected $casts = ['delivery_date' => 'date'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function man(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_man_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderBy('number');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class);
    }

    public function settlementEvents(): HasMany
    {
        return $this->hasMany(SettlementEvent::class)->orderBy('id');
    }

    /** Opening cash and everything the partner added, oldest first. */
    public function cashEntries(): Collection
    {
        return DB::table('trip_cash_entries as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.trip_id', $this->id)->orderBy('c.id')
            ->get(['c.kind', 'c.amount', 'c.user_role', 'c.created_at', 'u.name']);
    }

    /** The money he was given: opening cash and whatever the partner added since. */
    public function cash(): int
    {
        return (int) DB::table('trip_cash_entries')->where('trip_id', $this->id)->sum('amount');
    }

    public function slotLabel(): string
    {
        return day_label($this->delivery_date).' '.slot_label($this->slot_name, $this->slot_starts_at, $this->slot_ends_at);
    }

    /** উপশহর, আজ বিকেল 4টা–6টা */
    public function label(): string
    {
        return $this->area->name.', '.$this->slotLabel();
    }

    /** Where the delivery man continues. */
    public function nextPage(): string
    {
        return match (true) {
            $this->stage === 'closed' => route('trips.mine'),
            $this->stage === 'collecting' => route('trip.collect', $this->id),
            $this->stage === 'submitted' || $this->settlement?->status === 'declined' => route('trip.settlement', $this->id),
            default => route('trip.deliveries', $this->id),
        };
    }
}
