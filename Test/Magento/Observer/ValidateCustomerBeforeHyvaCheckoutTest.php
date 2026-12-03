<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Magento\Observer;

use MageOS\CustomerCustomAttributes\Observer\ValidateCustomerBeforeHyvaCheckout;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\ValidationResultsInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\TestCase;

class ValidateCustomerBeforeHyvaCheckoutTest extends TestCase
{
    /** @var string[] */
    private array $messages = [];
    /** @var list<array{string, string, mixed}> */
    private array $flags = [];
    private ?string $redirectedTo = null;
    private int $validations = 0;

    /**
     * @param string[]|null $errors null: the customer is valid
     */
    private function openCheckout(bool $loggedIn = true, ?array $errors = ['The "VAT" attribute value is empty. Set the attribute and try again.'], array $forwardInfo = [], bool $customerExists = true): void
    {
        $session = $this->createStub(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn($loggedIn);
        $session->method('getCustomerId')->willReturn(7);

        $repository = $this->createStub(CustomerRepositoryInterface::class);
        if ($customerExists) {
            $repository->method('getById')->willReturn($this->createStub(CustomerInterface::class));
        } else {
            $repository->method('getById')->willThrowException(new NoSuchEntityException(__('gone')));
        }

        $result = $this->createStub(ValidationResultsInterface::class);
        $result->method('isValid')->willReturn($errors === null);
        $result->method('getMessages')->willReturn($errors ?? []);
        $accountManagement = $this->createStub(AccountManagementInterface::class);
        $accountManagement->method('validate')->willReturnCallback(function () use ($result) {
            $this->validations++;
            return $result;
        });

        $messageManager = $this->createStub(ManagerInterface::class);
        $messageManager->method('addErrorMessage')->willReturnCallback(function ($message) use ($messageManager) {
            $this->messages[] = (string) $message;
            return $messageManager;
        });
        $actionFlag = $this->createStub(ActionFlag::class);
        $actionFlag->method('set')->willReturnCallback(function ($action, $flag, $value) use ($actionFlag) {
            $this->flags[] = [$action, $flag, $value];
            return $actionFlag;
        });
        $redirect = $this->createStub(RedirectInterface::class);
        $redirect->method('redirect')->willReturnCallback(function ($response, $path) {
            $this->redirectedTo = $path;
        });

        $request = $this->createStub(HttpRequest::class);
        $request->method('getBeforeForwardInfo')->willReturn($forwardInfo);
        $action = $this->createStub(Action::class);
        $action->method('getResponse')->willReturn($this->createStub(ResponseInterface::class));

        (new ValidateCustomerBeforeHyvaCheckout($session, $repository, $accountManagement, $messageManager, $actionFlag, $redirect))
            ->execute(new Observer(['event' => new Event(['request' => $request, 'controller_action' => $action])]));
    }

    public function testACustomerWithAnEmptyRequiredAttributeIsSentToAccountInformation(): void
    {
        $this->openCheckout();

        $this->assertSame(['The "VAT" attribute value is empty. Set the attribute and try again.'], $this->messages, "core's message");
        $this->assertSame([['', ActionInterface::FLAG_NO_DISPATCH, true]], $this->flags, 'the checkout page is not rendered');
        $this->assertSame('customer/account/edit', $this->redirectedTo);
    }

    public function testAValidCustomerOpensTheCheckout(): void
    {
        $this->openCheckout(errors: null);

        $this->assertSame(1, $this->validations);
        $this->assertSame([], $this->messages);
        $this->assertSame([], $this->flags);
        $this->assertNull($this->redirectedTo);
    }

    public function testAGuestIsNotValidated(): void
    {
        $this->openCheckout(loggedIn: false);

        $this->assertSame(0, $this->validations);
        $this->assertNull($this->redirectedTo);
    }

    public function testARequestForwardedFromCheckoutWasAlreadyCheckedByCore(): void
    {
        $this->openCheckout(forwardInfo: ['route_name' => 'checkout', 'controller_name' => 'index', 'action_name' => 'index']);

        $this->assertSame(0, $this->validations, 'not validated twice');
        $this->assertNull($this->redirectedTo);
    }

    public function testACustomerThatNoLongerExistsIsLeftToTheCheckout(): void
    {
        $this->openCheckout(customerExists: false);

        $this->assertSame(0, $this->validations);
        $this->assertNull($this->redirectedTo);
    }
}
