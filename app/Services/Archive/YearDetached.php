<?php

namespace App\Services\Archive;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * AR01c: a change refused because the protocol's year is locked or detached to the archive ΑΡΙΑΔΝΗ
 * (DetachedYears::assertProtocolWritable() and the model safety net). Shown as a 409 page; a Livewire component shows
 * it as a message (ProtocolForm::exception()).
 *
 * Z25: a refusal, not a fault: never written to the log (it was, as an ERROR with a stack trace, for a stamp change on a
 * locked year). The background clean-ups leave the frozen years out before they get here (DetachedYears::frozen()).
 */
final class YearDetached extends RuntimeException implements ShouldntReport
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
