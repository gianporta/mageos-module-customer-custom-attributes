<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Plugin;

use MageOS\CustomerCustomAttributes\Service\EntityDefinitions;
use MageOS\CustomerCustomAttributes\Service\LumaCheckoutFieldBuilder;
use MageOS\CustomerCustomAttributes\ViewModel\FormAttributes;
use Magento\Checkout\Block\Checkout\LayoutProcessor;
use Magento\Checkout\Model\Session as CheckoutSession;

/**
 * Luma checkout (Knockout): core's layout processor leaves user-defined address attributes out of the address forms.
 * This adds the attributes of the checkout address forms (form code mageos_hyva_checkout, the same attributes Hyvä
 * Checkout shows) to the shipping address form and to every billing address form, plus the script that applies the
 * dependency rules and customer group restrictions (js/checkout/visibility).
 *
 * The values are sent as custom_attributes of the addresses; saving, validation and the order snapshot are the same
 * as for Hyvä Checkout (Plugin\QuoteAddressSaveValues, Observer\ValidateQuoteAddresses).
 */
class LumaCheckoutAddressFields
{
    private const SHIPPING_PATH = [
        'components', 'checkout', 'children', 'steps', 'children', 'shipping-step', 'children',
        'shippingAddress', 'children', 'shipping-address-fieldset',
    ];
    private const PAYMENT_PATH = [
        'components', 'checkout', 'children', 'steps', 'children', 'billing-step', 'children', 'payment',
    ];
    private const VISIBILITY_COMPONENT = 'MageOS_CustomerCustomAttributes/js/checkout/visibility';

    public function __construct(
        private readonly FormAttributes $formAttributes,
        private readonly LumaCheckoutFieldBuilder $fieldBuilder,
        private readonly CheckoutSession $checkoutSession
    ) {
    }

    public function afterProcess(LayoutProcessor $subject, array $jsLayout): array
    {
        $fields = $this->formAttributes->getAddressFields(EntityDefinitions::FORM_HYVA_CHECKOUT);
        if ($fields === []) {
            return $jsLayout;
        }

        $fieldsets = [];
        $shipping = $this->get($jsLayout, self::SHIPPING_PATH);
        if (is_array($shipping)) {
            $this->addFields($jsLayout, [...self::SHIPPING_PATH, 'children'], $fields, 'shippingAddress');
            $fieldsets[] = 'checkout.steps.shipping-step.shippingAddress.shipping-address-fieldset';
        }

        $payment = $this->get($jsLayout, self::PAYMENT_PATH);
        if (is_array($payment)) {
            // one billing form per payment method ...
            foreach ((array) ($payment['children']['payments-list']['children'] ?? []) as $key => $form) {
                if ($this->isBillingForm($form)) {
                    $path = [...self::PAYMENT_PATH, 'children', 'payments-list', 'children', $key, 'children', 'form-fields', 'children'];
                    $this->addFields($jsLayout, $path, $fields, (string) $form['dataScopePrefix']);
                    $fieldsets[] = 'checkout.steps.billing-step.payment.payments-list.' . $key . '.form-fields';
                }
            }
            // ... or a shared one after the methods ("Display Billing Address On: Payment Page")
            $shared = $payment['children']['afterMethods']['children']['billing-address-form'] ?? null;
            if ($this->isBillingForm($shared)) {
                $path = [...self::PAYMENT_PATH, 'children', 'afterMethods', 'children', 'billing-address-form', 'children', 'form-fields', 'children'];
                $this->addFields($jsLayout, $path, $fields, (string) $shared['dataScopePrefix']);
                $fieldsets[] = 'checkout.steps.billing-step.payment.afterMethods.billing-address-form.form-fields';
            }
        }

        if ($fieldsets !== []) {
            // labels and option labels for the address cards and summaries (js/checkout/address-renderer-mixin)
            $jsLayout['components']['checkoutProvider']['mageosCcaAttributes'] = $this->fieldBuilder->describe($fields);
            // the quote's group, as the server uses it when the order is placed (NOT LOGGED IN for a guest), and as the
            // Hyvä Checkout script does (ViewModel\HyvaCheckoutVisibility)
            $groupId = (int) $this->checkoutSession->getQuote()->getCustomerGroupId();
            $visibility = $this->formAttributes->getVisibilityConfig('address', $fields, $groupId);
            if (!empty($visibility['rules']) || !empty((array) $visibility['restrictions'])) {
                $jsLayout['components']['checkout']['children']['mageos-cca-visibility'] = [
                    'component' => self::VISIBILITY_COMPONENT,
                    'config' => [...$visibility, 'fieldsets' => $fieldsets],
                ];
            }
        }
        return $jsLayout;
    }

    private function isBillingForm(mixed $form): bool
    {
        return is_array($form)
            && isset($form['dataScopePrefix'], $form['children']['form-fields']['children'])
            && is_array($form['children']['form-fields']['children']);
    }

    private function addFields(array &$jsLayout, array $path, array $fields, string $addressScope): void
    {
        $node = &$jsLayout;
        foreach ($path as $key) {
            $node = &$node[$key];
        }
        $components = $this->fieldBuilder->build($fields, $addressScope, (string) __('None'), (string) __('Please select'));
        foreach ($components as $code => $component) {
            $node[$code] = array_replace_recursive($node[$code] ?? [], $component);
        }
    }

    private function get(array $data, array $path): mixed
    {
        foreach ($path as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }
}
