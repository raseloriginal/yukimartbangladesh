<?php

namespace App\Services;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tells the Node service (realtime/) that something changed, so open screens load it again.
 * It carries no names and no amounts, and nothing breaks when the service is off.
 */
class Live
{
    public static function changed(Trip $trip): void
    {
        self::send(["partner.$trip->partner_id", "user.$trip->delivery_man_id", "suppliers.$trip->partner_id"]);
    }

    /** An order came in from the customer website. */
    public static function newOrder(int $partner): void
    {
        self::send(["partner.$partner"]);
    }

    /** An order from a place no partner serves yet. */
    public static function newRequest(): void
    {
        self::send(['admin']);
    }

    public static function supplierPaid(int $partner): void
    {
        self::send(["partner.$partner", "suppliers.$partner"]);
    }

    /** A signed pass for the browser: which channels it may listen to. */
    public static function pass(): ?string
    {
        $user = auth()->user();
        if (! config('app.realtime.url') || ! config('app.realtime.secret') || ! $user) {
            return null;
        }
        $channel = match ($user->role) {
            'partner', 'staff' => "partner.$user->partner_id",
            'supplier' => "suppliers.$user->partner_id",
            'admin' => 'admin',
            default => "user.$user->id",
        };
        $body = rtrim(strtr(base64_encode(json_encode(['channel' => $channel, 'until' => time() + 12 * 3600])), '+/', '-_'), '=');

        return $body.'.'.hash_hmac('sha256', $body, config('app.realtime.secret'));
    }

    private static function send(array $channels): void
    {
        if (! config('app.realtime.internal_url') || ! config('app.realtime.secret')) {
            return;
        }
        // Only after the change is really saved, and after the reply has gone to the phone.
        DB::afterCommit(fn () => app()->terminating(function () use ($channels) {
            try {
                Http::withToken(config('app.realtime.secret'))->connectTimeout(1)->timeout(2)
                    ->post(config('app.realtime.internal_url').'/changed', ['channels' => $channels]);
            } catch (Throwable $e) {
                logger()->warning('Realtime service did not answer: '.$e->getMessage());
            }
        }));
    }
}
