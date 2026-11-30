<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Plugin;

use MageOS\CustomerCustomAttributes\Model\AddressAttributeProvider;
use MageOS\CustomerCustomAttributes\Model\CustomerAttributeProvider;
use MageOS\CustomerCustomAttributes\Model\Dependency\VisibilityService;
use MageOS\CustomerCustomAttributes\Model\Attribute\RequiredFlag;
use MageOS\CustomerCustomAttributes\Service\EntityDefinitions;
use MageOS\CustomerCustomAttributes\Service\ValueNormalizer;
use Magento\Customer\Model\Address;
use Magento\Customer\Model\Customer;
use Magento\Eav\Model\Validator\Attribute\Backend;

/**
 * Core's backend validation of a whole customer (AccountManagement::validate(), which the Luma checkout runs before it
 * opens, and the customer and address model validation) asks for every required attribute. A required user-defined
 * attribute that a dependency rule or the customer group restriction hides for this customer is not required (the same
 * rule as Plugin\EavDataRequiredForHiddenAttribute for the form validation); without this, a customer whose required
 * attribute is hidden and empty is sent from the checkout to the account edit page, where the field cannot be filled.
 */
class EavBackendRequiredForHiddenAttribute
{
    public function __construct(
        private readonly CustomerAttributeProvider $customerAttributes,
        private readonly AddressAttributeProvider $addressAttributes,
        private readonly VisibilityService $visibility,
        private readonly ValueNormalizer $normalizer
    ) {
    }

    public function aroundIsValid(Backend $subject, callable $proceed, $entity)
    {
        $relaxed = [];
        foreach ($this->hiddenRequired($entity) as $attribute) {
            $relaxed[] = [$attribute, RequiredFlag::relax($attribute)];
        }
        try {
            return $proceed($entity);
        } finally {
            foreach ($relaxed as [$attribute, $saved]) {
                RequiredFlag::restore($attribute, $saved);
            }
        }
    }

    /**
     * @return \Magento\Eav\Model\Entity\Attribute\AbstractAttribute[] the required attributes of the entity that are
     *     hidden for it and have no value
     */
    private function hiddenRequired(mixed $entity): array
    {
        if ($entity instanceof Customer) {
            $entityKey = EntityDefinitions::CUSTOMER;
            $attributes = $this->customerAttributes->getUserDefined();
            // the raw value: a customer model being built may have no group yet (getGroupId() is documented as int)
            $groupId = $entity->getData('group_id') !== null ? (int) $entity->getData('group_id') : null;
        } elseif ($entity instanceof Address) {
            $entityKey = EntityDefinitions::ADDRESS;
            $attributes = $this->addressAttributes->getUserDefined();
            $customer = $entity->getCustomer();
            $groupId = $customer && $customer->getGroupId() !== null ? (int) $customer->getGroupId() : null;
        } else {
            return [];
        }
        if ($attributes === []) {
            return [];
        }

        $values = [];
        foreach ($attributes as $code => $attribute) {
            $values[$code] = $this->normalizer->normalizeForInput((string) $attribute->getFrontendInput(), $entity->getData($code));
        }
        $visible = $this->visibility->getVisibleCodes($entityKey, array_keys($values), $values, $groupId);

        $hidden = [];
        foreach ($attributes as $code => $attribute) {
            if (in_array($code, $visible, true) || ($values[$code] ?? null) !== null) {
                continue;
            }
            $resourceAttribute = $entity->getResource()->getAttribute($code);
            if ($resourceAttribute && $resourceAttribute->getIsRequired()) {
                $hidden[] = $resourceAttribute;
            }
        }
        return $hidden;
    }
}
