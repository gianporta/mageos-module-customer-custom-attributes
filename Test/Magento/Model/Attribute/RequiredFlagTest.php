<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Magento\Model\Attribute;

use MageOS\CustomerCustomAttributes\Model\Attribute\RequiredFlag;
use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RequiredFlagTest extends TestCase
{
    /** Eav\Model\Attribute::getIsRequired() reads the website's override before the attribute's own flag */
    private function attribute(array $data): DataObject
    {
        return new class ($data) extends DataObject {
            public function getIsRequired()
            {
                return $this->getData('scope_is_required') ?? $this->getData('is_required');
            }
        };
    }

    public function testRelaxSwitchesBothFlagsOff(): void
    {
        $attribute = $this->attribute(['is_required' => 0, 'scope_is_required' => 1]);

        RequiredFlag::relax($attribute);

        $this->assertEquals(0, $attribute->getIsRequired(), 'the website override no longer makes it required');
        $this->assertEquals(0, $attribute->getData('is_required'));
        $this->assertEquals(0, $attribute->getData('scope_is_required'));
    }

    public function testRelaxLeavesAFlagThatIsNotThereAlone(): void
    {
        $attribute = $this->attribute(['is_required' => 1]);

        $saved = RequiredFlag::relax($attribute);

        $this->assertEquals(0, $attribute->getIsRequired());
        $this->assertFalse($attribute->hasData('scope_is_required') && $attribute->getData('scope_is_required') !== null, 'no override is invented');
        $this->assertSame(['is_required' => 1, 'scope_is_required' => null], $saved);
    }

    #[DataProvider('flagCombinations')]
    public function testRestoreBringsBackExactlyWhatWasThere(array $data): void
    {
        $attribute = $this->attribute($data);

        RequiredFlag::restore($attribute, RequiredFlag::relax($attribute));

        foreach (['is_required', 'scope_is_required'] as $key) {
            $this->assertSame($data[$key] ?? null, $attribute->getData($key), $key);
        }
        $this->assertSame($data['scope_is_required'] ?? $data['is_required'] ?? null, $attribute->getIsRequired());
    }

    public static function flagCombinations(): array
    {
        return [
            'required, no override' => [['is_required' => '1']],
            'optional, website says required' => [['is_required' => '0', 'scope_is_required' => '1']],
            'required, website says optional' => [['is_required' => '1', 'scope_is_required' => '0']],
            'both required' => [['is_required' => '1', 'scope_is_required' => '1']],
            'no flags' => [[]],
        ];
    }
}
