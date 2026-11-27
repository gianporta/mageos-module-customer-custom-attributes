<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Model\Attribute;

use Magento\Framework\DataObject;

/**
 * Switches "required" off on a loaded attribute for one validation and back on afterwards. A customer attribute loaded for a
 * website carries the website's override as scope_is_required, which getIsRequired() reads before is_required
 * (Magento\Eav\Model\Attribute::_getScopeValue()), so both flags are switched and restored exactly as they were.
 */
class RequiredFlag
{
    private const KEYS = ['is_required', 'scope_is_required'];

    /**
     * @return array<string, mixed> the flags as they were (restore() takes them)
     */
    public static function relax(DataObject $attribute): array
    {
        $saved = [];
        foreach (self::KEYS as $key) {
            $saved[$key] = $attribute->getData($key);
            if ($saved[$key] !== null) {
                $attribute->setData($key, 0);
            }
        }
        return $saved;
    }

    /**
     * @param array<string, mixed> $saved what relax() returned
     */
    public static function restore(DataObject $attribute, array $saved): void
    {
        foreach ($saved as $key => $value) {
            $attribute->setData($key, $value);
        }
    }
}
