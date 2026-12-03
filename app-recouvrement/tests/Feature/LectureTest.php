<?php

namespace Tests\Feature;

use App\Support\Lecture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Lecture des montants et dates tels qu'ils arrivent des fichiers des banques et des formulaires. */
class LectureTest extends TestCase
{
    public static function montants(): array
    {
        return [
            ['1250000', 1250000], ['1 250 000', 1250000], ["1\u{202F}250\u{00A0}000", 1250000], ['1 250 000 Ar', 1250000],
            ['1.250.000', 1250000], ['1,250,000', 1250000], ['1250000,00', 1250000], ['1250000.50', 1250001],
            ['1 250 000,4', 1250000], ['1.250.000,75', 1250001], ['1,250,000.25', 1250000], ['1.250', 1250],
            ['250000 MGA', 250000], ['0', 0], ['', null], ['-', null], [null, null],
            ['-5000', false], ['abc', false], ['12a', false],
        ];
    }

    #[DataProvider('montants')]
    public function test_montants(?string $saisie, int|false|null $attendu): void
    {
        $this->assertSame($attendu, Lecture::montant($saisie));
    }

    public static function dates(): array
    {
        return [
            ['15/09/2026', '2026-09-15'], ['15-09-2026', '2026-09-15'], ['15.09.26', '2026-09-15'], ['5/9/2026', '2026-09-05'],
            ['2026-09-15', '2026-09-15'], ['2026-09-15 00:00:00', '2026-09-15'], ['15/09/2026 08:30', '2026-09-15'],
            ['46280', '2026-09-15'], ['46280.5', '2026-09-15'], ['', null],
            ['31/02/2026', false], ['2026/15/09', false], ['hier', false], ['123', false],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates(string $saisie, string|false|null $attendu): void
    {
        $date = Lecture::date($saisie);
        $this->assertSame($attendu, $date ? $date->toDateString() : $date);
    }

    public function test_cle_de_comparaison(): void
    {
        $this->assertSame('ndepret', Lecture::cle(' N° de prêt '));
        $this->assertSame(Lecture::cle('Siège'), Lecture::cle('SIEGE'));
        $this->assertSame('agenceantsirabe', Lecture::cle('Agence Antsirabe'));
    }
}
