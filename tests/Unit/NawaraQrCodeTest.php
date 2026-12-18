<?php

namespace Tests\Unit;

use App\Support\NawaraQrCode;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class NawaraQrCodeTest extends TestCase
{
    public function test_short_verification_url_generates_a_version_five_matrix(): void
    {
        $matrix = NawaraQrCode::matrix('https://nawara.example/v/' . str_repeat('a', 64));

        $this->assertCount(37, $matrix);

        foreach ($matrix as $row) {
            $this->assertCount(37, $row);
            $this->assertContainsOnlyBool($row);
        }
    }

    public function test_longer_verification_url_generates_a_version_six_matrix(): void
    {
        $matrix = NawaraQrCode::matrix('https://nawara.example/v/' . str_repeat('b', 100));

        $this->assertCount(41, $matrix);

        foreach ($matrix as $row) {
            $this->assertCount(41, $row);
            $this->assertContainsOnlyBool($row);
        }
    }

    public function test_version_five_and_six_include_all_three_alignment_patterns(): void
    {
        foreach ([
            [NawaraQrCode::matrix('https://nawara.example/v/' . str_repeat('a', 64)), 30],
            [NawaraQrCode::matrix('https://nawara.example/v/' . str_repeat('b', 100)), 34],
        ] as [$matrix, $alignment]) {
            foreach ([[6, $alignment], [$alignment, 6], [$alignment, $alignment]] as [$centerX, $centerY]) {
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $expected = max(abs($dx), abs($dy)) !== 1;
                        $this->assertSame($expected, $matrix[$centerY + $dy][$centerX + $dx]);
                    }
                }
            }
        }
    }

    public function test_verification_url_beyond_supported_capacity_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NawaraQrCode::matrix(str_repeat('x', 135));
    }

    public function test_qr_matrix_is_deterministic_for_the_same_verification_url(): void
    {
        $url = 'https://nawara.example/v/' . str_repeat('c', 64);

        $this->assertSame(NawaraQrCode::matrix($url), NawaraQrCode::matrix($url));
    }
}
