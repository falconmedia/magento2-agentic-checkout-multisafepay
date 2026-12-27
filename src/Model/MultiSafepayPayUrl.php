<?php

/**
 * @package FalconMedia_AgenticCheckoutMultiSafepay
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckoutMultiSafepay\Model;

use FalconMedia\AgenticCheckout\Api\PayUrlProviderInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Model\Order;
use MultiSafepay\ConnectCore\Service\PaymentLink;

/**
 * Returns the MultiSafepay payment page URL of an order that is still waiting for payment.
 *
 * MultiSafepay creates the transaction when the order is placed and stores its payment link on the order payment,
 * so the URL normally comes from the order without an API call. When that step failed (for example a timeout), the
 * transaction is created here once and the link is stored, so later calls (one per webhook event) reuse it. Payment
 * status returns through the MultiSafepay notification. Once the order is paid or no longer open, the store home
 * page is returned instead, so a finished order exposes no payment link.
 */
class MultiSafepayPayUrl implements PayUrlProviderInterface
{
    private const PAYABLE_STATES = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT];

    /**
     * Initializes dependencies.
     *
     * @param PaymentLink $paymentLink
     * @param OrderPaymentRepositoryInterface $paymentRepository
     * @param UrlFactory $urlFactory
     */
    public function __construct(
        private readonly PaymentLink $paymentLink,
        private readonly OrderPaymentRepositoryInterface $paymentRepository,
        private readonly UrlFactory $urlFactory
    ) {
    }

    /**
     * Returns the MultiSafepay payment link while the order awaits payment, otherwise the store home page.
     *
     * @param OrderInterface $order
     * @return string
     * @throws LocalizedException
     */
    public function getPayUrl(OrderInterface $order): string
    {
        if (!$order instanceof Order || !$order->getEntityId() || !$order->getPayment()) {
            throw new LocalizedException(__('The order must be saved before a payment URL can be created.'));
        }
        if (!$this->isAwaitingPayment($order)) {
            return $this->urlFactory->create()->setScope((int)$order->getStoreId())->getBaseUrl();
        }

        $link = $this->paymentLink->getPaymentLinkFromOrder($order);
        if ($link !== '') {
            return $link;
        }

        return $this->createLink($order);
    }

    /**
     * Whether the order is open and nothing has been invoiced yet.
     *
     * @param Order $order
     * @return bool
     */
    private function isAwaitingPayment(Order $order): bool
    {
        return in_array((string)$order->getState(), self::PAYABLE_STATES, true)
            && (float)$order->getTotalInvoiced() === 0.0;
    }

    /**
     * Creates the MultiSafepay transaction and stores its payment link on the order payment.
     *
     * @param Order $order
     * @return string
     * @throws LocalizedException
     */
    private function createLink(Order $order): string
    {
        try {
            $link = $this->paymentLink->getPaymentLinkByOrder($order);
        } catch (LocalizedException $exception) {
            throw $exception;
        } catch (\Throwable $throwable) {
            throw new LocalizedException(
                __('The MultiSafepay payment link could not be created: %1', $throwable->getMessage()),
                $throwable instanceof \Exception ? $throwable : null
            );
        }

        $payment = $order->getPayment();
        $payment->setAdditionalInformation(PaymentLink::MULTISAFEPAY_PAYMENT_LINK_PARAM_NAME, $link);
        $this->paymentRepository->save($payment);

        return $link;
    }
}
