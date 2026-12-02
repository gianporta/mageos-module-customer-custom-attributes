<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Magento\Plugin;

use MageOS\CustomerCustomAttributes\Model\AddressAttributeProvider;
use MageOS\CustomerCustomAttributes\Model\CustomerAttributeProvider;
use MageOS\CustomerCustomAttributes\Model\Dependency\VisibilityService;
use MageOS\CustomerCustomAttributes\Plugin\EavDataRequiredForHiddenAttribute;
use MageOS\CustomerCustomAttributes\Service\ValueNormalizer;
use Magento\Customer\Model\Customer;
use Magento\Eav\Model\Attribute\Data\AbstractData;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

/**
 * The form validation (account information, registration, address forms) of a required attribute that a rule or a group hides.
 */
class EavDataRequiredForHiddenAttributeTest extends TestCase
{
    /** what core's validator reads while the plugin lets it run: the website override first, like Eav\Model\Attribute */
    private ?int $requiredDuringValidation = null;

    /**
     * @param string[] $visible the codes the rules leave visible
     * @param array<string, int|null> $flags is_required / scope_is_required of the loaded attribute
     */
    private function subject(array $visible, array $flags, string $type = 'customer'): array
    {
        $attribute = new class ($flags, $type) extends AbstractAttribute {
            public function __construct(private array $flags, private string $type)
            {
                $this->_data = $flags;
            }

            public function getIsRequired()
            {
                return $this->getData('scope_is_required') ?? $this->getData('is_required');
            }

            public function getAttributeCode()
            {
                return 'e2e_dep';
            }

            public function getFrontendInput()
            {
                return 'text';
            }

            public function getEntityType()
            {
                return new DataObject(['entity_type_code' => $this->type]);
            }
        };
        $customer = $this->createStub(Customer::class);
        $customer->method('getData')->willReturn(['e2e_dep' => null]);
        $customer->method('getGroupId')->willReturn(1);
        $subject = $this->createStub(AbstractData::class);
        $subject->method('getAttribute')->willReturn($attribute);
        $subject->method('getExtractedData')->willReturn([]);
        $subject->method('getEntity')->willReturn($customer);

        $customerAttributes = $this->createStub(CustomerAttributeProvider::class);
        $customerAttributes->method('getUserDefined')->willReturn(['e2e_dep' => $attribute]);
        $visibility = $this->createStub(VisibilityService::class);
        $visibility->method('getVisibleCodes')->willReturn($visible);

        return [
            new EavDataRequiredForHiddenAttribute(
                $this->createStub(AddressAttributeProvider::class),
                $customerAttributes,
                $visibility,
                new ValueNormalizer()
            ),
            $subject,
            $attribute,
        ];
    }

    private function validate(EavDataRequiredForHiddenAttribute $plugin, AbstractData $subject, mixed $value): mixed
    {
        return $plugin->aroundValidateValue($subject, function () use ($subject) {
            $this->requiredDuringValidation = (int) $subject->getAttribute()->getIsRequired();
            return true;
        }, $value);
    }

    public function testAHiddenEmptyAttributeIsNotRequiredWhileValidating(): void
    {
        [$plugin, $subject, $attribute] = $this->subject([], ['is_required' => 1]);

        $this->assertTrue($this->validate($plugin, $subject, false));

        $this->assertSame(0, $this->requiredDuringValidation);
        $this->assertEquals(1, $attribute->getIsRequired(), 'put back afterwards');
    }

    public function testAWebsiteOverrideThatMakesItRequiredIsSwitchedOffToo(): void
    {
        // optional on the attribute, "Required: Yes" for the website: getIsRequired() answers with the override
        [$plugin, $subject, $attribute] = $this->subject([], ['is_required' => 0, 'scope_is_required' => 1]);

        $this->validate($plugin, $subject, false);

        $this->assertSame(0, $this->requiredDuringValidation, 'the override did not stay required');
        $this->assertSame(1, $attribute->getData('scope_is_required'), 'the override is put back');
        $this->assertSame(0, $attribute->getData('is_required'));
    }

    public function testTheFlagsAreRestoredWhenTheValidationThrows(): void
    {
        [$plugin, $subject, $attribute] = $this->subject([], ['is_required' => 1, 'scope_is_required' => 1]);

        try {
            $plugin->aroundValidateValue($subject, static function () {
                throw new \RuntimeException('validation failed');
            }, false);
            $this->fail('the exception passes through');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, $attribute->getData('is_required'));
        $this->assertSame(1, $attribute->getData('scope_is_required'));
    }

    public function testAVisibleEmptyRequiredAttributeStaysRequired(): void
    {
        [$plugin, $subject] = $this->subject(['e2e_dep'], ['is_required' => 0, 'scope_is_required' => 1]);

        $this->validate($plugin, $subject, false);

        $this->assertSame(1, $this->requiredDuringValidation);
    }

    public function testAnAttributeWithAValueIsLeftAlone(): void
    {
        [$plugin, $subject] = $this->subject([], ['is_required' => 1]);

        $this->validate($plugin, $subject, 'IT123');

        $this->assertSame(1, $this->requiredDuringValidation);
    }

    public function testAnEntityOfAnotherTypeIsLeftAlone(): void
    {
        [$plugin, $subject] = $this->subject([], ['is_required' => 1], 'catalog_product');

        $this->validate($plugin, $subject, false);

        $this->assertSame(1, $this->requiredDuringValidation);
    }
}
