<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Plugin;

use MageOS\CustomerCustomAttributes\Service\IsoDate;
use Magento\Customer\Model\Metadata\Form\Date;
use Magento\Framework\App\RequestInterface;

/**
 * The storefront forms (Hyvä and Luma) show date attributes as native date inputs, which always send YYYY-MM-DD. Core
 * filters a user-defined date attribute with the short date format of the locale (dd/MM/yy for it_IT, for example),
 * which cannot read that value: the filter returns false and the date is silently not saved. When core's filter
 * rejects a value that is a valid YYYY-MM-DD date (already the internal format), the posted value is kept.
 *
 * Storefront only (etc/frontend/di.xml): the account forms post the field without a request scope.
 */
class StorefrontIsoDateFilter
{
    public function __construct(
        private readonly IsoDate $isoDate
    ) {
    }

    public function afterExtractValue(Date $subject, mixed $result, RequestInterface $request): mixed
    {
        if ($result !== false && $result !== null) {
            return $result;
        }
        $posted = $request->getParam((string) $subject->getAttribute()->getAttributeCode());
        return $this->isoDate->isIsoDate($posted) ? $posted : $result;
    }
}
