<?php

namespace App\Tests\Unit\Service;

use App\Service\StringService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StringServiceTest extends TestCase
{
    private StringService $stringService;

    protected function setUp(): void
    {
        $this->stringService = new StringService();
    }

    public function testGenerateRandomSlugDefaultLength(): void
    {
        $result = $this->stringService->generateRandomSlug();
        $this->assertSame(12, strlen($result));
    }

    #[DataProvider('lengthDataProvider')]
    public function testGenerateRandomSlugCustomLength(int $length): void
    {
        $result = $this->stringService->generateRandomSlug($length);
        $this->assertSame($length, strlen($result));

        if ($length > 0) {
            $this->assertMatchesRegularExpression('/^[0123456789abcdefghijklmnopqrstuvwxyz\-]*$/', $result);
        }
    }

    public function testGeneratedValuesDoNotDependOnMtRandSeed(): void
    {
        mt_srand(42);
        $first = $this->stringService->generateRandomSlug(64);
        mt_srand(42);
        $second = $this->stringService->generateRandomSlug(64);
        mt_srand();

        $this->assertNotSame($first, $second);
    }

    public static function lengthDataProvider(): \Generator
    {
        yield 'length 0' => [0];
        yield 'length 1' => [1];
        yield 'length 8' => [8];
        yield 'length 24' => [24];
    }
}
