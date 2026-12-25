<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToPartner;

    public const EDITABLE = ['new', 'confirmed'];

    protected $casts = ['delivery_date' => 'date', 'finished_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(CustomerLedger::class);
    }

    /** Adds order_due (still owed for this order) and customer_due (owed in total). */
    #[Scope]
    protected function withDues(Builder $query): void
    {
        $query->withSum('ledger as order_due', 'amount')
            ->addSelect(['customer_due' => CustomerLedger::selectRaw('coalesce(sum(amount), 0)')->whereColumn('customer_id', 'orders.customer_id')]);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true) || $this->isBeingCollected();
    }

    /** Dispatched, but the delivery man is still collecting. Only the partner may still change it. */
    public function isBeingCollected(): bool
    {
        return $this->status === 'dispatched' && auth()->user()->isPartner() && $this->trip?->stage === 'collecting';
    }

    public function isDelivered(): bool
    {
        return in_array($this->status, ['delivered', 'partially_delivered'], true);
    }

    /** paid, partial or unpaid. Only a delivered order has a payment state. */
    public function paymentState(): ?string
    {
        $due = (int) $this->order_due;

        return match (true) {
            ! $this->isDelivered() => null,
            $due <= 0 => 'paid',
            $due >= $this->final_total => 'unpaid',
            default => 'partial',
        };
    }

    public function slotLabel(): string
    {
        return day_label($this->delivery_date).' '.slot_label($this->slot_name, $this->slot_starts_at, $this->slot_ends_at);
    }

    public function itemsLabel(): string
    {
        return $this->items->map(fn ($item) => $item->name.' '.t('count', ['n' => $item->taken ?? $item->quantity]))->implode(', ');
    }

    /** The customer gave an address for this order that is not the saved one. */
    public function hasNewAddress(): bool
    {
        $saved = $this->customer;

        return $this->area_id !== $saved->area_id || $this->address !== $saved->address || $this->landmark !== $saved->landmark;
    }
}
