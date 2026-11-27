<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Unit\Service;

use MageOS\CustomerCustomAttributes\Service\LumaCheckoutFieldBuilder;
use PHPUnit\Framework\TestCase;

class LumaCheckoutFieldBuilderTest extends TestCase
{
    private const OPTIONS = [['value' => '11', 'label' => 'North'], ['value' => '12', 'label' => 'South']];

    private function field(string $code, string $input, array $extra = []): array
    {
        return $extra + [
            'code' => $code,
            'label' => 'Label ' . $code,
            'input' => $input,
            'required' => false,
            'display' => '',
            'options' => [],
            'value' => '',
            'attributes' => [],
        ];
    }

    private function build(array $fields, string $scope = 'shippingAddress'): array
    {
        return (new LumaCheckoutFieldBuilder())->build($fields, $scope, 'Nessuno', 'Seleziona');
    }

    public function testTextFieldInTheCustomAttributesScope(): void
    {
        $result = $this->build([$this->field('floor', 'text', ['value' => 'default'])]);

        self::assertSame(['floor'], array_keys($result));
        $field = $result['floor'];
        self::assertSame('Magento_Ui/js/form/element/abstract', $field['component']);
        self::assertSame('ui/form/element/input', $field['config']['elementTmpl']);
        self::assertSame('ui/form/field', $field['config']['template']);
        self::assertSame('shippingAddress.custom_attributes', $field['config']['customScope']);
        self::assertSame('shippingAddress.custom_attributes.floor', $field['dataScope']);
        self::assertSame('checkoutProvider', $field['provider']);
        self::assertSame('Label floor', $field['label']);
        self::assertSame('default', $field['value']);
        self::assertSame('floor', $field['mageosCcaCode']);
        self::assertTrue($field['visible']);
        self::assertSame([], $field['validation']);
    }

    public function testBillingScopeAndSortOrderFollowTheFieldOrder(): void
    {
        $result = $this->build([$this->field('a', 'text'), $this->field('b', 'textarea')], 'billingAddresscheckmo');

        self::assertSame('billingAddresscheckmo.custom_attributes.b', $result['b']['dataScope']);
        self::assertSame(LumaCheckoutFieldBuilder::FIRST_SORT_ORDER, $result['a']['sortOrder']);
        self::assertSame(LumaCheckoutFieldBuilder::FIRST_SORT_ORDER + 1, $result['b']['sortOrder']);
        self::assertSame('Magento_Ui/js/form/element/textarea', $result['b']['component']);
    }

    public function testValidationFromTheNativeAttributes(): void
    {
        $result = $this->build([
            $this->field('mail', 'text', ['required' => true, 'attributes' => ['required' => true, 'type' => 'email', 'minlength' => 3, 'maxlength' => 40]]),
            $this->field('site', 'text', ['attributes' => ['type' => 'url']]),
            $this->field('num', 'text', ['attributes' => ['type' => 'text', 'pattern' => '[0-9]+', 'title' => 'Only numbers']]),
        ]);

        self::assertSame(
            ['required-entry' => true, 'validate-email' => true, 'min_text_length' => 3, 'max_text_length' => 40],
            $result['mail']['validation']
        );
        self::assertSame(['validate-url' => true], $result['site']['validation']);
        // anchored like the native pattern attribute
        self::assertSame(['pattern' => '^(?:[0-9]+)$'], $result['num']['validation']);
    }

    public function testDropdownAndYesNoWithCaption(): void
    {
        $result = $this->build([
            $this->field('sel', 'select', ['options' => self::OPTIONS, 'value' => '12']),
            $this->field('yn', 'boolean', ['options' => [['value' => '1', 'label' => 'Yes'], ['value' => '0', 'label' => 'No']]]),
        ]);

        self::assertSame('Magento_Ui/js/form/element/select', $result['sel']['component']);
        self::assertSame(self::OPTIONS, $result['sel']['options']);
        self::assertSame('Seleziona', $result['sel']['caption']);
        self::assertSame('12', $result['sel']['value']);
        self::assertSame('Magento_Ui/js/form/element/select', $result['yn']['component']);
        self::assertSame('1', $result['yn']['options'][0]['value']);
    }

    public function testMultiselectValueIsAList(): void
    {
        $result = $this->build([$this->field('multi', 'multiselect', ['options' => self::OPTIONS, 'value' => ['11', '12']])]);

        self::assertSame('Magento_Ui/js/form/element/multiselect', $result['multi']['component']);
        self::assertSame(['11', '12'], $result['multi']['value']);
        self::assertArrayNotHasKey('caption', $result['multi']);
        self::assertSame(['value' => 'setDifferedFromDefault'], $result['multi']['config']['listens']);
    }

    public function testRadioButtonsGetANoneChoiceWhenOptional(): void
    {
        $optional = $this->build([$this->field('r', 'select', ['display' => 'radio', 'options' => self::OPTIONS])])['r'];
        $required = $this->build([$this->field('r', 'select', ['display' => 'radio', 'required' => true, 'options' => self::OPTIONS])])['r'];

        self::assertSame('Magento_Ui/js/form/element/checkbox-set', $optional['component']);
        self::assertFalse($optional['config']['multiple']);
        self::assertFalse($optional['config']['labelVisible']);
        self::assertSame(['value' => '', 'label' => 'Nessuno'], $optional['options'][0]);
        self::assertSame(self::OPTIONS, $required['options']);
        self::assertSame(['required-entry' => true], $required['validation']);
    }

    public function testCheckboxesAreAMultipleChoiceGroup(): void
    {
        $result = $this->build([$this->field('c', 'multiselect', ['display' => 'checkbox', 'options' => self::OPTIONS, 'value' => []])])['c'];

        self::assertSame('Magento_Ui/js/form/element/checkbox-set', $result['component']);
        self::assertTrue($result['config']['multiple']);
        self::assertSame(self::OPTIONS, $result['options']);
        self::assertSame([], $result['value']);
    }

    public function testDateUsesTheInternalFormat(): void
    {
        $result = $this->build([$this->field('d', 'date', ['value' => '2026-05-10'])])['d'];

        self::assertSame('Magento_Ui/js/form/element/date', $result['component']);
        self::assertSame('y-MM-dd', $result['config']['outputDateFormat']);
        self::assertSame('y-MM-dd', $result['config']['inputDateFormat']);
        self::assertSame('2026-05-10', $result['value']);
    }

    public function testDescribeGivesLabelsAndOptionLabels(): void
    {
        $result = (new LumaCheckoutFieldBuilder())->describe([
            $this->field('sel', 'select', ['options' => self::OPTIONS]),
            $this->field('multi', 'multiselect', ['options' => self::OPTIONS]),
            $this->field('txt', 'text'),
        ]);

        self::assertSame(
            [
                'sel' => ['label' => 'Label sel', 'multiple' => false, 'options' => self::OPTIONS],
                'multi' => ['label' => 'Label multi', 'multiple' => true, 'options' => self::OPTIONS],
                'txt' => ['label' => 'Label txt', 'multiple' => false, 'options' => []],
            ],
            $result
        );
    }

    public function testNoFields(): void
    {
        self::assertSame([], $this->build([]));
    }
}
