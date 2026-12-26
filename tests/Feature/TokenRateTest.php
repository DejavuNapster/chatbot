<?php

namespace Tests\Feature;

use App\Chat\TokenRate;
use Tests\TestCase;

class TokenRateTest extends TestCase
{
    public function test_tanpa_laporan_dipakai_laju_yang_biasa(): void
    {
        $this->assertSame(1_000, TokenRate::from(collect(), 1 / 3)->estimate(3_000));
    }

    public function test_muatan_tetap_tidak_ikut_dikalikan(): void
    {
        $rate = TokenRate::from(collect([['characters' => 6_600, 'tokens' => 4_300]]), 1 / 3);

        $this->assertSame(4_300, $rate->estimate(6_600));
        // Tambahan 30.000 huruf berarti sekitar 10.000 token, bukan 19.500.
        $this->assertSame(14_300, $rate->estimate(36_600));
    }

    public function test_laju_dihitung_dari_laporan_yang_panjangnya_berbeda_jauh(): void
    {
        $rate = TokenRate::from(collect([['characters' => 26_000, 'tokens' => 9_000], ['characters' => 6_000, 'tokens' => 4_000]]), 1 / 3);

        $this->assertSame(0.25, $rate->perCharacter);
        $this->assertSame(11_500, $rate->estimate(36_000));
    }

    public function test_perkiraan_tidak_pernah_nol(): void
    {
        $rate = TokenRate::from(collect([['characters' => 30_000, 'tokens' => 3_000]]), 1 / 3);

        $this->assertGreaterThan(0, $rate->estimate(100));
    }
}
