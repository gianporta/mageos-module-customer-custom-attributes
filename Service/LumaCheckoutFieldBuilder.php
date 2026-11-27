<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Service;

/**
 * Turns the storefront fields of the checkout address attributes (ViewModel\FormAttributes::getAddressFields()) into
 * the UI component configuration of the Luma checkout (Knockout) address forms.
 *
 * The values live under "<address scope>.custom_attributes", the place core's checkout scripts read them from: the
 * address converter sends them as custom_attributes of the shipping or billing address, and shipping.js and
 * billing-address.js validate that scope before going on.
 */
class LumaCheckoutFieldBuilder
{
    public const PROVIDER = 'checkoutProvider';
    public const FIRST_SORT_ORDER = 300;

    private const COMPONENTS = [
        'text' => ['Magento_Ui/js/form/element/abstract', 'ui/form/element/input'],
        'textarea' => ['Magento_Ui/js/form/element/textarea', 'ui/form/element/textarea'],
        'select' => ['Magento_Ui/js/form/element/select', 'ui/form/element/select'],
        'boolean' => ['Magento_Ui/js/form/element/select', 'ui/form/element/select'],
        'multiselect' => ['Magento_Ui/js/form/element/multiselect', 'ui/form/element/multiselect'],
        'date' => ['Magento_Ui/js/form/element/date', 'ui/form/element/date'],
        'choice-group' => ['Magento_Ui/js/form/element/checkbox-set', 'ui/form/element/checkbox-set'],
    ];

    private const DATE_FORMAT = 'y-MM-dd';

    /**
     * @param array<int, array<string, mixed>> $fields storefront fields (code, label, input, required, display, options, value, attributes)
     * @param string $addressScope "shippingAddress", or the dataScopePrefix of a billing address form
     * @param string $noneLabel the empty choice of optional radio buttons (translated by the caller)
     * @param string $caption the empty choice of a dropdown (translated by the caller)
     * @return array<string, array<string, mixed>> UI component configuration per attribute code
     */
    public function build(
        array $fields,
        string $addressScope,
        string $noneLabel = 'None',
        string $caption = 'Please select'
    ): array
    {
        $scope = $addressScope . '.custom_attributes';
        $components = [];
        foreach (array_values($fields) as $index => $field) {
            $code = (string) $field['code'];
            $input = (string) $field['input'];
            $display = (string) ($field['display'] ?? '');
            $type = $display === 'radio' || $display === 'checkbox' ? 'choice-group' : $input;
            [$component, $elementTmpl] = self::COMPONENTS[$type] ?? self::COMPONENTS['text'];
            $required = (bool) ($field['required'] ?? false);

            $config = [
                'component' => $component,
                'config' => [
                    'customScope' => $scope,
                    'template' => 'ui/form/field',
                    'elementTmpl' => $elementTmpl,
                ],
                'dataScope' => $scope . '.' . $code,
                'label' => (string) $field['label'],
                'provider' => self::PROVIDER,
                'sortOrder' => self::FIRST_SORT_ORDER + $index,
                'validation' => $this->validation((array) ($field['attributes'] ?? []), $required),
                'visible' => true,
                'value' => $this->value($field),
                // the visibility script (js/checkout/visibility) finds the fields by this flag
                'mageosCcaCode' => $code,
            ];

            if ($type === 'choice-group') {
                $multiple = $display === 'checkbox';
                $config['config']['multiple'] = $multiple;
                // the group prints the label as its legend
                $config['config']['labelVisible'] = false;
                $config['options'] = $this->options($field);
                if (!$multiple && !$required) {
                    array_unshift($config['options'], ['value' => '', 'label' => $noneLabel]);
                }
            } elseif (in_array($input, ['select', 'boolean', 'multiselect'], true)) {
                $config['options'] = $this->options($field);
                if ($input !== 'multiselect') {
                    $config['caption'] = $caption;
                } else {
                    // without setPrepareToSendData: core's multiple select (made for the admin forms) would put a second value
                    // "<code>-prepared-for-send" into the address, which the checkout sends as one more custom attribute
                    $config['config']['listens'] = ['value' => 'setDifferedFromDefault'];
                }
            } elseif ($input === 'date') {
                $config['config']['inputDateFormat'] = self::DATE_FORMAT;
                $config['config']['outputDateFormat'] = self::DATE_FORMAT;
                $config['config']['pickerDateTimeFormat'] = self::DATE_FORMAT;
                $config['config']['options'] = ['dateFormat' => self::DATE_FORMAT, 'showsTime' => false];
            }
            $components[$code] = $config;
        }
        return $components;
    }

    /**
     * Label and option labels per attribute code, for printing the values of an address ("Label: value").
     *
     * @param array<int, array<string, mixed>> $fields storefront fields
     * @return array<string, array{label: string, multiple: bool, options: array<int, array{value: string, label: string}>}>
     */
    public function describe(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $result[(string) $field['code']] = [
                'label' => (string) $field['label'],
                'multiple' => (string) $field['input'] === 'multiselect',
                'options' => $this->options($field),
            ];
        }
        return $result;
    }

    /**
     * Client-side rules from the native field attributes; the server checks the same rules again when the order is placed.
     */
    private function validation(array $attributes, bool $required): array
    {
        $rules = [];
        if ($required) {
            $rules['required-entry'] = true;
        }
        $type = (string) ($attributes['type'] ?? '');
        if ($type === 'email') {
            $rules['validate-email'] = true;
        } elseif ($type === 'url') {
            $rules['validate-url'] = true;
        }
        if (isset($attributes['pattern']) && (string) $attributes['pattern'] !== '') {
            // the native pattern attribute matches the whole value; core's "pattern" rule does not anchor it
            $rules['pattern'] = '^(?:' . $attributes['pattern'] . ')$';
        }
        if ((int) ($attributes['minlength'] ?? 0) > 0) {
            $rules['min_text_length'] = (int) $attributes['minlength'];
        }
        if ((int) ($attributes['maxlength'] ?? 0) > 0) {
            $rules['max_text_length'] = (int) $attributes['maxlength'];
        }
        return $rules;
    }

    private function options(array $field): array
    {
        $options = [];
        foreach ((array) ($field['options'] ?? []) as $option) {
            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }
        return $options;
    }

    private function value(array $field): string|array
    {
        $value = $field['value'] ?? '';
        if ((string) ($field['input'] ?? '') === 'multiselect') {
            return array_values(array_map('strval', (array) $value));
        }
        return is_array($value) ? (string) reset($value) : (string) $value;
    }
}
