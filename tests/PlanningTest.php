<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Kintai\Bundles\PlanningCheck\Planning;

/** Jour visé selon le fuseau du magasin et lecture des shifts (lecture seule). */
final class PlanningTest extends TestCase
{
    public function test_le_jour_vise_est_le_lendemain_local_du_magasin(): void
    {
        // 2027-03-10 20:00 UTC : déjà le 11 à Tokyo (05:00), encore le 10 à New York (15:00).
        $instant = CarbonImmutable::parse('2027-03-10 20:00:00', 'UTC');

        $this->assertSame('2027-03-12', Planning::jourCible('Asia/Tokyo', $instant));
        $this->assertSame('2027-03-11', Planning::jourCible('America/New_York', $instant));
        $this->assertSame('2027-03-11', Planning::jourCible('UTC', $instant));
    }

    public function test_lecture_des_shifts_du_jour_local_du_magasin_seulement(): void
    {
        $this->magasin(10, 'Asia/Tokyo');
        $this->magasin(11, 'Asia/Tokyo');
        $this->utilisateur(1, 'Alice');
        $this->utilisateur(2, 'Bob');
        DB::table('shift_types')->insert(['id' => 5, 'nom' => 'Matin']);

        // 09:00 à 17:00 locales à Tokyo = 00:00 à 08:00 UTC.
        $this->shift(1, 10, 2, '2027-03-11', '2027-03-11 00:00', '2027-03-11 08:00', 5);
        $this->shift(2, 10, 1, '2027-03-11', '2027-03-10 23:00', '2027-03-11 03:00');
        $this->shift(3, 10, 1, '2027-03-12', '2027-03-12 00:00', '2027-03-12 08:00');
        $this->shift(4, 11, 1, '2027-03-11', '2027-03-11 00:00', '2027-03-11 08:00');
        $this->shift(5, 10, 1, '2027-03-11', '2027-03-11 00:00', '2027-03-11 08:00', null, '2027-03-10 10:00:00');

        $shifts = Planning::shifts(10, '2027-03-11', 'Asia/Tokyo');

        $this->assertSame([2, 1], array_column($shifts, 'id'), 'trié par début, ni autre jour, ni autre magasin, ni supprimé');
        $this->assertSame('08:00', $shifts[0]['debut']);
        $this->assertSame('12:00', $shifts[0]['fin']);
        $this->assertSame('Alice', $shifts[0]['employe']);
        $this->assertNull($shifts[0]['type']);
        $this->assertSame(['09:00', '17:00', 'Matin', 'Bob'], [$shifts[1]['debut'], $shifts[1]['fin'], $shifts[1]['type'], $shifts[1]['employe']]);
        $this->assertFalse($shifts[1]['fin_lendemain']);
    }

    public function test_un_shift_de_nuit_finit_le_lendemain(): void
    {
        $this->magasin(10, 'Europe/Paris');
        $this->utilisateur(1, 'Alice');
        $this->shift(1, 10, 1, '2027-03-11', '2027-03-11 21:00', '2027-03-12 05:00');

        $shift = Planning::shifts(10, '2027-03-11', 'Europe/Paris')[0];

        $this->assertSame(['22:00', '06:00', true], [$shift['debut'], $shift['fin'], $shift['fin_lendemain']]);
    }

    public function test_l_empreinte_change_avec_le_planning_et_ignore_l_ordre(): void
    {
        $this->magasin(10);
        $this->utilisateur(1, 'Alice');
        $this->shift(1, 10, 1, '2027-03-11', '2027-03-11 08:00', '2027-03-11 12:00');
        $avant = Planning::empreinte(Planning::shifts(10, '2027-03-11', 'Europe/Paris'));

        $this->assertSame($avant, Planning::empreinte(Planning::shifts(10, '2027-03-11', 'Europe/Paris')));
        $this->assertSame(Planning::empreinte([]), Planning::empreinte([]));

        DB::table('shifts')->where('id', 1)->update(['fin_utc' => '2027-03-11 13:00:00']);

        $this->assertNotSame($avant, Planning::empreinte(Planning::shifts(10, '2027-03-11', 'Europe/Paris')));
    }
}
