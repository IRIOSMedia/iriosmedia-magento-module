<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Feed;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Payment\Model\MethodInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * What the sync service is given for an order. The store hashes the identifiers itself and only when the shopper
 * consented: an email address or a phone number must never leave the store in the clear.
 */
class FeedTest extends TestCase
{
    private const EMAIL = ' Feed.Test@Example.com ';
    private const PHONE = '600 123 456';
    private const UID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    /** @param array<string, mixed> $data overrides of the order's own fields */
    private function orderData(bool $consent, array $data = [], array $items = []): array
    {
        return $this->feed($this->order($consent, $data, $items))->order(7752)[0]['data'];
    }

    /** @param array<string, mixed> $data overrides of the order's own fields */
    private function order(bool $consent, array $data = [], array $items = [], ?Payment $payment = null): Order
    {
        $billing = $this->createMock(OrderAddressInterface::class);
        $billing->method('getTelephone')->willReturn(self::PHONE);
        $billing->method('getCountryId')->willReturn('ES');
        $billing->method('getRegionCode')->willReturn('CA');
        $billing->method('getPostcode')->willReturn('11001');

        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
            ->onlyMethods(['getBillingAddress', 'getAllVisibleItems', 'getPayment'])->getMock();
        $order->method('getBillingAddress')->willReturn($billing);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getAllVisibleItems')->willReturn($items);
        $order->setData($data + [
            'entity_id' => 7752,
            'increment_id' => '000007752',
            'created_at' => '2026-11-11 14:48:16',
            'updated_at' => '2026-11-11 14:50:00',
            'state' => Order::STATE_PROCESSING,
            'customer_id' => 5,
            'customer_is_guest' => 0,
            'customer_email' => self::EMAIL,
            'order_currency_code' => 'EUR',
            'grand_total' => 49.9,
            'subtotal' => 41.24,
            'tax_amount' => 8.66,
            'shipping_incl_tax' => 4.13,
            'discount_amount' => -5.5,
            'irios_media_consent' => $consent ? 1 : 0,
            'irios_media_uid' => $consent ? self::UID : null,
        ]);
        return $order;
    }

