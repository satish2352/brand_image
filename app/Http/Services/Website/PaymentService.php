<?php

namespace App\Http\Services\Website;

use App\Http\Repository\Website\PaymentRepository;
use App\Models\CartItem;
use App\Models\MediaBookedDate;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


class PaymentService
{
    public function __construct(
        protected PaymentRepository $repo
    ) {}

    public function getInvoicePayments($userId)
    {
        $data_output = $this->repo->getPaidCampaignInvoices($userId);
        return $data_output;
    }
    public function getInvoiceDetails($orderId)
    {
        $data_output = $this->repo->getInvoiceDetails($orderId);

        return $data_output;
    }

    /**
     * Everything that follows a verified payment: mark the order PAID, book the
     * dates, empty the cart of what was paid for and notify the admins.
     *
     * Razorpay reports one payment up to three times (the customer's browser
     * returning, payment.captured and order.paid), in any order. The row lock
     * makes the first one do the work and the others do nothing. It is all one
     * transaction, so an order is never PAID without its dates booked.
     *
     * Works from the order alone: the webhook has no customer session.
     *
     * @return bool true if this call confirmed the order, false if it already was
     */
    public function confirmPaid(int $orderId, string $paymentId): bool
    {
        return DB::transaction(function () use ($orderId, $paymentId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();

            if ($order->payment_status === 'PAID') {
                if ($order->payment_id !== $paymentId) {
                    Log::warning('Second payment received for an order already paid', [
                        'order_id'        => $order->id,
                        'payment_id'      => $order->payment_id,
                        'second_payment'  => $paymentId,
                    ]);
                }

                return false;
            }

            $order->update([
                'payment_status' => 'PAID',
                'payment_id'     => $paymentId,
            ]);

            $items = $order->items()->get();

            foreach ($items as $item) {
                // Active rows only: a removed range with the same dates must not
                // stand in for this booking.
                MediaBookedDate::firstOrCreate([
                    'media_id'   => $item->media_id,
                    'from_date'  => $item->from_date,
                    'to_date'    => $item->to_date,
                    'is_active'  => 1,
                    'is_deleted' => 0,
                ]);
            }

            $ordered = ['status' => 'ORDERED', 'is_active' => 0, 'is_deleted' => 1];

            // Only the media in this order: the webhook can arrive late, after
            // the customer has put something else in the cart.
            CartItem::where('user_id', $order->user_id)
                ->where('cart_type', 'NORMAL')
                ->where('status', 'ACTIVE')
                ->whereIn('media_id', $items->pluck('media_id'))
                ->update($ordered);

            if ($order->campaign_id) {
                CartItem::where('campaign_id', $order->campaign_id)
                    ->where('cart_type', 'CAMPAIGN')
                    ->update($ordered);
            }

            foreach (User::where('is_active', 1)->pluck('id') as $adminId) {
                foreach ($items as $item) {
                    Notification::create([
                        'user_id'  => $adminId,
                        'order_id' => $order->id,
                        'media_id' => $item->media_id,
                        'is_read'  => 0,
                    ]);
                }
            }

            return true;
        });
    }
}
