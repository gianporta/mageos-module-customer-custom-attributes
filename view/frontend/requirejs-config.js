/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 *
 * Luma checkout: multiple values sent as one comma separated string; "Label: value" lines for the custom address
 * attributes in the address cards and summaries.
 */
var config = {
    config: {
        mixins: {
            'Magento_Checkout/js/model/address-converter': {
                'MageOS_CustomerCustomAttributes/js/checkout/address-converter-mixin': true
            },
            'Magento_Checkout/js/view/shipping-address/address-renderer/default': {
                'MageOS_CustomerCustomAttributes/js/checkout/address-renderer-mixin': true
            },
            'Magento_Checkout/js/view/shipping-information/address-renderer/default': {
                'MageOS_CustomerCustomAttributes/js/checkout/address-renderer-mixin': true
            },
            'Magento_Checkout/js/view/billing-address': {
                'MageOS_CustomerCustomAttributes/js/checkout/address-renderer-mixin': true
            }
        }
    }
};
