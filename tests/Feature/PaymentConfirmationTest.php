<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Order;
use App\Models\WebsiteUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A Razorpay payment books the dates, empties the cart and notifies the admins
 * exactly once, whether the webhook or the customer's browser reports it first.
 *
 * Runs on the in-memory SQLite test database with only the tables it needs.
 * Signatures are made here with test keys, so Razorpay is never called.
 */
class PaymentConfirmationTest extends TestCase
{
    private const WEBHOOK_SECRET = 'webhook-test-secret';
    private const KEY_SECRET     = 'key-test-secret';
    private const RZP_ORDER      = 'order_TEST123';

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        // Set here as well as in phpunit.xml, so a cached config can never
        // point these tests at the development database.
        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.razorpay.key'                => 'rzp_test_key',
            'services.razorpay.secret'             => self::KEY_SECRET,
            'services.razorpay.webhook_secret'     => self::WEBHOOK_SECRET,
        ]);
        DB::purge('sqlite');

        $this->createSchema();

        $this->userId = $this->row('website_users', ['name' => 'Customer', 'email' => 'customer@example.test', 'password' => 'x']);
        $this->row('users', ['name' => 'Admin A', 'email' => 'a@example.test', 'password' => 'x']);
        $this->row('users', ['name' => 'Admin B', 'email' => 'b@example.test', 'password' => 'x']);
        $this->row('users', ['name' => 'Left', 'email' => 'c@example.test', 'password' => 'x', 'is_active' => 0]);
    }

    public function test_webhook_alone_books_dates_clears_cart_and_notifies_admins(): void
    {
        $orderId = $this->order([11, 12]);

        $this->webhook('payment.captured')->assertOk()->assertJson(['status' => 'success']);

        $order = Order::find($orderId);
        $this->assertSame('PAID', $order->payment_status);
        $this->assertSame('pay_1', $order->payment_id);
        $this->assertSame([11, 12], $this->bookedMedia());
        $this->assertSame(0, $this->activeCart('NORMAL'));
        $this->assertSame(4, Notification::where('order_id', $orderId)->count());   // 2 active admins x 2 media
    }

    public function test_repeated_events_do_the_work_once(): void
    {
        $orderId = $this->order([11]);

        $this->webhook('payment.captured')->assertOk();
        $this->webhook('order.paid')->assertOk();
        $this->webhook('payment.captured')->assertOk();

        $this->assertSame([11], $this->bookedMedia());
        $this->assertSame(2, Notification::where('order_id', $orderId)->count());
    }

    public function test_browser_return_after_the_webhook_changes_nothing_more(): void
    {
        $orderId = $this->order([11]);
        $this->webhook('payment.captured')->assertOk();

        $this->browserReturn($orderId)->assertRedirect(route('dashboard.home'))->assertSessionMissing('order_id');

        $this->assertSame([11], $this->bookedMedia());
        $this->assertSame(2, Notification::where('order_id', $orderId)->count());
    }

    public function test_browser_return_before_the_webhook_still_confirms_the_order(): void
    {
        $orderId = $this->order([11]);

        $this->browserReturn($orderId)->assertRedirect(route('dashboard.home'));
        $this->webhook('payment.captured')->assertOk();

        $this->assertSame('PAID', Order::find($orderId)->payment_status);
        $this->assertSame([11], $this->bookedMedia());
        $this->assertSame(0, $this->activeCart('NORMAL'));
        $this->assertSame(2, Notification::where('order_id', $orderId)->count());
    }

    public function test_media_added_to_the_cart_later_is_kept(): void
    {
        $this->order([11]);
        $this->cartItem(99);

        $this->webhook('payment.captured')->assertOk();

        $this->assertSame([99], DB::table('cart_items')->where('status', 'ACTIVE')->pluck('media_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_campaign_order_closes_its_campaign_items(): void
    {
        $this->order([11], campaignId: 7);
        $this->cartItem(11, 'CAMPAIGN', 7);
        $this->cartItem(11, 'CAMPAIGN', 8);

        $this->webhook('order.paid')->assertOk();

        $this->assertSame([11], $this->bookedMedia());
        $this->assertSame(0, DB::table('cart_items')->where('campaign_id', 7)->where('status', 'ACTIVE')->count());
        $this->assertSame(1, DB::table('cart_items')->where('campaign_id', 8)->where('status', 'ACTIVE')->count());
    }

    public function test_a_removed_range_with_the_same_dates_does_not_hide_the_booking(): void
    {
        $this->order([11]);
        $this->row('media_booked_date', ['media_id' => 11, 'from_date' => '2027-01-01 00:00:00', 'to_date' => '2027-01-31 00:00:00', 'is_active' => 0, 'is_deleted' => 1]);

        $this->webhook('payment.captured')->assertOk();

        $this->assertSame([11], $this->bookedMedia());
    }

    public function test_a_wrong_signature_changes_nothing(): void
    {
        $orderId = $this->order([11]);

        $this->webhook('payment.captured', signature: 'wrong')->assertOk()->assertJson(['status' => 'error_logged']);

        $this->assertSame('PENDING', Order::find($orderId)->payment_status);
        $this->assertSame([], $this->bookedMedia());
    }

    public function test_a_failure_saves_nothing_and_asks_razorpay_to_retry(): void
    {
        $orderId = $this->order([11]);
        Schema::drop('notifications');

        $this->webhook('payment.captured')->assertStatus(500);

        $this->assertSame('PENDING', Order::find($orderId)->payment_status);
        $this->assertSame([], $this->bookedMedia());
        $this->assertSame(1, $this->activeCart('NORMAL'));
    }

    /* ============================ HELPERS ============================ */

    private function webhook(string $event, string $paymentId = 'pay_1', ?string $signature = null)
    {
        $payload = json_encode([
            'event'   => $event,
            'payload' => ['payment' => ['entity' => ['id' => $paymentId, 'order_id' => self::RZP_ORDER]]],
        ]);

        return $this->call('POST', 'http://localhost/payment/webhook/razorpay', server: [
            'CONTENT_TYPE'              => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $payload, self::WEBHOOK_SECRET),
        ], content: $payload);
    }

    private function browserReturn(int $orderId, string $paymentId = 'pay_1')
    {
        return $this->actingAs(WebsiteUser::find($this->userId), 'website')
            ->withSession(['order_id' => $orderId, 'razorpay_order_id' => self::RZP_ORDER])
            ->post('http://localhost/payment/success', [
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature'  => hash_hmac('sha256', self::RZP_ORDER . '|' . $paymentId, self::KEY_SECRET),
            ]);
    }

    /** A pending order for these media, 1–31 Jan 2027, with the same media in the cart. */
    private function order(array $mediaIds, ?int $campaignId = null): int
    {
        $orderId = $this->row('orders', [
            'user_id' => $this->userId, 'campaign_id' => $campaignId, 'order_no' => 'ORD-TEST-1',
            'total_amount' => 1000, 'gst_amount' => 180, 'grand_total' => 1180,
            'payment_status' => 'PENDING', 'payment_gateway_order_id' => self::RZP_ORDER,
        ]);
        foreach ($mediaIds as $mediaId) {
            $this->row('order_items', [
                'order_id' => $orderId, 'media_id' => $mediaId, 'price' => 1000, 'qty' => 1,
                'from_date' => '2027-01-01', 'to_date' => '2027-01-31',
            ]);
            if (!$campaignId) {
                $this->cartItem($mediaId);
            }
        }

        return $orderId;
    }

    private function cartItem(int $mediaId, string $type = 'NORMAL', ?int $campaignId = null): int
    {
        return $this->row('cart_items', [
            'user_id' => $this->userId, 'media_id' => $mediaId, 'campaign_id' => $campaignId, 'price' => 1000, 'cart_type' => $type,
        ]);
    }

    private function row(string $table, array $values): int
    {
        return DB::table($table)->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
    }

    /** Media ids with an active booked range, one entry per range. */
    private function bookedMedia(): array
    {
        return DB::table('media_booked_date')->where('is_active', 1)->where('is_deleted', 0)
            ->orderBy('media_id')->pluck('media_id')->map(fn ($id) => (int) $id)->all();
    }

    private function activeCart(string $type): int
    {
        return DB::table('cart_items')->where('cart_type', $type)->where('status', 'ACTIVE')->count();
    }

    /** The real migrations of the payment tables, on the in-memory database. */
    private function createSchema(): void
    {
        foreach ([
            '0001_01_01_000003_create_admin_users_table',
            '2025_11_22_000007_create_website_users_table',
            '2025_12_20_093419_create_cart_items_table',
            '2025_12_20_100012_create_orders_table',
            '2025_12_20_100426_create_order_items_table',
            '2025_12_20_102004_add_payment_id_to_orders_table',
            '2025_12_31_090343_create_media_booked_date_table',
            '2026_01_08_110742_create_notifications_table',
            '2026_01_22_063943_add_campaign_id_to_orders_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        // From the Vendor Inventory migration, which also touches tables not needed here.
        Schema::table('media_booked_date', function (Blueprint $table) {
            $table->string('status_type', 20)->default('booked');
            $table->string('source', 20)->default('order');
            $table->unsignedBigInteger('vendor_id')->nullable();
        });
    }
}
