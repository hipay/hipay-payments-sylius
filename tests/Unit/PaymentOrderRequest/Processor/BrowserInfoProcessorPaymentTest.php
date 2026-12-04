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

namespace Tests\HiPay\SyliusHiPayPlugin\Unit\PaymentOrderRequest\Processor;

use HiPay\Fullservice\Enum\ThreeDSTwo\DeviceChannel;
use HiPay\Fullservice\Gateway\Request\Order\OrderRequest;
use HiPay\SyliusHiPayPlugin\Entity\AccountInterface;
use HiPay\SyliusHiPayPlugin\PaymentOrderRequest\PaymentOrderRequestContext;
use HiPay\SyliusHiPayPlugin\PaymentOrderRequest\Processor\BrowserInfoProcessorPayment;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class BrowserInfoProcessorPaymentTest extends TestCase
{
    private RequestStack $requestStack;

    private BrowserInfoProcessorPayment $processor;

    protected function setUp(): void
    {
        $this->requestStack = new RequestStack();
        $this->processor = new BrowserInfoProcessorPayment($this->requestStack);
    }

    public function testProcessSetsClientIpFromCurrentRequest(): void
    {
        $this->requestStack->push(
            Request::create('/', server: ['REMOTE_ADDR' => '192.168.1.42']),
        );

        $context = $this->createContext([]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('192.168.1.42', $orderRequest->ipaddr);
    }

    public function testProcessFallsBackToDefaultIpWhenNoRequest(): void
    {
        $context = $this->createContext([]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('0.0.0.0', $orderRequest->ipaddr);
    }

    public function testProcessSetsDeviceFingerprintFromPayload(): void
    {
        $this->requestStack->push(Request::create('/'));
        $context = $this->createContext(['device_fingerprint' => 'abc-fingerprint-xyz']);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('abc-fingerprint-xyz', $orderRequest->device_fingerprint);
    }

    public function testProcessSetsDeviceFingerprintToEmptyStringWhenMissing(): void
    {
        $this->requestStack->push(Request::create('/'));
        $context = $this->createContext([]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('', $orderRequest->device_fingerprint);
    }

    public function testProcessIgnoresNonStringDeviceFingerprint(): void
    {
        $this->requestStack->push(Request::create('/'));
        $context = $this->createContext(['device_fingerprint' => 12345]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('', $orderRequest->device_fingerprint);
    }

    public function testProcessSetsBrowserInfoWhenPayloadContainsBrowserInfo(): void
    {
        $this->requestStack->push(Request::create('/'));

        $context = $this->createContext([
            'browser_info' => [
                'java_enabled' => false,
                'javascript_enabled' => true,
                'language' => 'fr-FR',
                'color_depth' => 32,
                'screen_height' => 1080,
                'screen_width' => 1920,
                'timezone' => '60',
                'http_user_agent' => 'Mozilla/5.0',
            ],
        ]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertNotNull($orderRequest->browser_info);
        $this->assertFalse($orderRequest->browser_info->java_enabled);
        $this->assertTrue($orderRequest->browser_info->javascript_enabled);
        $this->assertSame('fr-FR', $orderRequest->browser_info->language);
        $this->assertSame(32, $orderRequest->browser_info->color_depth);
        $this->assertSame(1080, $orderRequest->browser_info->screen_height);
        $this->assertSame(1920, $orderRequest->browser_info->screen_width);
        $this->assertSame('60', $orderRequest->browser_info->timezone);
        $this->assertSame('Mozilla/5.0', $orderRequest->browser_info->http_user_agent);
    }

    public function testProcessSetsServerSideFieldsOnlyWhenBrowserInfoIsMissingFromPayload(): void
    {
        $this->requestStack->push(
            Request::create('/', server: ['REMOTE_ADDR' => '192.168.1.42', 'HTTP_ACCEPT' => 'text/html']),
        );
        $context = $this->createContext(['token' => 'tok_123']);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertNotNull($orderRequest->browser_info);
        $this->assertSame('192.168.1.42', $orderRequest->browser_info->ipaddr);
        $this->assertSame('text/html', $orderRequest->browser_info->http_accept);
        $this->assertNull($orderRequest->browser_info->http_user_agent);
        $this->assertNull($orderRequest->browser_info->screen_width);
    }

    public function testProcessSetsServerSideFieldsWhenBrowserInfoIsNotArray(): void
    {
        $this->requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => '192.168.1.42']));
        $context = $this->createContext(['browser_info' => 'invalid_string']);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertNotNull($orderRequest->browser_info);
        $this->assertSame('192.168.1.42', $orderRequest->browser_info->ipaddr);
        $this->assertNull($orderRequest->browser_info->http_user_agent);
    }

    public function testProcessSetsDeviceChannelToBrowser(): void
    {
        $this->requestStack->push(Request::create('/'));
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $this->createContext([]));

        $this->assertSame(DeviceChannel::BROWSER, $orderRequest->device_channel);
    }

    public function testProcessUsesAcceptHeaderAtRootAndInBrowserInfo(): void
    {
        $this->requestStack->push(Request::create('/', server: ['HTTP_ACCEPT' => 'application/json']));
        $context = $this->createContext(['browser_info' => ['language' => 'fr-FR']]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertSame('application/json', $orderRequest->http_accept);
        $this->assertSame('application/json', $orderRequest->browser_info->http_accept);
        $this->assertSame($orderRequest->ipaddr, $orderRequest->browser_info->ipaddr);
        $this->assertSame('fr-FR', $orderRequest->browser_info->language);
    }

    public function testProcessFallsBackToWildcardAcceptWhenHeaderIsMissing(): void
    {
        $this->requestStack->push(Request::create('/'));
        $request = $this->requestStack->getCurrentRequest();
        $request->headers->remove('Accept');
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $this->createContext([]));

        $this->assertSame('*/*', $orderRequest->http_accept);
        $this->assertSame('*/*', $orderRequest->browser_info->http_accept);
    }

    public function testProcessFallsBackToWildcardAcceptAndDefaultIpWhenNoRequest(): void
    {
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $this->createContext([]));

        $this->assertSame('*/*', $orderRequest->browser_info->http_accept);
        $this->assertSame('0.0.0.0', $orderRequest->browser_info->ipaddr);
    }

    public function testProcessUsesBrowserInfoDefaultsWhenKeysAreMissing(): void
    {
        $this->requestStack->push(Request::create('/'));
        $context = $this->createContext(['browser_info' => []]);
        $orderRequest = new OrderRequest();

        $this->processor->process($orderRequest, $context);

        $this->assertNotNull($orderRequest->browser_info);
        $this->assertFalse($orderRequest->browser_info->java_enabled);
        $this->assertTrue($orderRequest->browser_info->javascript_enabled);
        $this->assertSame('fr', $orderRequest->browser_info->language);
        $this->assertSame(24, $orderRequest->browser_info->color_depth);
        $this->assertSame(900, $orderRequest->browser_info->screen_height);
        $this->assertSame(1600, $orderRequest->browser_info->screen_width);
        $this->assertSame('0', $orderRequest->browser_info->timezone);
    }

    private function createContext(array $payload): PaymentOrderRequestContext
    {
        return new PaymentOrderRequestContext(
            order: $this->createMock(OrderInterface::class),
            payment: $this->createMock(PaymentInterface::class),
            paymentRequest: $this->createMock(PaymentRequestInterface::class),
            account: $this->createMock(AccountInterface::class),
            paymentProduct: 'card',
            payload: $payload,
            gatewayConfig: [],
            action: PaymentRequestInterface::ACTION_CAPTURE,
        );
    }
}
