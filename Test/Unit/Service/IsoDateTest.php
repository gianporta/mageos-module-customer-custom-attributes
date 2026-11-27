<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Unit\Service;

use MageOS\CustomerCustomAttributes\Service\IsoDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsoDateTest extends TestCase
{
    public static function values(): array
    {
        return [
            'native date input' => ['2026-05-10', true],
            'leap day' => ['2028-02-29', true],
            'no such day' => ['2026-02-30', false],
            'month 13' => ['2026-13-01', false],
            'locale format' => ['10/05/26', false],
            'with time' => ['2026-05-10 00:00:00', false],
            'trailing newline' => ["2026-05-10\n", false],
            'empty' => ['', false],
            'null' => [null, false],
            'array' => [['2026-05-10'], false],
        ];
    }

    #[DataProvider('values')]
    public function testIsIsoDate(mixed $value, bool $expected): void
    {
        self::assertSame($expected, (new IsoDate())->isIsoDate($value));
    }
}
