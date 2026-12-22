<?php

namespace App\Support;

use App\Models\Config;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * FR02 (owner, 2026-12-22): contacts and forwarding are optional for the whole application; an administrator turns them on in
 * Ρυθμίσεις → «Επαφές και προώθηση». Off (the default): no menu entry, button or field, and every route and action refuses.
 * Turning it off keeps the contacts.
 */
final class ContactsMode
{
    public const SETTING = 'contactsMode';

    public const OFF = '0';

    /** the contacts only: nothing is sent */
    public const CONTACTS = 'contacts';

    /** FR04: and e-mails forwarded to them */
    public const FORWARDING = 'forwarding';

    public const OPTIONS = [self::OFF => 'Κλειστό', self::CONTACTS => 'Μόνο επαφές', self::FORWARDING => 'Επαφές και προώθηση'];

    public static function contacts(): bool
    {
        return self::value() !== self::OFF;
    }

    public static function forwarding(): bool
    {
        return self::value() === self::FORWARDING;
    }

    /** Anything that is not one of the options is off */
    public static function value(): string
    {
        $value = (string) Config::getConfigValueOf(self::SETTING);

        return isset(self::OPTIONS[$value]) && $value !== self::OFF && self::tables() ? $value : self::OFF;
    }

    private static bool $tables = false;

    /** New code before `migrate` (or a database without the tables): as if it were off */
    private static function tables(): bool
    {
        try {
            return self::$tables = self::$tables || DB::table('contacts')->limit(1)->count() >= 0;
        } catch (QueryException) {
            return false;
        }
    }
}
