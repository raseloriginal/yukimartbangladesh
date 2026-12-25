<?php

namespace App\Http\Middleware;

use App\Support\Input;
use Closure;
use Illuminate\Http\Request;

/** Inputs accept Bangla and English digits. Everything is stored and shown in English digits. */
class EnglishDigits
{
    public function handle(Request $request, Closure $next)
    {
        $input = $request->isJson() ? $request->json() : $request->request;
        $input->replace($this->clean($input->all()));
        // No page takes a list in its address, so drop anything odd typed there.
        $request->query->replace($this->clean(array_filter($request->query->all(), is_string(...))));

        return $next($request);
    }

    private function clean(array $values): array
    {
        array_walk_recursive($values, function (&$value) {
            $value = is_string($value) ? Input::digits($value) : $value;
        });

        return $values;
    }
}
