<?php

namespace App\Console\Commands;

use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\StockMovement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredReservations extends Command
{
    protected $signature = 'roomstock:release-expired-reservations';

    protected $description = 'Release stock reserved by expired unpaid orders';

    public function handle(): int
    {
        $ids = CustomerOrder::where('status', 'awaiting_payment')
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [
                'awaiting_upload',
                'awaiting_cash',
                'rejected',
                'pending',
                'expired',
                'cancelled',
                'failed',
            ]))
            ->whereNotNull('reserved_until')->where('reserved_until', '<=', now())
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $order = CustomerOrder::whereKey($id)->lockForUpdate()->with('items', 'payment')->first();
                if (! $order || $order->status !== 'awaiting_payment' ||
                    ! in_array($order->payment?->status, [
                        'awaiting_upload',
                        'awaiting_cash',
                        'rejected',
                        'pending',
                        'expired',
                        'cancelled',
                        'failed',
                    ], true) ||
                    ! $order->reserved_until || $order->reserved_until->isFuture()) {
                    return;
                }

                foreach ($order->items as $item) {
                    $inventory = Inventory::where('branch_id', $order->branch_id)
                        ->where('product_variant_id', $item->product_variant_id)->lockForUpdate()->firstOrFail();
                    $inventory->decrement('qty_reserved', $item->quantity);
                    StockMovement::create([
                        'branch_id' => $order->branch_id,
                        'product_variant_id' => $item->product_variant_id,
                        'type' => 'reservation_expired',
                        'quantity' => $item->quantity,
                        'reference_type' => CustomerOrder::class,
                        'reference_id' => $order->id,
                        'notes' => 'Reservasi berakhir untuk '.$order->order_number,
                        'created_at' => now(),
                    ]);
                }
                $order->update(['status' => 'cancelled', 'reserved_until' => null]);
                $order->payment?->update(['status' => 'expired']);
            });
        }

        $this->info($ids->count().' reservasi kedaluwarsa diproses.');

        return self::SUCCESS;
    }
}
