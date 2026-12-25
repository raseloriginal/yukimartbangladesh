<?php

namespace App\Http\Controllers;

use App\Support\Input;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

abstract class Controller
{
    /** Validates with the Bangla messages from ui.php. */
    protected function check(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules, t('validation'), t('fields'))->validate();
    }

    /** Rule for a whole-taka amount. */
    protected function takaRule(int $min = 1): Closure
    {
        return function (string $field, mixed $value, Closure $fail) use ($min) {
            $paisa = Input::taka($value);
            if ($paisa === null) {
                $fail(t('validation.taka'));
            } elseif ($paisa < $min * 100) {
                $fail(t('validation.taka_min', ['min' => taka($min * 100)]));
            }
        };
    }

    protected function phoneRule(): Closure
    {
        return function (string $field, mixed $value, Closure $fail) {
            $phone = Input::phone($value);
            $missing = 11 - strlen($phone);
            if ($missing > 0) {
                $fail(t('validation.phone_short', ['n' => $missing]));
            } elseif (! preg_match('/^01\d{9}$/', $phone)) {
                $fail(t('validation.phone'));
            }
        };
    }

    /** The page shows the message and then opens the address. */
    protected function done(string $message, ?string $go = null, array $data = []): JsonResponse
    {
        if ($go) {
            session()->flash('ok', $message);
        }

        return response()->json(['message' => $message, 'go' => $go, 'data' => $data ?: null]);
    }
}
