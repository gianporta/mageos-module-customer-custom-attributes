<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Observer;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;

/**
 * Event controller_action_predispatch_hyva_checkout_index_index: the Hyvä Checkout page opened by its own URL (/hyva_checkout/).
 * Core validates a logged-in customer before the checkout opens (Checkout\Controller\Onepage::dispatch(), which calls
 * _preDispatchValidateCustomer()) and sends a customer with an empty required attribute to Account Information. Hyvä's controller
 * extends Checkout\Controller\Action, not Onepage, so /hyva_checkout/ skipped that check. This runs the same check with the same
 * messages and redirect. A request forwarded from /checkout/ was already checked by core and is left alone.
 */
class ValidateCustomerBeforeHyvaCheckout implements ObserverInterface
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountManagementInterface $accountManagement,
        private readonly ManagerInterface $messageManager,
        private readonly ActionFlag $actionFlag,
        private readonly RedirectInterface $redirect
    ) {
    }

    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getData('request');
        if ($request instanceof HttpRequest && $request->getBeforeForwardInfo()) {
            return;
        }
        if (!$this->customerSession->isLoggedIn()) {
            return;
        }
        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
        } catch (NoSuchEntityException) {
            return;
        }

        $result = $this->accountManagement->validate($customer);
        if ($result->isValid()) {
            return;
        }
        foreach ($result->getMessages() as $message) {
            $this->messageManager->addErrorMessage($message);
        }
        // the same value core sets (ActionFlag::set() is documented as taking a string)
        $this->actionFlag->set('', ActionInterface::FLAG_NO_DISPATCH, true); // @phpstan-ignore argument.type
        $action = $observer->getEvent()->getData('controller_action');
        if ($action instanceof ActionInterface && method_exists($action, 'getResponse')) {
            $this->redirect->redirect($action->getResponse(), 'customer/account/edit');
        }
    }
}
