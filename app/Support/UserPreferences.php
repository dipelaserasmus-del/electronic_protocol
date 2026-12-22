<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * R3d: a user's own choices for the screens (owner, 2026-11-18: per user, so they follow the user to every computer),
 * stored in users.preferences. Only known keys with allowed values are kept; anything else is refused.
 * - width: 'full' (the whole window, default) or 'narrow' (about half of a wide screen, centred, as older apps)
 * - form (R1i): the protocol page's sections: one or two columns, where each section is, which are collapsed
 * - home (R3e): the user's home page: 'all', 'd' (προς Διεκπεραίωση) or 'e' (προς Ενημέρωση); none = the role's
 * - envelope (R5q): the inbox's look: 'none' (a thin line between e-mails), 'airmail', 'paper', 'plain'; none set =
 *   the setting inboxEnvelope (envelope())
 * - narrowWidth (R3j): the narrow page's width in rem, set with − / + (none = the default, about half the screen)
 * - inboxOrder (R5v): the inbox's order, 'newest' or 'oldest' first; none set = the setting emailFetchOrderDesc
 * - seasonOff (HD01): the holiday period (Season::at()'s id, e.g. 'christmas-2026') in which the user turned the seasonal
 *   envelopes off; the next period has another id, so they come back by themselves. Set through the key 'season' ('on'
 *   removes it, 'off' stores the current period); never set directly.
 * - backupMail (R6p, owner 2026-12-03): administrators only: 'on' (default) / 'off', the daily backup's e-mails to them
 * - inboxMail (R5zb, owner 2026-12-08): where the inbox shows each e-mail: 'below' its form (default, as before) or
 *   'beside' it, in a pane on the right that follows the form being worked on (only where the page is wide enough)
 * - inboxPart (R5zr, owner 2026-12-18): which part of an e-mail the inbox shows, 'html' (default) or 'text', with a
 *   switch in its place (every e-mail of the page, below the form and in the pane); an e-mail with one part shows that
 * - inboxExtra, inboxAssign (R5zt, owner 2026-12-22): the folds «Επιπλέον πεδία Εισερχόμενων» and «Ανάθεση και απόδειξη
 *   παραλαβής» of the inbox's forms, 'closed' (default) or 'open', the same in every e-mail's form
 * - inboxListWidth, inboxMailWidth (R5zw, owner 2026-12-22): the widths of the inbox's list and of the e-mail beside its
 *   form, dragged by the user, in thousandths of the page (so they fit another screen); null = the original widths. The
 *   least widths are kept by app.scss (.inbox-layout)
 */
final class UserPreferences
{
    public const DEFAULTS = ['width' => 'full', 'stamped' => 'yes', 'backupMail' => 'on', 'inboxMail' => 'below', 'inboxPart' => 'html',
        'inboxExtra' => 'closed', 'inboxAssign' => 'closed'];

    /** allowed values per key */
    public const VALUES = ['width' => ['full', 'narrow'], 'home' => ['all', 'd', 'e'], 'stamped' => ['yes', 'no'],   // R4f: files with the stamp or the original
        'envelope' => ['none', 'airmail', 'paper', 'plain'],   // R5q
        'inboxOrder' => ['newest', 'oldest'],   // R5v
        'backupMail' => ['on', 'off'],   // R6p
        'inboxMail' => ['below', 'beside'],   // R5zb
        'inboxPart' => ['html', 'text'],   // R5zr
        'inboxExtra' => ['open', 'closed'], 'inboxAssign' => ['open', 'closed']];   // R5zt

    /** R3j (owner, 2026-11-25): numeric choices: [min, max, step]; null clears the choice (back to the default) */
    public const RANGES = ['narrowWidth' => [40, 160, 5],
        // R5zw: thousandths of the page; wide enough for the least widths (rem, app.scss) on any screen (review of #443)
        'inboxListWidth' => [10, 950, 1], 'inboxMailWidth' => [10, 950, 1]];

    /** choices that null removes (the default comes back): R3j's numbers, and R5q's look (the setting inboxEnvelope) */
    public const CLEARABLE = ['envelope'];

    /** R5q (owner, 2026-11-25): the inbox's looks (key => [label, icon]); «Καμία» = R5o's thin line between e-mails */
    public const ENVELOPES = [
        'none' => ['Καμία (μόνο μια γραμμή)', 'dash-lg'],
        'airmail' => ['Αεροπορικός φάκελος', 'envelope-paper'],
        'paper' => ['Χάρτινος φάκελος', 'envelope'],
        'plain' => ['Λιτός φάκελος', 'envelope-open'],
    ];

    /** R5q: the user's look of the inbox: their own choice, otherwise the setting inboxEnvelope (air mail if unset) */
    public static function envelope(?User $user): string
    {
        $own = $user?->preferences['envelope'] ?? null;
        if (self::valid('envelope', $own)) {
            return $own;
        }
        $setting = (string) \App\Models\Config::getConfigValueOf('inboxEnvelope');
        return self::valid('envelope', $setting) ? $setting : 'airmail';
    }

    /** R5v (owner, 2026-11-26): the inbox newest first? The user's own choice (under ⚙, R3m), else the setting */
    public static function inboxNewestFirst(?User $user): bool
    {
        $own = $user?->preferences['inboxOrder'] ?? null;
        if (self::valid('inboxOrder', $own)) {
            return $own === 'newest';
        }
        return (bool) \App\Models\Config::getConfigValueOf('emailFetchOrderDesc');
    }

    /** R3m (owner, 2026-12-02): the inbox's orders under ⚙ (key => [label, icon]) */
    public const INBOX_ORDERS = [
        'newest' => ['Νεότερα πρώτα', 'sort-down'],
        'oldest' => ['Παλαιότερα πρώτα', 'sort-up'],
    ];

    /**
     * R5zb (owner, 2026-12-08): where the inbox shows the e-mail, under ⚙ (key => [label, icon]). «Δίπλα» needs a wide
     * page (app.scss: from 1100px of page, 1400px with the list too); on a narrower one the e-mail stays below the form.
     */
    public const INBOX_MAIL = [
        'below' => ['Κάτω από τη φόρμα', 'layout-text-window-reverse'],
        'beside' => ['Δίπλα στη φόρμα, εφόσον υπάρχει χώρος', 'layout-three-columns'],
    ];

    /** R5zb: does the user want the e-mail beside its form? (default: below, as before) */
    public static function inboxMailBeside(?User $user): bool
    {
        return self::get($user, 'inboxMail') === 'beside';
    }

    /** R5zr (owner, 2026-12-18): the part of the e-mails the inbox shows, 'html' (default) or 'text' */
    public static function inboxPart(?User $user): string
    {
        return (string) self::get($user, 'inboxPart');
    }

    /** R3e (owner, 2026-11-20): the home pages a user can choose (key => [label, icon, address]) */
    public const HOMES = [
        'all' => ['Όλα τα πρωτόκολλα', 'collection', Home::LIST],
        'd' => ['προς Διεκπεραίωση', 'pencil-square', '/home/list/d'],   // R2j: the icons of the list's pills
        'e' => ['προς Ενημέρωση', 'eye', '/home/list/e'],
    ];

    /** HD01: the setting with which an administrator turns the seasonal envelopes off for everyone (never stored = on) */
    public const SEASONAL_SETTING = 'inboxSeasonal';

    /**
     * HD01 (owner, 2026-12-02): the holiday period whose switch the inbox's ⚙ shows: there is one now and the
     * administrator has not turned the decorations off. Null: no switch.
     *
     * @return array{name: string, id: string}|null
     */
    public static function seasonPeriod(?CarbonInterface $moment = null): ?array
    {
        $setting = \App\Models\Config::getConfigValueOf(self::SEASONAL_SETTING);
        if (! ($setting === null || $setting === '' || (bool) $setting)) {
            return null;
        }
        return Season::at($moment);
    }

    /** HD01: the season the user's envelopes are decorated for now ('christmas', 'easter', 'summer'), or null */
    public static function season(?User $user, ?CarbonInterface $moment = null): ?string
    {
        $period = self::seasonPeriod($moment);
        if ($period === null || ($user?->preferences['seasonOff'] ?? null) === $period['id']) {
            return null;
        }
        return $period['name'];
    }

    public static function get(?User $user, string $key): mixed
    {
        if ($key === 'season') {   // HD01: on / off for the period now
            $period = self::seasonPeriod();
            return $period !== null && ($user?->preferences['seasonOff'] ?? null) === $period['id'] ? 'off' : 'on';
        }
        $value = $user?->preferences[$key] ?? null;
        return self::valid($key, $value) ? $value : (self::DEFAULTS[$key] ?? null);
    }

    /** R5zw: the user's own widths of the inbox's columns as CSS variables for <body> ('' = none of their own) */
    public static function inboxWidths(?User $user): string
    {
        $css = '';
        foreach (['inboxListWidth' => '--inbox-list', 'inboxMailWidth' => '--inbox-mail'] as $key => $name) {
            if (($share = self::get($user, $key)) !== null) {
                $css .= "$name: ".($share / 10).'%;';
            }
        }
        return $css;
    }

    public static function valid(string $key, mixed $value): bool
    {
        if (isset(self::RANGES[$key])) {
            [$min, $max, $step] = self::RANGES[$key];
            return is_int($value) && $value >= $min && $value <= $max && ($value - $min) % $step === 0;
        }
        return isset(self::VALUES[$key]) && in_array($value, self::VALUES[$key], true);
    }

    /**
     * R1i: sections of the protocol page, in three places: two columns and a full-width row below them. The default is
     * the layout of R1g (the rarely used Ανάθεση and receipt below everything else).
     */
    public const FORM_SECTIONS = ['general' => 'Γενικά', 'incoming' => 'Εισερχόμενο', 'done' => 'Διεκπεραίωση',
        'outgoing' => 'Εξερχόμενο', 'attachments' => 'Συνημμένα', 'assign' => 'Ανάθεση', 'receipt' => 'Απόδειξη παραλαβής'];

    public const FORM_ZONES = ['left', 'right', 'bottom'];

    public const FORM_DEFAULT = [
        'columns' => 2,
        'zones' => ['left' => ['general', 'incoming'], 'right' => ['done', 'outgoing', 'attachments'], 'bottom' => ['assign', 'receipt']],
        'collapsed' => [],
    ];

    /**
     * R1i: the user's arrangement of the protocol page, always complete and valid: unknown sections are dropped,
     * each section is in one place once, and sections missing from it (e.g. added later) go where the default has them.
     *
     * @return array{columns: int, zones: array<string, list<string>>, collapsed: list<string>}
     */
    public static function formLayout(?User $user): array
    {
        return self::normaliseForm($user?->preferences['form'] ?? null);
    }

    public static function setFormLayout(User $user, array $layout): void
    {
        $user->forceFill(['preferences' => array_merge($user->preferences ?? [], ['form' => self::normaliseForm($layout)])])->save();
    }

    public static function resetFormLayout(User $user): void
    {
        $prefs = $user->preferences ?? [];
        unset($prefs['form']);
        $user->forceFill(['preferences' => $prefs])->save();
    }

    private static function normaliseForm(mixed $layout): array
    {
        $layout = is_array($layout) ? $layout : [];
        $out = ['columns' => in_array($layout['columns'] ?? null, [1, 2], true) ? $layout['columns'] : self::FORM_DEFAULT['columns'], 'zones' => [], 'collapsed' => []];
        $placed = [];
        foreach (self::FORM_ZONES as $zone) {
            $out['zones'][$zone] = [];
            foreach ((array) ($layout['zones'][$zone] ?? []) as $id) {
                if (is_string($id) && isset(self::FORM_SECTIONS[$id]) && ! isset($placed[$id])) {
                    $out['zones'][$zone][] = $id;
                    $placed[$id] = true;
                }
            }
        }
        foreach (self::FORM_DEFAULT['zones'] as $zone => $ids) {
            foreach ($ids as $id) {
                if (! isset($placed[$id])) {
                    $out['zones'][$zone][] = $id;
                }
            }
        }
        $out['collapsed'] = array_values(array_intersect(array_keys(self::FORM_SECTIONS), (array) ($layout['collapsed'] ?? [])));
        return $out;
    }

    /** Saves one choice; false (nothing saved) for an unknown key or value. */
    public static function set(User $user, string $key, mixed $value): bool
    {
        if ($key === 'season') {   // HD01: off until the next holiday period; on again at once
            $period = self::seasonPeriod();
            if (! in_array($value, ['on', 'off'], true) || $period === null) {
                return false;
            }
            $prefs = $user->preferences ?? [];
            unset($prefs['seasonOff']);
            if ($value === 'off') {
                $prefs['seasonOff'] = $period['id'];
            }
            $user->forceFill(['preferences' => $prefs])->save();
            return true;
        }
        if ($value === null && (isset(self::RANGES[$key]) || in_array($key, self::CLEARABLE, true))) {   // R3j: «Επαναφορά»; R5q: back to the setting
            $prefs = $user->preferences ?? [];
            unset($prefs[$key]);
            $user->forceFill(['preferences' => $prefs])->save();
            return true;
        }
        if (! self::valid($key, $value)) {
            return false;
        }
        $user->forceFill(['preferences' => array_merge($user->preferences ?? [], [$key => $value])])->save();
        return true;
    }
}
