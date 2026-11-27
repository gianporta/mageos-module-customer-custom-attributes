/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 *
 * Luma checkout: core prints every custom attribute of an address as its bare value, one line each, option IDs
 * instead of option labels and an empty line for an empty value. For the attributes of this module
 * (checkoutProvider.mageosCcaAttributes, added by Plugin\LumaCheckoutAddressFields) the line becomes
 * "Label: value" with option labels, and an empty value gives no line (the module's copies of the three
 * templates skip an empty label). Other custom attributes keep core's behaviour.
 */
define([
    'underscore'
], function (_) {
    'use strict';

    var templates = {
        details: 'MageOS_CustomerCustomAttributes/checkout/billing-address/details',
        'Magento_Checkout/shipping-address/address-renderer/default':
            'MageOS_CustomerCustomAttributes/checkout/shipping-address/address-renderer',
        'Magento_Checkout/shipping-information/address-renderer/default':
            'MageOS_CustomerCustomAttributes/checkout/shipping-information/address-renderer'
    };

    return function (Component) {
        var defaults = Component.defaults || {},
            overrides = {};

        if (defaults.detailsTemplate === 'Magento_Checkout/billing-address/details') {
            overrides.detailsTemplate = templates.details;
        } else if (templates[defaults.template]) {
            overrides.template = templates[defaults.template];
        }

        return Component.extend({
            defaults: overrides,

            /**
             * @param {Object|String} attribute
             * @returns {String}
             */
            getCustomAttributeLabel: function (attribute) {
                var definitions = this.source && this.source.get ? this.source.get('mageosCcaAttributes') || {} : {},
                    definition = attribute && typeof attribute === 'object' ? definitions[attribute['attribute_code']] : null,
                    options,
                    values;

                if (!definition) {
                    return this._super(attribute);
                }

                options = definition.options || [];
                values = attribute.value;

                if (!Array.isArray(values)) {
                    values = values === null || values === undefined || values === false ? [] : [String(values)];

                    // a saved multiple select arrives as "1,2"
                    if (options.length && values.length) {
                        values = values[0].split(',');
                    }
                }
                values = values.filter(function (value) {
                    return value !== '' && value !== null && value !== undefined;
                }).map(function (value) {
                    var option = _.findWhere(options, {
                        value: String(value)
                    });

                    // a date of a saved address arrives with the time of day
                    return option ? option.label : String(value).replace(/^(\d{4}-\d{2}-\d{2}) 00:00:00$/, '$1');
                });

                return values.length ? definition.label + ': ' + values.join(', ') : '';
            }
        });
    };
});
