<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Cart;
use App\Models\Inventory;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(Request $request): View
    {
        $cart = $this->cart($request)->load('items.variant.product', 'items.variant.inventories.branch', 'items.branch');

        return view('customer.cart', [
            'cart' => $cart,
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'between:1,20'],
        ]);
        $variant = ProductVariant::with('product.categories')->where('is_active', true)->findOrFail($data['variant_id']);
        abort_unless($variant->product->is_active && $variant->product->hasActiveCategory(), 404);
        $cart = $this->cart($request);
        $inventory = Inventory::where('branch_id', $data['branch_id'])
            ->where('product_variant_id', $variant->id)
            ->first();
        $item = $cart->items()->where('product_variant_id', $variant->id)
            ->where('branch_id', $data['branch_id'])->first();
        $quantity = (int) ($item?->quantity ?? 0) + $data['quantity'];

        if ($quantity > 20) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah per varian di keranjang maksimal 20.']);
        }

        if (! $inventory || $inventory->qty_available < $quantity) {
            throw ValidationException::withMessages(['quantity' => 'Stok di cabang yang dipilih tidak mencukupi.']);
        }

        $cart->items()->updateOrCreate(
            ['product_variant_id' => $variant->id, 'branch_id' => $data['branch_id']],
            ['quantity' => $quantity],
        );

        return redirect()->route('cart.index')->with('success', 'Produk ditambahkan ke keranjang.');
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'between:1,20'],
        ]);
        $cart = $this->cart($request);

        DB::transaction(function () use ($cart, $item, $data): void {
            $cartItem = $cart->items()->whereKey($item)->lockForUpdate()->firstOrFail();
            $variant = $cartItem->variant()->with('product.categories')->firstOrFail();
            abort_unless($variant->is_active && $variant->product->is_active && $variant->product->hasActiveCategory(), 404);

            $duplicateItem = $cart->items()
                ->where('product_variant_id', $variant->id)
                ->where('branch_id', $data['branch_id'])
                ->where('id', '!=', $cartItem->id)
                ->lockForUpdate()
                ->first();
            $quantity = $data['quantity'] + (int) ($duplicateItem?->quantity ?? 0);

            if ($quantity > 20) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah per varian di keranjang maksimal 20.']);
            }

            $inventory = Inventory::where('branch_id', $data['branch_id'])
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();
            if (! $inventory || $inventory->qty_available < $quantity) {
                throw ValidationException::withMessages(['quantity' => 'Stok di cabang yang dipilih tidak mencukupi.']);
            }

            if ($duplicateItem) {
                $duplicateItem->update(['quantity' => $quantity]);
                $cartItem->delete();

                return;
            }

            $cartItem->update([
                'branch_id' => $data['branch_id'],
                'quantity' => $data['quantity'],
            ]);
        });

        return back()->with('success', 'Keranjang diperbarui otomatis.');
    }

    public function remove(Request $request, int $item): RedirectResponse
    {
        $this->cart($request)->items()->whereKey($item)->firstOrFail()->delete();

        return back()->with('success', 'Produk dihapus dari keranjang.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->cart($request)->items()->delete();

        return back()->with('success', 'Keranjang telah dikosongkan.');
    }

    private function cart(Request $request): Cart
    {
        return Cart::firstOrCreate(['user_id' => $request->user()->id]);
    }
}