    private function feed(?Order $order, array $rows = [], ?Sensitivity $sensitivity = null): Feed
    {
        $select = $this->createMock(Select::class);
        $select->method('joinLeft')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('limit')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $collection = $this->createMock(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getFirstItem')->willReturn($order ?? new \Magento\Framework\DataObject());
        $collection->method('getItems')->willReturn($rows);

        $orders = $this->createMock(OrderCollectionFactory::class);
        $orders->method('create')->willReturn($collection);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('ES');

        return new Feed(
            $orders,
            $this->createMock(CustomerRepositoryInterface::class),
            $this->createMock(ResourceConnection::class),
            $storeManager,
            $scopeConfig,
            $sensitivity ?? $this->createMock(Sensitivity::class),
            $this->createMock(Settings::class)
        );
    }

    private function item(array $data, ?Item $child = null): Item
    {
        $item = $this->createMock(Item::class);
        foreach ($data as $method => $value) {
            $item->method($method)->willReturn($value);
        }
        $item->method('getChildrenItems')->willReturn($child ? [$child] : []);
        return $item;
    }

    public function testOrdersComeFromEveryStoreViewOfTheWebsiteWithTheSameIriosStore(): void
    {
        // One store view per language under the same IRIOS Media store: 1 (current) and 2. Store view 3 is another
        // IRIOS store, 4 another website and 5 has IRIOS Media turned off
        $views = [];
        foreach ([1 => 1, 2 => 1, 3 => 1, 4 => 2, 5 => 1] as $id => $website) {
            $view = $this->createMock(Store::class);
            $view->method('getId')->willReturn($id);
            $view->method('getWebsiteId')->willReturn($website);
            $views[$id] = $view;
        }
        $settings = $this->createMock(Settings::class);
        $settings->method('get')->willReturnCallback(static fn (?int $id) => [
            1 => ['configured' => true, 'storeId' => 36],
            2 => ['configured' => true, 'storeId' => 36],
            3 => ['configured' => true, 'storeId' => 99],
            4 => ['configured' => true, 'storeId' => 36],
            5 => ['configured' => false, 'storeId' => 36],
        ][$id]);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($views[1]);
        $storeManager->method('getStores')->willReturn($views);

        $filters = [];
        $select = $this->createMock(Select::class);
        $select->method('joinLeft')->willReturnSelf();
        $collection = $this->createMock(Collection::class);
        $collection->method('addFieldToFilter')->willReturnCallback(
            function (string $field, $condition) use (&$filters, $collection) {
                $filters[$field] = $condition;
                return $collection;
            }
        );
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getFirstItem')->willReturn($this->order(false));
        $orders = $this->createMock(OrderCollectionFactory::class);
        $orders->method('create')->willReturn($collection);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('ES');

        (new Feed(
            $orders,
            $this->createMock(CustomerRepositoryInterface::class),
            $this->createMock(ResourceConnection::class),
            $storeManager,
            $scopeConfig,
            $this->createMock(Sensitivity::class),
            $settings
        ))->order(7752);

        $this->assertSame(['in' => [1, 2]], $filters['main_table.store_id']);
    }

    public function testAnOrderWithConsentCarriesItsIdentifiersHashedAndNoPersonalDataInTheClear(): void
    {
        $data = $this->orderData(true);

        $this->assertTrue($data['consent']);
        $this->assertSame('5', $data['customer_id']);
        $this->assertSame([
            'crm' => '5',
            'email_sha256' => hash('sha256', 'feed.test@example.com'),
            'phone_sha256' => hash('sha256', '+34600123456'),
            'browser_id' => self::UID,
        ], $data['uids']);
        $this->assertSame(['country' => 'ES', 'region' => 'CA', 'postcode' => '11001'], $data['address']);

        $json = json_encode($data);
        $this->assertStringNotContainsStringIgnoringCase('example.com', $json);
        $this->assertStringNotContainsString('600 123 456', $json);
        $this->assertStringNotContainsString('600123456', $json);
    }

    public function testAnOrderWithoutConsentCarriesNoIdentifiersAtAll(): void
    {
        $data = $this->orderData(false);

        $this->assertFalse($data['consent']);
        $this->assertNull($data['uids']);
        $this->assertNull($data['address']);
        $this->assertNull($data['customer_id']);
        // What the order is worth is not personal: it is still sent
        $this->assertSame('49.90', $data['total']);
        $this->assertSame('000007752', $data['number']);
    }

    /** A guest has no customer record to join: there is no CRM uid, only the hashes of what they typed. */
    public function testAGuestOrderHasNoCrmUid(): void
    {
        $uids = $this->orderData(true, ['customer_is_guest' => 1])['uids'];

        $this->assertArrayNotHasKey('crm', $uids);
        $this->assertSame(hash('sha256', 'feed.test@example.com'), $uids['email_sha256']);
    }

    public function testOnlyAWellFormedBrowserIdIsSent(): void
    {
        $this->assertArrayNotHasKey('browser_id', $this->orderData(true, ['irios_media_uid' => 'fc:' . self::UID])['uids']);
        $this->assertArrayNotHasKey('browser_id', $this->orderData(true, ['irios_media_uid' => ''])['uids']);
        $this->assertArrayNotHasKey('browser_id', $this->orderData(true, ['irios_media_uid' => 12345])['uids']);
    }

    public function testAmountsAreSentWithTwoDecimalsAndTheDiscountAsAPositiveAmount(): void
    {
        $data = $this->orderData(true, ['grand_total' => 49.9, 'tax_amount' => 0, 'discount_amount' => -5.5]);

        $this->assertSame('49.90', $data['total']);
        $this->assertSame('41.24', $data['subtotal']);
        $this->assertSame('0.00', $data['tax']);
        $this->assertSame('4.13', $data['shipping']);
        $this->assertSame('5.50', $data['discount']);
        $this->assertSame('EUR', $data['currency']);
    }

    public function testDatesAreSentAsUtcIso8601(): void
    {
        $data = $this->orderData(true);

        $this->assertSame('2026-11-11T14:48:16Z', $data['created_at']);
        $this->assertSame('2026-11-11T14:50:00Z', $data['updated_at']);
    }

    /** The unit price before and after the line's discounts, so the service never has to divide by the quantity. */
    public function testALineCarriesTheUnitPriceBeforeAndAfterItsDiscounts(): void
    {
        $line = $this->orderData(true, [], [$this->item([
            'getQtyOrdered' => 2.0,
            'getProductId' => 12,
            'getProductType' => 'simple',
            'getSku' => 'MH01',
            'getPriceInclTax' => 20.0,
            'getRowTotalInclTax' => 40.0,
            'getDiscountAmount' => 10.0,
        ])])['items'][0];

        $this->assertSame([
            'product_id' => '12',
            'parent_id' => null,
            'sku' => 'MH01',
            'quantity' => 2,
            'price' => '20.00',
            'price_after_discounts' => '15.00',
            'price_excl_tax' => '0.00',
            'price_incl_tax' => '20.00',
            'row_total_excl_tax' => '0.00',
            'row_total_incl_tax' => '40.00',
            'row_discount_excl_tax' => '10.00',
            'row_tax' => '0.00',
        ], $line);
    }

    /**
     * 21 % VAT, prices with tax, a 10 % discount applied on prices including tax: Magento keeps the discount with its
     * tax (12.10) and that tax apart (2.10). The line gives its amounts with and without tax.
     */
    public function testALineCarriesItsAmountsWithAndWithoutTax(): void
    {
        $line = $this->orderData(true, [], [$this->item([
            'getQtyOrdered' => 1.0,
            'getProductId' => 12,
            'getProductType' => 'simple',
            'getSku' => 'MH01',
            'getPrice' => 100.0,
            'getPriceInclTax' => 121.0,
            'getRowTotal' => 100.0,
            'getRowTotalInclTax' => 121.0,
            'getDiscountAmount' => 12.1,
            'getDiscountTaxCompensationAmount' => 2.1,
            'getTaxAmount' => 18.9,
        ])])['items'][0];

        $this->assertSame('100.00', $line['price_excl_tax']);
        $this->assertSame('121.00', $line['price_incl_tax']);
        $this->assertSame('100.00', $line['row_total_excl_tax']);
        $this->assertSame('121.00', $line['row_total_incl_tax']);
        $this->assertSame('10.00', $line['row_discount_excl_tax']);
        $this->assertSame('18.90', $line['row_tax']);
    }

    /**
     * The amounts IRIOS Media asks for, all without tax but the tax: subtotal - discount + shipping + tax = total,
     * whether the store applies discounts on prices with or without tax.
     *
     * @dataProvider discountModes
     */
    public function testTheOrderAmountsWithoutTaxAddUpToTheTotal(array $amounts, string $discountExclTax): void
    {
        $data = $this->orderData(true, $amounts + [
            'subtotal' => 100.0,
            'subtotal_incl_tax' => 121.0,
            'shipping_amount' => 5.0,
            'shipping_tax_amount' => 1.05,
            'shipping_incl_tax' => 6.05,
        ]);

        $this->assertSame('100.00', $data['subtotal_excl_tax']);
        $this->assertSame('121.00', $data['subtotal_incl_tax']);
        $this->assertSame('5.00', $data['shipping_excl_tax']);
        $this->assertSame('1.05', $data['shipping_tax']);
        $this->assertSame('6.05', $data['shipping']);
        $this->assertSame($discountExclTax, $data['discount_excl_tax']);
        $this->assertSame(
            $data['total'],
            number_format(
                (float) $data['subtotal_excl_tax'] - (float) $data['discount_excl_tax']
                + (float) $data['shipping_excl_tax'] + (float) $data['tax'],
                2,
                '.',
                ''
            )
        );
    }

    public static function discountModes(): array
    {
        return [
            // 10 % of 121 with tax: 12.10, of which 2.10 is tax; tax 18.90 + 1.05; 100 + 5 + 19.95 + 2.10 - 12.10
            'discount on prices including tax' => [
                ['discount_amount' => -12.1, 'discount_tax_compensation_amount' => 2.1, 'tax_amount' => 19.95, 'grand_total' => 114.95],
                '10.00',
            ],
            // 10 % of 100 without tax; tax 18.90 + 1.05; 100 + 5 + 19.95 - 10
            'discount on prices excluding tax' => [
                ['discount_amount' => -10.0, 'discount_tax_compensation_amount' => 0, 'tax_amount' => 19.95, 'grand_total' => 114.95],
                '10.00',
            ],
            // A free-shipping discount on shipping with tax: its tax is kept apart too
            'discount on shipping including tax' => [
                [
                    'discount_amount' => -6.05, 'discount_tax_compensation_amount' => 0,
                    'shipping_discount_tax_compensation_amount' => 1.05, 'tax_amount' => 21.0, 'grand_total' => 121.0,
                ],
                '5.00',
            ],
        ];
    }

    /** The fields the sync service already reads stay as they were. */
    public function testTheExistingAmountsAreKept(): void
    {
        $data = $this->orderData(true, ['discount_amount' => -12.1, 'discount_tax_compensation_amount' => 2.1]);

        $this->assertSame('12.10', $data['discount']);
        $this->assertSame('41.24', $data['subtotal']);
        $this->assertSame('4.13', $data['shipping']);
        $this->assertSame('8.66', $data['tax']);
        $this->assertSame('49.90', $data['total']);
    }

    private function payment(?string $keptTitle, ?string $currentTitle, string $code = 'checkmo'): Payment
    {
        $payment = $this->getMockBuilder(Payment::class)->disableOriginalConstructor()
            ->onlyMethods(['getAdditionalInformation', 'getMethodInstance', 'getMethod'])->getMock();
        $payment->method('getAdditionalInformation')->willReturnCallback(
            fn($key = null) => $key === 'method_title' ? $keptTitle : []
        );
        if ($currentTitle === null) {
            $payment->method('getMethodInstance')->willThrowException(new \RuntimeException('not installed'));
        } else {
            $method = $this->createMock(MethodInterface::class);
            $method->method('getTitle')->willReturn($currentTitle);
            $payment->method('getMethodInstance')->willReturn($method);
        }
        $payment->method('getMethod')->willReturn($code);
        return $payment;
    }

    private function orderWith(?Payment $payment, array $data = []): array
    {
        return $this->feed($this->order(false, $data, [], $payment))->order(7752)[0]['data'];
    }

    /** The payment and shipping methods go by the names the shopper saw at the checkout. */
    public function testAnOrderCarriesItsPaymentAndShippingMethods(): void
    {
        $data = $this->orderWith(
            $this->payment('Check / Money order', 'Pay by check'),
            ['shipping_description' => 'Flat Rate - Fixed']
        );

        $this->assertSame('Check / Money order', $data['payment_method']);
        $this->assertSame('Flat Rate - Fixed', $data['shipping_method']);
    }

    public function testWithoutAKeptTitleThePaymentMethodGoesByItsCurrentTitleOrItsCode(): void
    {
        $this->assertSame('Pay by check', $this->orderWith($this->payment(null, 'Pay by check'))['payment_method']);
        $this->assertSame('checkmo', $this->orderWith($this->payment('', null))['payment_method']);
    }

    public function testAnOrderWithoutPaymentOrShippingSendsThemAsNull(): void
    {
        $data = $this->orderWith(null, ['shipping_description' => ' ']);

        $this->assertNull($data['payment_method']);
        $this->assertNull($data['shipping_method']);
    }

    /** IRIOS Media counts the variant that was bought, not the configurable that was clicked. */
    public function testAConfigurableLineIsSentAsItsVariantWithTheConfigurableAsParent(): void
    {
        $child = $this->item(['getProductId' => 34]);
        $line = $this->orderData(true, [], [$this->item([
            'getQtyOrdered' => 1.0,
            'getProductId' => 12,
            'getProductType' => 'configurable',
            'getSku' => 'WJ01',
            'getPriceInclTax' => 33.0,
            'getRowTotalInclTax' => 33.0,
            'getDiscountAmount' => 0.0,
        ], $child)])['items'][0];

        $this->assertSame('34', $line['product_id']);
        $this->assertSame('12', $line['parent_id']);
    }

    public function testALineWithoutQuantityIsNotSent(): void
    {
        $items = $this->orderData(true, [], [$this->item([
            'getQtyOrdered' => 0.0,
            'getProductId' => 12,
            'getProductType' => 'simple',
        ])])['items'];

        $this->assertSame([], $items);
    }

    /** The endpoint answers for paid orders of this store view only: anything else is simply not there. */
    public function testAnOrderThatIsNotAPaidOrderOfThisStoreViewIsNotFound(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->feed(null)->order(999);
    }

    /**
     * Sensitive categories 5 (and everything under it): product 34 is in 1/2/5/9, product 12 in 1/2/8, product 40 in no
     * category, and product 77 no longer exists.
     */
    private function sensitivity(): Sensitivity
    {
        $sensitivity = $this->getMockBuilder(Sensitivity::class)->disableOriginalConstructor()
            ->onlyMethods(['categoryIds', 'productPaths'])->getMock();
        $sensitivity->method('categoryIds')->willReturn([5]);
        $paths = [34 => ['1/2/5/9'], 12 => ['1/2/8'], 40 => []];
        $sensitivity->method('productPaths')->willReturnCallback(
            static fn (array $ids) => array_intersect_key($paths, array_flip($ids))
        );
        return $sensitivity;
    }

    private function simpleLine(int $productId): Item
    {
        return $this->item(['getQtyOrdered' => 1.0, 'getProductId' => $productId, 'getProductType' => 'simple',
            'getPriceInclTax' => 10.0, 'getRowTotalInclTax' => 10.0, 'getDiscountAmount' => 0.0]);
    }

    /** A purchase of a health product must never reach IRIOS Media: for the sync service that order does not exist. */
    public function testAnOrderWithASensitiveProductIsNotFound(): void
    {
        $order = $this->order(true, [], [$this->simpleLine(12), $this->simpleLine(34)]);
        $this->expectException(NoSuchEntityException::class);
        $this->feed($order, [], $this->sensitivity())->order(7752);
    }

    public function testAnOrderWithoutSensitiveProductsIsSentWhole(): void
    {
        $order = $this->order(true, [], [$this->simpleLine(12), $this->simpleLine(40)]);
        $data = $this->feed($order, [], $this->sensitivity())->order(7752)[0]['data'];
        $this->assertSame(['12', '40'], array_column($data['items'], 'product_id'));
    }

    /** The variant bought counts, and so does its configurable: either one in a sensitive category is enough. */
    public function testAConfigurableWhoseVariantIsSensitiveLeavesTheOrderOut(): void
    {
        $line = $this->item([
            'getQtyOrdered' => 1.0, 'getProductId' => 12, 'getProductType' => 'configurable',
            'getPriceInclTax' => 10.0, 'getRowTotalInclTax' => 10.0, 'getDiscountAmount' => 0.0,
        ], $this->item(['getProductId' => 34]));
        $this->expectException(NoSuchEntityException::class);
        $this->feed($this->order(true, [], [$line]), [], $this->sensitivity())->order(7752);
    }

    /** A product that no longer exists cannot be checked: in doubt, the order is left out. */
    public function testAnOrderWithAProductThatCannotBeCheckedIsLeftOut(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->feed($this->order(true, [], [$this->simpleLine(77)]), [], $this->sensitivity())->order(7752);
    }

    /** The list leaves the order out, and the cursor still goes after it: it is not read again on the next page. */
    public function testTheOrdersListLeavesOutSensitiveOrdersAndKeepsItsCursor(): void
    {
        $rows = [
            $this->order(true, ['entity_id' => 1, 'updated_at' => '2026-11-11 10:00:00'], [$this->simpleLine(12)]),
            $this->order(true, ['entity_id' => 2, 'updated_at' => '2026-11-11 11:00:00'], [$this->simpleLine(34)]),
            $this->order(true, ['entity_id' => 3, 'updated_at' => '2026-11-11 12:00:00'], [$this->simpleLine(40)]),
        ];
        $page = $this->feed(null, $rows, $this->sensitivity())->orders(null, null, 2)[0];

        $this->assertSame(['1'], array_column($page['data'], 'id'));
        $this->assertSame(
            rtrim(strtr(base64_encode('2026-11-11 11:00:00|2'), '+/', '-_'), '='),
            $page['next_cursor']
        );
    }

    public function testWithoutSensitiveCategoriesNothingIsLeftOut(): void
    {
        $order = $this->order(true, [], [$this->simpleLine(77)]);
        $this->assertSame('7752', $this->feed($order)->order(7752)[0]['data']['id']);
    }
}
