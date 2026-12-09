<?php

namespace Tests\Unit\Services;

use App\Services\CodNumberGenerator;
use App\Services\DashboardMetrics;
use PHPUnit\Framework\TestCase;

class CodNumberGeneratorTest extends TestCase
{
    public function test_default_pattern_pads_the_sequence_to_four_digits(): void
    {
        $generator = new CodNumberGenerator;

        $this->assertSame('COD-2026-0001', $generator->format('COD-{YYYY}-{SEQ:4}', 2026, 1));
        $this->assertSame('COD-2026-12345', $generator->format('COD-{YYYY}-{SEQ:4}', 2026, 12345));
    }

    public function test_custom_pattern_width_and_position(): void
    {
        $generator = new CodNumberGenerator;

        $this->assertSame('000042/HSE/2027', $generator->format('{SEQ:6}/HSE/{YYYY}', 2027, 42));
    }

    public function test_advancement_formula(): void
    {
        $metrics = new DashboardMetrics;

        $this->assertNull($metrics->advancement(0, 0, 0));
        $this->assertSame(0.0, $metrics->advancement(4, 0, 0));
        $this->assertSame(75.0, $metrics->advancement(4, 2, 1));
        $this->assertSame(33.3, $metrics->advancement(3, 1, 0));
        $this->assertSame(100.0, $metrics->advancement(2, 1, 1));
    }
}
