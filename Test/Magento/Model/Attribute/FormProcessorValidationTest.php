<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Magento\Model\Attribute;

use MageOS\CustomerCustomAttributes\Model\Attribute\EntityContext;
use MageOS\CustomerCustomAttributes\Model\Attribute\FormProcessor;
use MageOS\CustomerCustomAttributes\Model\Attribute\ReservedCodeProvider;
use MageOS\CustomerCustomAttributes\Service\AdminOnlyAccess;
use MageOS\CustomerCustomAttributes\Service\AttributeCodeValidator;
use MageOS\CustomerCustomAttributes\Service\InputTypeMap;
use MageOS\CustomerCustomAttributes\Service\SettingConflicts;
use MageOS\CustomerCustomAttributes\Service\ValidateRulesBuilder;
use Magento\Customer\Model\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Set;
use Magento\Eav\Model\Entity\Attribute\SetFactory;
use Magento\Eav\Model\Entity\Type;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Option\Collection as OptionCollection;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Option\CollectionFactory as OptionCollectionFactory;
use Magento\Framework\Filter\FilterManager;
use PHPUnit\Framework\TestCase;

/**
 * The checks of the attribute form (Save and Validate share them): a new attribute's type and code, labels, sort order, default value,
 * the setting combinations that cannot work, and the options of a dropdown.
 */
class FormProcessorValidationTest extends TestCase
{
    /** @var array<int, string[]> the stored forms the context was given to keep */
    private array $storedForms = [];

    /**
     * @param array<string, mixed> $post
     * @param array{code?: string, input?: string, forms?: string[]}|null $existing the edited attribute, null for a new one
     * @param bool $codeTaken an attribute with the posted code exists already
     * @param string[] $ownOptionIds the option ids of the edited attribute
     * @return array{data: array<string, mixed>, errors: string[]}
     */
    private function process(array $post, ?array $existing = ['code' => 'tax_code'], string $entity = 'customer', bool $codeTaken = false, array $ownOptionIds = []): array
    {
        $filter = $this->createStub(FilterManager::class);
        $filter->method('__call')->willReturnCallback(static fn (string $name, array $arguments) => strip_tags((string) ($arguments[0] ?? '')));

        $options = $this->createStub(OptionCollection::class);
        $options->method('setAttributeFilter')->willReturnSelf();
        $options->method('getAllIds')->willReturn($ownOptionIds);
        $optionFactory = $this->createStub(OptionCollectionFactory::class);
        $optionFactory->method('create')->willReturn($options);

        $found = $this->createStub(Attribute::class);
        $found->method('getId')->willReturn($codeTaken ? 3 : null);
        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturn($found);

        $set = $this->createStub(Set::class);
        $set->method('getDefaultGroupId')->willReturn(11);
        $setFactory = $this->createStub(SetFactory::class);
        $setFactory->method('create')->willReturn($set);

        $type = $this->createStub(Type::class);
        $type->method('getId')->willReturn(1);
        $type->method('getDefaultAttributeSetId')->willReturn(1);
        $context = $this->createStub(EntityContext::class);
        $context->method('getKey')->willReturn($entity);
        $context->method('getEntityType')->willReturn($type);
        $context->method('getEntityTypeCode')->willReturn($entity === 'customer' ? 'customer' : 'customer_address');
        $context->method('getMaxCodeLength')->willReturn(60);
        $this->storedForms = [];
        $context->method('resolveForms')->willReturnCallback(function (array $posted, array $stored): array {
            $this->storedForms[] = $stored;
            return $posted;
        });

        $attribute = null;
        if ($existing !== null) {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getAttributeCode')->willReturn($existing['code'] ?? 'tax_code');
            $attribute->method('getFrontendInput')->willReturn($existing['input'] ?? 'text');
            $attribute->method('getId')->willReturn(9);
            $attribute->method('getUsedInForms')->willReturn($existing['forms'] ?? ['adminhtml_customer']);
            $attribute->method('getSourceModel')->willReturn(null);
        }

        $processor = new FormProcessor(
            new InputTypeMap(),
            new ValidateRulesBuilder(),
            new AttributeCodeValidator(),
            $this->createStub(ReservedCodeProvider::class),
            $eavConfig,
            $setFactory,
            $filter,
            $optionFactory,
            new AdminOnlyAccess(),
            new SettingConflicts()
        );
        return $processor->process($context, $post + ['frontend_label' => ['Tax code']], $attribute);
    }

