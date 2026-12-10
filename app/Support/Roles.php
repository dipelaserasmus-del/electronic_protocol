<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;

/**
 * R6a: the roles (rows of `roles`, named since 2016) and what each may do, as the users page explains them.
 * The rules themselves live where they apply (ProtocolAccess, ProtocolPolicy, Navigation, the controllers'
 * middleware); this text describes them.
 *
 * S08 (owner, 2026-12-05): a fifth role, Υπεύθυνος Πρωτοκόλλου, between Αναθέτων and Διαχειριστής: the administrator's
 * powers over protocols, no administration. The chain, fewest rights first:
 * Αναγνώστης < Συγγραφέας < Αναθέτων < Υπεύθυνος Πρωτοκόλλου < Διαχειριστής. Checks that concern protocols ask
 * writes() / assigns() / managesProtocols() below rather than listing role names, so the five agree; the
 * administration pages ask for ADMIN alone.
 */
final class Roles
{
    public const ADMIN = 'Διαχειριστής';
    /** S08: always found by this name (its id differs between installations: added by a migration) */
    public const MANAGER = 'Υπεύθυνος Πρωτοκόλλου';
    public const ASSIGNER = 'Αναθέτων';
    public const WRITER = 'Συγγραφέας';
    public const READER = 'Αναγνώστης';

    /** Most rights first */
    public const DESCRIPTIONS = [
        self::ADMIN => 'Ό,τι ο Υπεύθυνος Πρωτοκόλλου, και επιπλέον Χρήστες, Φάκελοι, Ρυθμίσεις, Αντίγραφα ασφαλείας, Εκκαθάριση, Ιστορικό ενεργειών, Παλαιά έτη, και διαγράφει οριστικά από τον Κάδο.',
        self::MANAGER => 'Ό,τι ο Αναθέτων, και επιπλέον χειρίζεται τα πρωτόκολλα όπως ο Διαχειριστής: αλλάζει κάθε πεδίο χωρίς χρονικό όριο, βλέπει τα κενά στην αρίθμηση, επαναφέρει ό,τι είναι στον Κάδο. Με τους «Ελέγχους καταχώρισης» κλειστούς επιλέγει αριθμό και ημερομηνία (π.χ. για να συμπληρώσει κενά) και διαγράφει πρωτόκολλα. Δεν έχει πρόσβαση στη Διαχείριση.',
        self::ASSIGNER => 'Ό,τι ο Συγγραφέας, και επιπλέον αναθέτει πρωτόκολλα για διεκπεραίωση ή ενημέρωση και βλέπει τις λίστες όλων των χρηστών.',
        self::WRITER => 'Καταχωρίζει πρωτόκολλα και e-mail. Διορθώνει πρωτόκολλα όπως ορίζουν οι Ρυθμίσεις. Με τον «Περιορισμό λίστας» βλέπει μόνο όσα έγραψε ή του ανατέθηκαν.',
        self::READER => 'Βλέπει πρωτόκολλα (με τον «Περιορισμό λίστας» μόνο όσα του ανατέθηκαν) και σημειώνει «Διεκπεραιώθηκε» σε όσα του ανατέθηκαν. Δεν καταχωρίζει.',
    ];

    public static function of(?User $user): ?string
    {
        return $user?->role?->role;
    }

    /** S08: the administrator's powers over protocols (number, date, delete with the checks off; gaps; the whole trash) */
    public static function managesProtocols(?User $user): bool
    {
        return in_array(self::of($user), [self::ADMIN, self::MANAGER], true);
    }

    /** Assigns for διεκπεραίωση / ενημέρωση and sees the other users' lists */
    public static function assigns(?User $user): bool
    {
        return in_array(self::of($user), [self::ADMIN, self::MANAGER, self::ASSIGNER], true);
    }

    /** Registers protocols and e-mail: every role but the reader (and a user without a known role) */
    public static function writes(?User $user): bool
    {
        return in_array(self::of($user), [self::ADMIN, self::MANAGER, self::ASSIGNER, self::WRITER], true);
    }

    public static function adminId(): int
    {
        return once(fn () => (int) Role::whereRole(self::ADMIN)->value('id'));   // asked once per row on the users page
    }

    public static function describe(?string $role): string
    {
        return self::DESCRIPTIONS[$role] ?? '';
    }
}
