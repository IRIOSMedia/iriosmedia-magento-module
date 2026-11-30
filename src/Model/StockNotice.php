<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Api\SyncInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Stock notices to the IRIOS Media sync service: when an order is placed, the products whose stock it took are sent to
 * POST https://<IRIOS Media domain>/v1/webhooks/magento/<Store ID>, so that a product that runs out stops being
 * advertised within seconds instead of at the next periodic read. Only the product IDs travel: the service reads them
 * again with its integration token.
 *
 * Nothing to configure. The notice is signed (X-Irios-Signature, HMAC-SHA256 of the body in base64) with a secret the
 * module generates (SyncSecret), which the sync service reads through GET /V1/irios-media/v1/sync with the token it
 * already uses, so it is never copied by hand. A short timeout, and a failure is only logged: the periodic read still
 * catches the change.
 */
class StockNotice implements SyncInterface
{
    public const SIGNATURE_HEADER = 'X-Irios-Signature';
    private const TIMEOUT_SECONDS = 2;
    private const MAX_PRODUCTS = 100;

    public function __construct(
        private readonly Settings $settings,
        private readonly SyncSecret $secret,
        private readonly CurlFactory $curlFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Where the notices of a store view go, or '' when IRIOS Media is not set up on it. */
    public function url(?int $storeId): string
    {
        $settings = $this->settings->get($storeId);
        return $settings['configured']
            ? 'https://' . $settings['jsDomain'] . '/v1/webhooks/magento/' . $settings['storeId']
            : '';
    }

    /**
     * IDs of the products of an order (the configurable and the simple product of a line), without repeats.
     *
     * @return list<string>
     */
    public static function productIds(Order $order): array
    {
        $ids = [];
        foreach ($order->getAllItems() as $item) {
            $id = (int) $item->getProductId();
            if ($id > 0 && !in_array((string) $id, $ids, true)) {
                $ids[] = (string) $id;
            }
        }
        return array_slice($ids, 0, self::MAX_PRODUCTS);
    }

    public static function signature(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    /** Sends the notice for the products of an order. Never throws: returns whether the service accepted it. */
    public function send(Order $order): bool
    {
        try {
            $target = $this->url((int) $order->getStoreId());
            $ids = self::productIds($order);
            if ($target === '' || $ids === []) {
                return false;
            }
            $body = (string) json_encode(['product_ids' => $ids]);
            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::TIMEOUT_SECONDS);
            $curl->addHeader('Content-Type', 'application/json');
            $curl->addHeader(self::SIGNATURE_HEADER, self::signature($body, $this->secret->get()));
            $curl->post($target, $body);
            $status = (int) $curl->getStatus();
            if ($status >= 200 && $status < 300) {
                return true;
            }
            $this->logger->warning(sprintf(
                'IRIOS Media: the stock notice for order %s was answered with %d',
                (string) $order->getIncrementId(),
                $status
            ));
        } catch (\Throwable $e) {
            $this->logger->warning(sprintf(
                'IRIOS Media: the stock notice for order %s was not sent: %s',
                (string) $order->getIncrementId(),
                $e->getMessage()
            ));
        }
        return false;
    }

    /**
     * @inheritdoc
     */
    public function sync()
    {
        $target = $this->url((int) $this->storeManager->getStore()->getId());
        return [[
            'webhook_url' => $target !== '' ? $target : null,
            'webhook_secret' => $target !== '' ? $this->secret->get() : null,
        ]];
    }
}
