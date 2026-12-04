<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Model\Checkout;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Quote\Model\Quote;

/**
 * Whether an order is placed from a storefront checkout that shows the customer attribute sections. Only then the values typed
 * there go on the order (and, for "Also Save to Customer Account", on the account) and the required flag and rules of those
 * attributes are enforced when the order is placed; any other order (admin, REST, GraphQL, a script, a checkout without the
 * sections) takes the account values.
 *
 * Hyvä Checkout shows them with the companion module, in the storefront area. Another checkout adds a source in etc/di.xml
 * (argument "sources", CheckoutSectionsSourceInterface), e.g. one that places the order through GraphQL.
 */
class CheckoutSections
{
    /** the companion module that renders the customer attribute sections of Hyvä Checkout */
    private const HYVA_CHECKOUT_MODULE = 'MageOS_CustomerCustomAttributesHyvaCheckout';

    /**
     * @param array<string, CheckoutSectionsSourceInterface> $sources
     */
    public function __construct(
        private readonly State $appState,
        private readonly ModuleManager $moduleManager,
        private readonly array $sources = []
    ) {
    }

    public function hasSections(Quote $quote): bool
    {
        if ($this->isStorefront() && $this->moduleManager->isEnabled(self::HYVA_CHECKOUT_MODULE)) {
            return true;
        }
        foreach ($this->sources as $source) {
            if ($source instanceof CheckoutSectionsSourceInterface && $source->hasSections($quote)) {
                return true;
            }
        }
        return false;
    }

    private function isStorefront(): bool
    {
        try {
            return $this->appState->getAreaCode() === Area::AREA_FRONTEND;
        } catch (LocalizedException) {
            // no area: a script or a cron job
            return false;
        }
    }
}
