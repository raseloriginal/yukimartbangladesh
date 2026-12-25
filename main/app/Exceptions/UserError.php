<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\Request;

/** A problem the user can fix. The message says what happened and what to do next. */
class UserError extends Exception
{
    public function __construct(string $message, public readonly ?string $field = null, public readonly array $data = [])
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return true; // expected, so not logged
    }

    public function render(Request $request)
    {
        if (! $request->expectsJson()) {
            return back()->with('error', $this->getMessage())->withInput($request->except('password'));
        }

        return response()->json([
            'message' => $this->getMessage(),
            'errors' => $this->field ? [$this->field => [$this->getMessage()]] : null,
            'data' => $this->data ?: null,
        ], 422);
    }
}
