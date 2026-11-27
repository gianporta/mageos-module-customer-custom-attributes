/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 *
 * Luma checkout: a multiple select or a checkbox group keeps its value as a list. Sent as a list, core's quote address
 * joins it with line breaks (the handling meant for the street lines), and the value no longer matches the options when
 * the order is placed. The values of this module's attributes are sent as one comma separated string instead, the form
 * the module stores and validates (Service\ValueNormalizer), and turned back into a list when an address fills a form.
 */
define([
    'mage/utils/wrapper',
    'uiRegistry'
], function (wrapper, registry) {
    'use strict';

    /**
     * @returns {Object} the module's address attributes by code (Plugin\LumaCheckoutAddressFields)
     */
    function getDefinitions() {
        var provider = registry.get('checkoutProvider');

        return provider && provider.mageosCcaAttributes || {};
    }

    return function (converter) {
        converter.formAddressDataToQuoteAddress = wrapper.wrap(
            converter.formAddressDataToQuoteAddress,
            function (original, formData) {
                var address = original(formData),
                    definitions = getDefinitions();

                if (Array.isArray(address.customAttributes)) {
                    address.customAttributes.forEach(function (attribute) {
                        if (definitions[attribute['attribute_code']] && Array.isArray(attribute.value)) {
                            attribute.value = attribute.value.filter(function (value) {
                                return value !== '' && value !== null && value !== undefined;
                            }).join(',');
                        }
                    });
                }

                return address;
            }
        );

        converter.quoteAddressToFormAddressData = wrapper.wrap(
            converter.quoteAddressToFormAddressData,
            function (original, address) {
                var output = original(address),
                    definitions = getDefinitions();

                // back into a form (edit the address): a list again for the multiple choice fields
                if (output && output['custom_attributes']) {
                    Object.keys(output['custom_attributes']).forEach(function (code) {
                        var value = output['custom_attributes'][code];

                        if (definitions[code] && definitions[code].multiple && typeof value === 'string') {
                            output['custom_attributes'][code] = value === '' ? [] : value.split(',');
                        }
                    });
                }

                return output;
            }
        );

        return converter;
    };
});
