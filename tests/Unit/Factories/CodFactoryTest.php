<?php

namespace Tests\Unit\Factories;

use Database\Factories\CodFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * QA regression #2 (2026-12-15 incident): the factory must refuse to write
 * outside a *_test database. The check is unit-tested at the seam because
 * the feature TestCase itself refuses to boot on a non-test database.
 */
class CodFactoryTest extends TestCase
{
    public function test_it_refuses_a_non_test_database_name(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/CodFactory must never write outside a \*_test database/');

        CodFactory::assertTestDatabase('hse_cod');
    }

    public function test_it_refuses_an_empty_database_name(): void
    {
        $this->expectException(RuntimeException::class);

        CodFactory::assertTestDatabase('');
    }

    public function test_it_accepts_a_test_database_name(): void
    {
        CodFactory::assertTestDatabase('hse_cod_test');

        $this->addToAssertionCount(1);
    }
}
