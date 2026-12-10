<?php

namespace App\Services\Auth;

use App\Models\Config;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * S06 (owner, 2026-12-03): two-step sign-in with a 6-digit code from an authenticator app (Authy, Google or Microsoft
 * Authenticator …: TOTP, RFC 6238, 30-second codes, SHA-1, as those apps expect).
 *
 * The owner's decisions: off by default (setting «twoFactor»); when on, an administrator decides per user whether it
 * is required (Χρήστες), and any user may turn it on for themselves; a lost phone = an administrator resets it (or
 * `php artisan users:reset-2fa` on the server, for the last administrator); a computer may be remembered for 5 days.
 *
 * How it is enforced: the password signs the user in as before; TwoFactorGate (web middleware) then lets a user to
 * whom 2FA applies reach only the code page (or the set-up page) until a code is accepted in this session
 * (`two_factor.passed` = the user's id) or the browser carries a valid «remembered» cookie. So every way into a
 * session needs the code: the sign-in form, «Να με θυμάσαι», the password-reset link, Livewire requests.
 */
final class TwoFactor
{
    public const SETTING = 'twoFactor';

    /** session: the user id whose code was accepted in this session */
    public const PASSED = 'two_factor.passed';

    /** session: the key shown on the set-up page until its first code confirms it */
    public const PENDING = 'two_factor.pending';

    public const TRUST_COOKIE = 'ep_2fa_trusted';

    public const TRUST_DAYS = 5;

    /** wrong codes per user: 5 a minute, 20 in 15 minutes (a 6-digit code has a million values) */
    public const MAX_PER_MINUTE = 5;

    public const MAX_PER_PERIOD = 20;

    public const PERIOD_MINUTES = 15;

    /** codes of the step before and after are accepted too (a phone's clock may be a little off) */
    private const WINDOW = 1;

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf(self::SETTING) === '1';
    }

    /** The code is asked of this user: the setting is on and the user has set it up or must */
    public static function applies(User $user): bool
    {
        return self::enabled() && ($user->hasTwoFactor() || $user->two_factor_required);
    }

    /** An administrator requires it but the user has not set it up yet: the set-up page comes first */
    public static function needsSetup(User $user): bool
    {
        return self::enabled() && $user->two_factor_required && ! $user->hasTwoFactor();
    }

    public static function passed(Request $request, User $user): bool
    {
        return $request->hasSession() && $request->session()->get(self::PASSED) === $user->id;
    }

    /** Signed in with the password, the code not yet given (TwoFactorGate marks a remembered computer as passed) */
    public static function pending(Request $request, User $user): bool
    {
        return self::applies($user) && ! self::passed($request, $user);
    }

    /** After an accepted code: a new session id (a higher level of trust), then the mark */
    public static function markPassed(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PASSED, $user->id);
        $request->session()->forget(self::PENDING);
    }

    /**
     * The user's key, or null when it cannot be read: it was encrypted with another APP_KEY (a new key on the server).
     * Such a user cannot give a valid code until an administrator resets it (or `users:reset-2fa --all`).
     */
    public static function secretOf(User $user): ?string
    {
        try {
            return $user->two_factor_secret;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }
    }

    public static function newSecret(): string
    {
        return (new Google2FA())->generateSecretKey(32);   // 160 bits, as RFC 4226 recommends
    }

    /**
     * Whether $code is the current code of $secret and newer than the last one accepted. Returns the code's 30-second
     * step (to be stored, so the same code is refused the second time) or null.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if ($secret === '' || ! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        // with no earlier step the library answers true instead of the step: 0 makes it always return the step
        $step = (new Google2FA())->verifyKeyNewer($secret, $code, $lastStep ?? 0, self::WINDOW);

        return is_int($step) ? $step : null;
    }

    /**
     * Review of S06: takes the accepted code's step in one conditional update, so two requests sending the same code at
     * the same moment cannot both pass (both read the old step before either saved it), and an older step never
     * overwrites a newer one. False: another request took this step (or a newer one) first: the code counts as used.
     */
    public static function consumeStep(User $user, int $step): bool
    {
        $taken = User::whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->toBase()->update(['two_factor_last_step' => $step]);
        if ($taken === 1) {
            $user->forceFill(['two_factor_last_step' => $step])->syncOriginalAttribute('two_factor_last_step');
        }

        return $taken === 1;
    }

    /** The current code of a key (tests, and the e2e set-up through the page's own key) */
    public static function currentCode(string $secret): string
    {
        return (new Google2FA())->getCurrentOtp($secret);
    }

    /** The link the app reads from the QR code: the service's name as issuer, the user name as the account */
    public static function otpauthUrl(User $user, string $secret): string
    {
        $issuer = trim((string) Config::getConfigValueOf('ipiresiasName')) ?: (string) config('app.name');

        return (new Google2FA())->getQRCodeUrl($issuer, $user->username, $secret);
    }

    /** The QR code as inline SVG (no picture library needed, nothing loaded from elsewhere) */
    public static function qrSvg(User $user, string $secret): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd())))
            ->writeString(self::otpauthUrl($user, $secret));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg) ?? $svg;
    }

    /** The key in groups of four, easier to type into an app by hand */
    public static function grouped(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    // ---- wrong codes ----------------------------------------------------------------------------------------------

    /** Seconds to wait, 0 when another try is allowed */
    public static function waitSeconds(User $user): int
    {
        $wait = 0;
        foreach (self::counters($user) as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /**
     * Z33 (C1): this try counted before the code is checked (parallel tries all passed a counter none of them had raised
     * yet); the seconds to wait when that is one too many, and then the try is given back (a refused try does not count)
     */
    public static function reserveTry(User $user): int
    {
        $wait = SignInCounters::reserve(self::counters($user));
        if ($wait) {
            SignInCounters::release(self::counters($user));
        }

        return $wait;
    }

    /**
     * A right code: its try given back, and the minute's counter cleared; the longer one runs out by itself (as the
     * password's, Z17a)
     */
    public static function clearFailures(User $user): void
    {
        SignInCounters::release(self::counters($user));
        RateLimiter::clear('two-factor:'.$user->id);
    }

    /** @return array<string, array{int, int}> key => [maximum, seconds] */
    private static function counters(User $user): array
    {
        return [
            'two-factor:'.$user->id => [self::MAX_PER_MINUTE, 60],
            'two-factor-period:'.$user->id => [self::MAX_PER_PERIOD, self::PERIOD_MINUTES * 60],
        ];
    }

    // ---- «remember this computer for 5 days» ----------------------------------------------------------------------

    /**
     * The cookie holds, per user id, until when and a fingerprint of the user's key: Laravel encrypts and signs every
     * cookie (EncryptCookies), and a new key (a reset by the administrator, the user setting it up again) no longer
     * matches the fingerprint, so the computer is asked for a code again.
     */
    public static function trusted(Request $request, User $user): bool
    {
        $entry = self::trustEntries($request)[(string) $user->id] ?? null;

        return is_array($entry)
            && (int) ($entry['until'] ?? 0) > now()->getTimestamp()
            && $user->getRawOriginal('two_factor_secret') !== null
            && hash_equals(self::fingerprint($user, (int) $entry['until']), (string) ($entry['h'] ?? ''));
    }

    public static function trust(Request $request, User $user): void
    {
        $until = now()->getTimestamp() + self::TRUST_DAYS * 86400;
        $entries = array_filter(self::trustEntries($request), fn ($e) => is_array($e) && (int) ($e['until'] ?? 0) > now()->getTimestamp());
        $entries[(string) $user->id] = ['until' => $until, 'h' => self::fingerprint($user, $until)];

        Cookie::queue(Cookie::make(self::TRUST_COOKIE, json_encode($entries), self::TRUST_DAYS * 24 * 60,
            null, null, null, true, false, 'lax'));
    }

    /** @return array<string, mixed> */
    private static function trustEntries(Request $request): array
    {
        $entries = json_decode((string) $request->cookie(self::TRUST_COOKIE, ''), true);

        return is_array($entries) ? $entries : [];
    }

    private static function fingerprint(User $user, int $until): string
    {
        // the stored (encrypted) key: it changes whenever the key does, and needs no decryption
        return hash_hmac('sha256', $user->id.'|'.$until, (string) $user->getRawOriginal('two_factor_secret').'|'.config('app.key'));
    }
}
