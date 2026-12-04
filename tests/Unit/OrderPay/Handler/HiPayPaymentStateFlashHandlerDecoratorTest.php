<?php

/*
 * HiPay payment integration for Sylius
 *
 * (c) Hipay
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\HiPay\SyliusHiPayPlugin\Unit\OrderPay\Handler;

use HiPay\SyliusHiPayPlugin\OrderPay\Handler\HiPayPaymentStateFlashHandlerDecorator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use Sylius\Bundle\CoreBundle\OrderPay\Handler\PaymentStateFlashHandlerInterface;
use Sylius\Bundle\ResourceBundle\Controller\RequestConfiguration;
use Symfony\Component\HttpFoundation\Request;

final class HiPayPaymentStateFlashHandlerDecoratorTest extends TestCase
{
    private PaymentStateFlashHandlerInterface&MockObject $inner;

    private HiPayPaymentStateFlashHandlerDecorator $decorator;

    protected function setUp(): void
    {
        $this->inner = $this->createMock(PaymentStateFlashHandlerInterface::class);
        $this->decorator = new HiPayPaymentStateFlashHandlerDecorator($this->inner);
    }

    public function testSkipsNativeFlashWhenHiPayRequestAttributeIsSet(): void
    {
        $request = new Request();
        $request->attributes->set(HiPayPaymentStateFlashHandlerDecorator::REQUEST_ATTR_HIPAY_PAYMENT, true);

        $config = $this->createMock(RequestConfiguration::class);
        $config->method('getRequest')->willReturn($request);

        $this->inner->expects($this->never())->method('handle');

        // Both argument types, whatever the installed Sylius version.
        $this->decorator->handle($request, 'completed');
        $this->decorator->handle($config, 'completed');
    }

    public function testDelegatesToInnerWhenHiPayAttributeIsAbsent(): void
    {
        $request = new Request();

        $argument = $this->createHandlerArgument($request);

        $this->inner->expects($this->once())->method('handle')->with($argument, 'failed');

        $this->decorator->handle($argument, 'failed');
    }

    public function testDelegatesWhenHiPayAttributeIsFalse(): void
    {
        $request = new Request();
        $request->attributes->set(HiPayPaymentStateFlashHandlerDecorator::REQUEST_ATTR_HIPAY_PAYMENT, false);

        $this->inner->expects($this->once())->method('handle');

        $this->decorator->handle($this->createHandlerArgument($request), 'completed');
    }

    /**
     * Builds the argument the installed Sylius version passes to the handler:
     * a RequestConfiguration on Sylius 2.2, the Request itself on Sylius 2.3.
     */
    private function createHandlerArgument(Request $request): RequestConfiguration|Request
    {
        $type = (new ReflectionMethod(PaymentStateFlashHandlerInterface::class, 'handle'))->getParameters()[0]->getType();
        if ($type instanceof ReflectionNamedType && Request::class === $type->getName()) {
            return $request;
        }

        $config = $this->createMock(RequestConfiguration::class);
        $config->method('getRequest')->willReturn($request);

        return $config;
    }
}
