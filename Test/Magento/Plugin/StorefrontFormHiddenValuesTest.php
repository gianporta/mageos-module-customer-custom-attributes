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
use MageOS\CustomerCustomAttributes\Plugin\StorefrontFormHiddenValues;
use MageOS\CustomerCustomAttributes\Service\ValueNormalizer;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Api\AttributeInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;

class StorefrontFormHiddenValuesTest extends TestCase
{
    /** @var list<int|null> the customer groups the visibility was asked for */
    private array $groups = [];

    /**
     * @param array<string, AbstractAttribute>|null $customerAttributeList the customer attributes (null: the same two as the address)
     */
    private function plugin(string $action, array $posted, string $method = 'POST', ?array $customerAttributeList = null): StorefrontFormHiddenValues
    {
        $request = $this->createStub(Http::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('getPostValue')->willReturn($posted);

        $attribute = function (string $input): AbstractAttribute {
            $stub = $this->createStub(AbstractAttribute::class);
            $stub->method('getFrontendInput')->willReturn($input);
            return $stub;
        };
        $attributes = ['e2e_parent' => $attribute('select'), 'e2e_dep' => $attribute('text')];
        $addressAttributes = $this->createStub(AddressAttributeProvider::class);
        $addressAttributes->method('getUserDefined')->willReturn($attributes);
        $customerAttributes = $this->createStub(CustomerAttributeProvider::class);
        $customerAttributes->method('getUserDefined')->willReturn($customerAttributeList ?? $attributes);
        // the dependent is hidden for the values being saved
        $visibility = $this->createStub(VisibilityService::class);
        $this->groups = [];
        $visibility->method('getVisibleCodes')->willReturnCallback(function ($entity, $codes, $values, $groupId): array {
            $this->groups[] = $groupId;
            return ['e2e_parent'];
        });
        $session = $this->createStub(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getCustomerGroupId')->willReturn(1);

        return new StorefrontFormHiddenValues($request, $customerAttributes, $addressAttributes, $visibility, new ValueNormalizer(), $session, $this->createStub(ScopeConfigInterface::class));
    }

    private function value(string|false|null $value): ?AttributeInterface
    {
        if ($value === null) {
            return null;
        }
        $stub = $this->createStub(AttributeInterface::class);
        $stub->method('getValue')->willReturn($value);
        return $stub;
    }

    public function testAPostedValueOfAHiddenAddressFieldGetsTheStoredValueBack(): void
    {
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn(7);
        $address->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value(['e2e_parent' => '2', 'e2e_dep' => 'posted anyway'][$code] ?? null));
        $address->expects(self::once())->method('setCustomAttribute')->with('e2e_dep', 'stored before');
        $stored = $this->createStub(AddressInterface::class);
        $stored->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value($code === 'e2e_dep' ? 'stored before' : null));
        $repository = $this->createStub(AddressRepositoryInterface::class);
        $repository->method('getById')->willReturn($stored);

        $this->plugin('customer_address_formPost', ['e2e_parent' => '2', 'e2e_dep' => 'posted anyway'])->beforeSave($repository, $address);
    }

    public function testAHiddenFieldThatWasNotPostedIsLeftAlone(): void
    {
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn(7);
        $address->method('getCustomAttribute')->willReturn(null);
        $address->expects(self::never())->method('setCustomAttribute');
        $this->plugin('customer_address_formPost', ['e2e_parent' => '2'])->beforeSave($this->createStub(AddressRepositoryInterface::class), $address);
    }

    public function testANotPostedHiddenFieldThatCoreSetToFalseGetsTheStoredValueBack(): void
    {
        // core's compactData() puts false into a form field that was not sent; for a dropdown it would be saved as 0
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn(7);
        $address->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value(['e2e_parent' => '2', 'e2e_dep' => false][$code] ?? null));
        $address->expects(self::once())->method('setCustomAttribute')->with('e2e_dep', 'stored before');
        $stored = $this->createStub(AddressInterface::class);
        $stored->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value($code === 'e2e_dep' ? 'stored before' : null));
        $repository = $this->createStub(AddressRepositoryInterface::class);
        $repository->method('getById')->willReturn($stored);

        $this->plugin('customer_address_formPost', ['e2e_parent' => '2'])->beforeSave($repository, $address);
    }

    public function testANotPostedHiddenFieldOfANewAddressIsEmptiedInsteadOfFalse(): void
    {
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn(null);
        $address->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value(['e2e_parent' => '2', 'e2e_dep' => false][$code] ?? null));
        $address->expects(self::once())->method('setCustomAttribute')->with('e2e_dep', null);

        $this->plugin('customer_address_formPost', ['e2e_parent' => '2'])->beforeSave($this->createStub(AddressRepositoryInterface::class), $address);
    }

    public function testOtherSavesAreNotTouched(): void
    {
        $address = $this->createMock(AddressInterface::class);
        $address->expects(self::never())->method('setCustomAttribute');
        $this->plugin('checkout_index_index', ['e2e_dep' => 'x'])->beforeSave($this->createStub(AddressRepositoryInterface::class), $address);
    }

    public function testANewCustomerHasNothingStored(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(null);
        $customer->method('getGroupId')->willReturn(1);
        $customer->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value($code === 'e2e_dep' ? 'posted anyway' : null));
        $customer->expects(self::once())->method('setCustomAttribute')->with('e2e_dep', null);
        $result = $this->plugin('customer_account_createpost', ['e2e_dep' => 'posted anyway'])
            ->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer, 'hash');
        self::assertSame([$customer, 'hash'], $result, 'the password hash is passed on');
    }

    /** a customer whose hidden field core set to false (not posted): the case the plugin repairs */
    private function customerWithHiddenFalse(?int $groupId = 3): CustomerInterface
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(null);
        $customer->method('getGroupId')->willReturn($groupId);
        $customer->method('getCustomAttribute')->willReturnCallback(fn (string $code) => $this->value(['e2e_parent' => '2', 'e2e_dep' => false][$code] ?? null));
        return $customer;
    }

    public function testTheAccountFormUsesTheCustomersGroup(): void
    {
        $customer = $this->customerWithHiddenFalse(3);
        $customer->expects(self::once())->method('setCustomAttribute')->with('e2e_dep', null);

        $this->plugin('customer_account_editPost', ['e2e_parent' => '2'])->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer);
        self::assertSame([3], $this->groups, 'the rules are checked for the customer group of the saved customer');
    }

    public function testTheAccountFormReadsTheCustomerAttributesNotTheAddressOnes(): void
    {
        $customer = $this->customerWithHiddenFalse();
        $customer->expects(self::never())->method('setCustomAttribute');

        // no customer attribute: nothing to restore, although the address attributes have a hidden one
        $this->plugin('customer_account_editPost', ['e2e_parent' => '2'], 'POST', [])->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer);
    }

    public function testACustomerSavedDuringTheAddressFormPostIsNotTouched(): void
    {
        $customer = $this->customerWithHiddenFalse();
        $customer->expects(self::never())->method('setCustomAttribute');

        $this->plugin('customer_address_formPost', ['e2e_parent' => '2'])->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer);
    }

    public function testAnEmptyPostOrAGetRequestIsNotAFormSave(): void
    {
        $customer = $this->customerWithHiddenFalse();
        $customer->expects(self::never())->method('setCustomAttribute');

        $this->plugin('customer_account_editPost', [])->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer);
        $this->plugin('customer_account_editPost', ['e2e_parent' => '2'], 'GET')->beforeSave($this->createStub(CustomerRepositoryInterface::class), $customer);
    }
}