    public function testAValidEditHasNoErrors(): void
    {
        $result = $this->process(['sort_order' => '5', 'used_in_forms' => ['customer_account_edit']]);

        self::assertSame([], $result['errors']);
        self::assertSame(5, $result['data']['sort_order']);
        self::assertArrayNotHasKey('is_user_defined', $result['data'], 'an edit does not set the creation data');
    }

    public function testAnEditKeepsTheStoredForms(): void
    {
        $this->process([], ['forms' => ['adminhtml_customer', 'checkout_register']]);

        self::assertSame([['adminhtml_customer', 'checkout_register']], $this->storedForms, 'forms the screen does not list are kept');

        $this->process(['attribute_code' => 'new_code', 'frontend_input' => 'text'], null);
        self::assertSame([[]], $this->storedForms, 'a new attribute has none');
    }

    public function testANewAttributeIsCheckedAndGetsItsCreationData(): void
    {
        $result = $this->process(['attribute_code' => 'vat_id_extra', 'frontend_input' => 'text'], null);
        self::assertSame([], $result['errors']);
        self::assertSame(1, $result['data']['is_user_defined']);
        self::assertSame(11, $result['data']['attribute_group_id']);

        $errors = $this->process(['attribute_code' => 'vat_id_extra', 'frontend_input' => 'no_such_type'], null)['errors'];
        self::assertContains('Please select a valid input type.', $errors);

        $errors = $this->process(['attribute_code' => '1 bad code', 'frontend_input' => 'text'], null, 'customer', true)['errors'];
        self::assertCount(1, $errors, 'a malformed code: no lookup for an existing one');

        $errors = $this->process(['attribute_code' => 'vat_id_extra', 'frontend_input' => 'text'], null, 'customer', true)['errors'];
        self::assertSame(['An attribute with the code "vat_id_extra" already exists.'], $errors);
    }

    public function testTheDefaultLabelIsRequired(): void
    {
        self::assertContains('The default label is required.', $this->process(['frontend_label' => ['  ', 'Store label']])['errors']);
    }

    public function testTheSortOrderMustBeAWholeNumber(): void
    {
        foreach (['abc', '-1', '1.5'] as $sort) {
            self::assertContains('Sort order must be a whole number, zero or greater.', $this->process(['sort_order' => $sort])['errors'], $sort);
        }
        $empty = $this->process(['sort_order' => '']);
        self::assertSame([], $empty['errors']);
        self::assertSame(0, $empty['data']['sort_order']);
        self::assertSame([], $this->process(['sort_order' => null])['errors']);
        self::assertSame(['Sort order must be a whole number, zero or greater.'], $this->process(['sort_order' => ['1']])['errors'], 'not a scalar');
    }

    public function testTheDefaultValueIsTakenFromTheFieldOfTheInputType(): void
    {
        self::assertSame('Italy', $this->process(['default_value_text' => '<b>Italy</b>'])['data']['default_value'], 'tags removed');
        self::assertNull($this->process(['default_value_text' => ''])['data']['default_value']);
        self::assertNull($this->process([])['data']['default_value']);
    }

