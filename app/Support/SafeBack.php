<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;

/**
 * Z33 (C43, third security review): «back to the page before», but only to a page of this site.
 *
 * Laravel's back() / redirect()->back() take the browser's Referer header as it is. A link on another site to a page
 * that sends the user back (a protocol number that does not exist, a printout refused by «Περιορισμός λίστας», the
 * inbox without access, a missing file) therefore sent a signed-in user on to that other site from the school's own
 * address: an open redirect. Use this instead of back() everywhere.
 */
final class SafeBack
{
    public static function redirect(?string $fallback = null): RedirectResponse
    {
        return redirect()->to(self::url($fallback));
    }

    /** The previous page when it is on this site (same scheme, host and port); else $fallback or the user's home page */
    public static function url(?string $fallback = null): string
    {
        $previous = url()->previous();
        $root = url('/');
        if ($previous === $root || str_starts_with($previous, $root.'/') || str_starts_with($previous, $root.'?')) {
            return $previous;
        }
        if ($fallback !== null) {
            return url($fallback);
        }
        $user = auth()->user();

        return $user ? Navigation::landing($user) : $root;
    }
}
