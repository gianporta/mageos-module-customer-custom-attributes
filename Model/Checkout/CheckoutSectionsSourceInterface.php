<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Model\Checkout;

use Magento\Quote\Model\Quote;

/**
 * A storefront checkout, other than Hyvä Checkout with the companion module, that shows the customer attribute sections.
 * Its integration module declares an implementation in etc/di.xml (argument "sources" of CheckoutSections).
 */
interface CheckoutSectionsSourceInterface
{
    /**
     * Whether the order of this quote is being placed from this checkout, which showed the customer attribute sections.
     */
    public function hasSections(Quote $quote): bool;
}
