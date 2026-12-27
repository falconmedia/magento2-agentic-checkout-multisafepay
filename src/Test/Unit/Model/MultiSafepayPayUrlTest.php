<?php

/**
 * @package FalconMedia_AgenticCheckoutMultiSafepay
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckoutMultiSafepay\Test\Unit\Model;

use FalconMedia\AgenticCheckoutMultiSafepay\Model\MultiSafepayPayUrl;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Url;
use Magento\Framework\UrlFactory;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use MultiSafepay\ConnectCore\Service\PaymentLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MultiSafepayPayUrlTest extends TestCase
{
    private const LINK = 'https://payv2.multisafepay.com/connect/abc123';
    private const BASE = 'https://shop.example/';

    public function testStoredLinkIsReturnedWithoutApiCall(): void
    {
        $paymentLink = $this->createMock(PaymentLink::class);
        $paymentLink->method('getPaymentLinkFromOrder')->willReturn(self::LINK);
        $paymentLink->expects($this->never())->method('getPaymentLinkByOrder');
        $repository = $this->createMock(OrderPaymentRepositoryInterface::class);
        $repository->expects($this->never())->method('save');

        $this->assertSame(self::LINK, $this->provider($paymentLink, $repository)->getPayUrl($this->order()));
    }

    public function testMissingLinkIsCreatedAndStored(): void
    {
        $payment = $this->createMock(Payment::class);
        $payment->expects($this->once())->method('setAdditionalInformation')
            ->with(PaymentLink::MULTISAFEPAY_PAYMENT_LINK_PARAM_NAME, self::LINK);
        $paymentLink = $this->createMock(PaymentLink::class);
        $paymentLink->method('getPaymentLinkFromOrder')->willReturn('');
        $paymentLink->expects($this->once())->method('getPaymentLinkByOrder')->willReturn(self::LINK);
        $repository = $this->createMock(OrderPaymentRepositoryInterface::class);
        $repository->expects($this->once())->method('save')->with($payment);

        $this->assertSame(
            self::LINK,
            $this->provider($paymentLink, $repository)->getPayUrl($this->order(payment: $payment))
        );
    }

    public function testApiFailureBecomesLocalizedException(): void
    {
        $paymentLink = $this->createStub(PaymentLink::class);
        $paymentLink->method('getPaymentLinkFromOrder')->willReturn('');
        $paymentLink->method('getPaymentLinkByOrder')->willThrowException(new \RuntimeException('timeout'));
        $repository = $this->createMock(OrderPaymentRepositoryInterface::class);
        $repository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->provider($paymentLink, $repository)->getPayUrl($this->order());
    }

    /**
     * @dataProvider closedOrders
     */
    #[DataProvider('closedOrders')]
    public function testNonPayableOrderGetsTheStoreUrl(string $state, float $invoiced): void
    {
        $paymentLink = $this->createMock(PaymentLink::class);
        $paymentLink->expects($this->never())->method('getPaymentLinkFromOrder');
        $paymentLink->expects($this->never())->method('getPaymentLinkByOrder');
        $url = $this->createMock(Url::class);
        $url->expects($this->once())->method('setScope')->with(4)->willReturnSelf();
        $url->method('getBaseUrl')->willReturn(self::BASE);

        $this->assertSame(
            self::BASE,
            $this->provider($paymentLink, $this->createStub(OrderPaymentRepositoryInterface::class), $url)
                ->getPayUrl($this->order($state, $invoiced))
        );
    }

    public static function closedOrders(): array
    {
        return [
            'processing' => [Order::STATE_PROCESSING, 0.0],
            'canceled' => [Order::STATE_CANCELED, 0.0],
            'complete' => [Order::STATE_COMPLETE, 10.0],
            'pending but invoiced' => [Order::STATE_PENDING_PAYMENT, 10.0],
        ];
    }

    public function testUnsavedOrderIsRejected(): void
    {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn(null);

        $this->expectException(LocalizedException::class);
        $this->provider(
            $this->createStub(PaymentLink::class),
            $this->createStub(OrderPaymentRepositoryInterface::class)
        )->getPayUrl($order);
    }

    public function testDiRegistersOnlyRedirectMethods(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/di.xml');
        $names = array_map(
            fn ($item) => (string)$item['name'],
            $xml->xpath('//argument[@name="providers"]/item')
        );

        $this->assertContains('multisafepay_ideal', $names);
        foreach ($names as $name) {
            $this->assertStringStartsWith('multisafepay', $name);
            $this->assertStringNotContainsString('_vault', $name);
            $this->assertStringNotContainsString('_recurring', $name);
        }
        foreach (['multisafepay_banktransfer', 'multisafepay_directdebit', 'multisafepay_genericgateway'] as $excluded) {
            $this->assertNotContains($excluded, $names);
        }
    }

    private function provider(
        PaymentLink $paymentLink,
        OrderPaymentRepositoryInterface $repository,
        ?Url $url = null
    ): MultiSafepayPayUrl {
        $factory = $this->createStub(UrlFactory::class);
        $factory->method('create')->willReturn($url ?? $this->createStub(Url::class));

        return new MultiSafepayPayUrl($paymentLink, $repository, $factory);
    }

    private function order(
        string $state = Order::STATE_PENDING_PAYMENT,
        float $invoiced = 0.0,
        ?Payment $payment = null
    ): Order {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn(12);
        $order->method('getStoreId')->willReturn(4);
        $order->method('getState')->willReturn($state);
        $order->method('getTotalInvoiced')->willReturn($invoiced);
        $order->method('getPayment')->willReturn($payment ?? $this->createStub(Payment::class));

        return $order;
    }
}