    public function testCustomerSettingsThatCannotWorkTogetherAreRefused(): void
    {
        $required = ['is_required' => '1', 'admin_only' => '1', 'used_in_forms' => ['customer_account_edit']];
        self::assertContains('An attribute the customer cannot change cannot be required in the registration or account forms.', $this->process($required)['errors']);
        self::assertSame([], $this->process($required, ['code' => 'street_extra'], 'address')['errors'], 'address attributes have no such setting');
        self::assertSame([], $this->process(['is_required' => '1', 'used_in_forms' => ['customer_account_edit']])['errors'], 'required without admin-only');

        self::assertContains(
            'Also Save to Customer Account needs the attribute in Hyvä Checkout (Show in Forms).',
            $this->process(['checkout_save_to_account' => '1', 'used_in_forms' => ['customer_account_edit']])['errors']
        );
        self::assertContains(
            'An attribute the customer cannot change is an internal value: it cannot be shown in the order email.',
            $this->process(['admin_only' => '1', 'show_in_email' => ['order']])['errors']
        );
        self::assertContains(
            'Show in Emails needs Save on Orders: the email shows the values saved on the order.',
            $this->process(['show_in_email' => ['invoice'], 'save_on_order' => '0'])['errors']
        );
        self::assertSame([], $this->process(['show_in_email' => ['invoice']])['errors'], 'Save on Orders is on when not posted');
        self::assertSame([], $this->process(['show_in_email' => ['invoice'], 'save_on_order' => '0'], ['code' => 'street_extra'], 'address')['errors'], 'customer settings only');
    }

    public function testDropdownOptionsNeedUniqueAdminLabels(): void
    {
        $select = ['code' => 'size', 'input' => 'select'];
        $ok = $this->process(['option' => ['value' => ['option_0' => ['Small'], 'option_1' => ['Large']]]], $select);
        self::assertSame([], $ok['errors']);
        self::assertSame(['value' => ['option_0' => ['Small'], 'option_1' => ['Large']]], $ok['data']['option']);

        $errors = $this->process(['option' => ['value' => ['option_0' => ['Small'], 'option_1' => [' ']]]], $select)['errors'];
        self::assertSame(['The admin value of every option is required.'], $errors, 'one message, not also "add an option"');

        self::assertSame(['Add at least one option.'], $this->process(['option' => []], $select)['errors']);
        self::assertSame(['Add at least one option.'], $this->process([
            'option' => ['value' => ['option_0' => ['Small']], 'delete' => ['option_0' => '1']],
        ], $select)['errors'], 'a deleted option does not count');
        self::assertSame([], $this->process([
            'option' => ['value' => ['option_0' => [''], 'option_1' => ['Large']], 'delete' => ['option_0' => '1']],
        ], $select)['errors'], 'a deleted option needs no label');

        self::assertSame(['The admin value of each option must be unique.'], $this->process([
            'option' => ['value' => ['option_0' => ['Small'], 'option_1' => ['Small']]],
        ], $select)['errors']);
    }

    public function testANewDropdownTakesItsNewOptions(): void
    {
        $result = $this->process(['attribute_code' => 'size', 'frontend_input' => 'select', 'option' => ['value' => ['option_0' => ['Small']]]], null);

        self::assertSame([], $result['errors']);
        self::assertSame(['value' => ['option_0' => ['Small']]], $result['data']['option']);
        self::assertSame(['The options do not belong to this attribute. Reload the page and try again.'], $this->process(
            ['attribute_code' => 'size', 'frontend_input' => 'select', 'option' => ['value' => ['12' => ['Small']]]],
            null
        )['errors'], 'a new attribute owns no option id');
    }

    public function testOnlyTheAttributesOwnOptionIdsAreAccepted(): void
    {
        $select = ['code' => 'size', 'input' => 'select'];
        $own = $this->process(['option' => ['value' => ['12' => ['Small'], 'option_0' => ['New']]]], $select, 'customer', false, ['12', '13']);
        self::assertSame([], $own['errors']);

        $foreign = $this->process(['option' => ['value' => ['99' => ['Renamed']]]], $select, 'customer', false, ['12']);
        self::assertSame(['The options do not belong to this attribute. Reload the page and try again.'], $foreign['errors']);
    }
}
