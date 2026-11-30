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
use MageOS\CustomerCustomAttributes\Plugin\EavBackendRequiredForHiddenAttribute;
use MageOS\CustomerCustomAttributes\Service\ValueNormalizer;
use Magento\Customer\Model\Customer;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Validator\Attribute\Backend;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class EavBackendRequiredForHiddenAttributeTest extends TestCase
{
    private DataObject $resourceAttribute;

    /**
     * @param string[] $visible the codes the rules leave visible
     */
    private function plugin(array $visible): EavBackendRequiredForHiddenAttribute
    {
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getFrontendInput')->willReturn('text');
        $customerAttributes = $this->createStub(CustomerAttributeProvider::class);
        $customerAttributes->method('getUserDefined')->willReturn(['e2e_dep' => $attribute]);
        $visibility = $this->createStub(VisibilityService::class);
        $visibility->method('getVisibleCodes')->willReturn($visible);

        return new EavBackendRequiredForHiddenAttribute(
            $customerAttributes,
            $this->createStub(AddressAttributeProvider::class),
            $visibility,
            new ValueNormalizer()
        );
    }

    private function customer(?string $value, array $flags = ['is_required' => 1]): Customer
    {
        // the attribute object core's validator reads; Eav\Model\Attribute reads scope_is_required (the website's
        // override) before is_required
        $this->resourceAttribute = new class ($flags) extends DataObject {
            public function getIsRequired()
            {
                return $this->getData('scope_is_required') ?? $this->getData('is_required');
            }
        };
        $resource = $this->createStub(CustomerResource::class);
        $resource->method('getAttribute')->willReturn($this->resourceAttribute);
        $customer = $this->createStub(Customer::class);
        $customer->method('getResource')->willReturn($resource);
        $customer->method('getData')->willReturnCallback(fn ($key = '') => match ($key) {
            'e2e_dep' => $value,
            'group_id' => '1',
            default => null,
        });
        return $customer;
    }

    public function testAHiddenEmptyRequiredAttributeIsNotRequiredWhileValidating(): void
    {
        $customer = $this->customer(null);
        $requiredDuringValidation = null;
        $result = $this->plugin([])->aroundIsValid(
            $this->createStub(Backend::class),
            function () use (&$requiredDuringValidation) {
                $requiredDuringValidation = $this->resourceAttribute->getIsRequired();
                return true;
            },
            $customer
        );

        self::assertTrue($result);
        self::assertSame(0, $requiredDuringValidation);
        self::assertSame(1, $this->resourceAttribute->getIsRequired(), 'restored afterwards');
    }

    public function testAWebsiteOverrideIsRelaxedAndBothFlagsComeBackAsTheyWere(): void
    {
        // optional by default, required on this website
        $customer = $this->customer(null, ['is_required' => 0, 'scope_is_required' => 1]);
        $requiredDuringValidation = null;
        $this->plugin([])->aroundIsValid(
            $this->createStub(Backend::class),
            function () use (&$requiredDuringValidation) {
                $requiredDuringValidation = (bool) $this->resourceAttribute->getIsRequired();
                return true;
            },
            $customer
        );

        self::assertFalse($requiredDuringValidation);
        self::assertSame(0, $this->resourceAttribute->getData('is_required'));
        self::assertSame(1, $this->resourceAttribute->getData('scope_is_required'));
    }

    public function testAVisibleAttributeStaysRequired(): void
    {
        $customer = $this->customer(null);
        $requiredDuringValidation = null;
        $this->plugin(['e2e_dep'])->aroundIsValid(
            $this->createStub(Backend::class),
            function () use (&$requiredDuringValidation) {
                $requiredDuringValidation = $this->resourceAttribute->getIsRequired();
                return false;
            },
            $customer
        );

        self::assertSame(1, $requiredDuringValidation);
    }

    public function testAHiddenAttributeWithAValueIsLeftToCore(): void
    {
        $customer = $this->customer('kept');
        $requiredDuringValidation = null;
        $this->plugin([])->aroundIsValid(
            $this->createStub(Backend::class),
            function () use (&$requiredDuringValidation) {
                $requiredDuringValidation = $this->resourceAttribute->getIsRequired();
                return true;
            },
            $customer
        );

        self::assertSame(1, $requiredDuringValidation);
    }

    public function testRestoredWhenCoreThrows(): void
    {
        $customer = $this->customer(null);
        try {
            $this->plugin([])->aroundIsValid(
                $this->createStub(Backend::class),
                fn () => throw new \RuntimeException('core failed'),
                $customer
            );
            self::fail('the exception is passed on');
        } catch (\RuntimeException) {
            self::assertSame(1, $this->resourceAttribute->getIsRequired());
        }
    }

    public function testOtherEntitiesAreNotTouched(): void
    {
        $called = false;
        $this->plugin([])->aroundIsValid($this->createStub(Backend::class), function () use (&$called) {
            $called = true;
            return true;
        }, new DataObject());
        self::assertTrue($called);
    }
}
