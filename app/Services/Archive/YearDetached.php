<?php

namespace App\Services\Archive;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * AR01c: a change refused because the protocol's year is locked or detached to the archive ΑΡΙΑΔΝΗ
 * (DetachedYears::assertProtocolWritable() and the model safety net). Shown as a 409 page; a Livewire component shows
 * it as a message (ProtocolForm::exception()).
 */
final class YearDetached extends RuntimeException
{
    public function __construct(public readonly int $year)
    {
        parent::__construct(DetachedYears::message($year));
    }

    public function render(Request $request)
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 409)
            : app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, new HttpException(409, $this->getMessage()));
    }
}
