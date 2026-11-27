<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Plugin;

use MageOS\CustomerCustomAttributes\Service\FormHtmlInserter;
use Magento\Customer\Block\Address\Edit;

/**
 * Luma (and other non-Hyvä themes): the core Add/Edit Address template prints no child blocks, so the custom address
 * attributes (block mageos.cca.luma.address.attributes, layout customer_address_form.xml) are put into the form's HTML,
 * before its buttons. Hyvä themes remove that block, so nothing changes there.
 */
class LumaAddressEditFields
{
    private const CHILD_ALIAS = 'mageos_cca_luma_address_attributes';

    public function __construct(
        private readonly FormHtmlInserter $inserter
    ) {
    }

    public function afterToHtml(Edit $subject, string $result): string
    {
        $fields = $subject->getChildHtml(self::CHILD_ALIAS);
        if ($fields === '' || $result === '') {
            return $result;
        }
        return $this->inserter->beforeButtons($result, $fields);
    }
}
