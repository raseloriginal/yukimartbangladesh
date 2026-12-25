<?php

namespace App\Support;

use App\Exceptions\UserError;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Runs an action in one transaction, at most once per key. A double tap or a retry
 * after lost internet gets the first result back instead of recording twice.
 * A second request with the same key waits on the insert until the first one finishes.
 */
final class Once
{
    public static function run(?string $key, string $action, Closure $work): mixed
    {
        if (! Str::isUuid($key)) {
            throw new UserError(t('errors.reload'));
        }

        return DB::transaction(function () use ($key, $action, $work) {
            $user = auth()->id();
            // What was sent, so a changed form is never answered with "saved" for what it said before.
            $input = md5(json_encode(request()->except('_key', '_token', ...array_keys(request()->allFiles()))));
            $new = DB::table('idempotency_keys')->insertOrIgnore(['user_id' => $user, 'key' => $key, 'action' => $action, 'input' => $input]);
            $row = DB::table('idempotency_keys')->where(['user_id' => $user, 'key' => $key]);

            if (! $new) {
                $done = $row->first();
                if ($done->action !== $action) {
                    throw new UserError(t('errors.reload'));
                }

                if ($done->input !== $input) {
                    throw new UserError(t('errors.already_saved'));
                }

                return json_decode($done->result, true);
            }

            $result = $work();
            $row->update(['result' => json_encode($result)]);

            return $result;
        });
    }
}
