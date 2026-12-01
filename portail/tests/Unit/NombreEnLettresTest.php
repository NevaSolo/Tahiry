<?php

namespace Tests\Unit;

use App\Support\NombreEnLettres;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NombreEnLettresTest extends TestCase
{
    public static function cas(): array
    {
        return [
            [0, 'zéro'],
            [1, 'un'],
            [16, 'seize'],
            [17, 'dix-sept'],
            [21, 'vingt et un'],
            [22, 'vingt-deux'],
            [71, 'soixante et onze'],
            [77, 'soixante-dix-sept'],
            [80, 'quatre-vingts'],
            [81, 'quatre-vingt-un'],
            [91, 'quatre-vingt-onze'],
            [99, 'quatre-vingt-dix-neuf'],
            [100, 'cent'],
            [101, 'cent un'],
            [200, 'deux cents'],
            [201, 'deux cent un'],
            [280, 'deux cent quatre-vingts'],
            [1000, 'mille'],
            [1001, 'mille un'],
            [2000, 'deux mille'],
            [80000, 'quatre-vingt mille'],
            [200000, 'deux cent mille'],
            [360000, 'trois cent soixante mille'],
            [1000000, 'un million'],
            [1672258, 'un million six cent soixante-douze mille deux cent cinquante-huit'],
            [2160000, 'deux millions cent soixante mille'],
            [21600000, 'vingt et un millions six cent mille'],
            [280000000, 'deux cent quatre-vingts millions'],
            [200000000, 'deux cents millions'],
            [200200000, 'deux cents millions deux cent mille'],
            [1000000000, 'un milliard'],
        ];
    }

    #[DataProvider('cas')]
    public function test_conversion(int $nombre, string $attendu): void
    {
        $this->assertSame($attendu, NombreEnLettres::convertir($nombre));
    }
}
