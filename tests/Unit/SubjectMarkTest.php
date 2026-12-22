<?php

namespace Tests\Unit;

use App\Support\Mail\SubjectMark;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** R5zv: the marks in front of a subject, in the inbox's list */
class SubjectMarkTest extends TestCase
{
    /** @return list<array{0: string, 1: ?string, 2: string}> */
    public static function subjects(): array
    {
        return [
            ['Fwd: Αίτηση άδειας', 'forward', 'Αίτηση άδειας'], ['FW: Fwd: RE: Αίτηση', 'forward', 'Αίτηση'], ['ΠΡΘ: Εγκύκλιος', 'forward', 'Εγκύκλιος'],
            ['Re[2]: Αίτηση', 'reply', 'Αίτηση'], ['ΑΠ: ΠΡΘ: Εγκύκλιος', 'reply', 'Εγκύκλιος'], ['απ:Εγκύκλιος', 'reply', 'Εγκύκλιος'],
            ['Αίτηση Fwd: άδειας', null, 'Αίτηση Fwd: άδειας'], ['Απόφαση: μετάθεση', null, 'Απόφαση: μετάθεση'], ['Refund: 5', null, 'Refund: 5'],
            ['Fwd:', null, 'Fwd:'], ['', null, ''],
        ];
    }

    #[DataProvider('subjects')]
    public function test_the_marks_are_taken_off_the_front_only(string $subject, ?string $mark, string $rest): void
    {
        $this->assertSame(['mark' => $mark, 'subject' => $rest], SubjectMark::split($subject));
    }
}
