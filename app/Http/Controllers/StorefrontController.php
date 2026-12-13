<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Wishlist;
use App\Rules\IndonesianMobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function home(): View
    {
        $branches = Branch::with(['inventories.variant.product.category'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
        foreach ($branches as $branch) {
            $branch->setAttribute(
                'available_stock',
                $branch->inventories
                    ->filter(fn ($inventory) => $inventory->variant?->is_active
                        && $inventory->variant?->product?->is_active
                        && $inventory->variant?->product?->category?->is_active)
                    ->sum(fn ($inventory) => $inventory->qty_available)
            );
        }

        return view('guest.home', [
            'products' => Product::with(['category', 'variants.inventories.branch'])
                ->where('is_active', true)->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->latest()->take(8)->get(),
            'categories' => Category::where('is_active', true)->orderBy('id')->get(),
            'branches' => $branches,
        ]);
    }

    public function catalog(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'exists:branches,id'],
            'sort' => ['nullable', 'in:featured,price-asc,price-desc,stock-desc'],
        ]);
        $sort = $filters['sort'] ?? 'featured';
        $products = Product::with(['category', 'variants.inventories.branch'])
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($filters): void {
                $query->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('brand', 'like', '%'.$filters['q'].'%')
                    ->orWhereHas('variants', fn ($variants) => $variants->where('sku', 'like', '%'.$filters['q'].'%'));
            }))
            ->when($request->filled('category'), fn ($query) => $query->whereHas('category', fn ($category) => $category->where('slug', $filters['category'])))
            ->when($request->filled('branch'), fn ($query) => $query->whereHas(
                'variants.inventories',
                fn ($inventory) => $inventory->where('branch_id', $filters['branch'])->whereRaw('qty_on_hand > qty_reserved')
            ))
            ->when($sort === 'price-asc', fn ($query) => $query->orderBy('price'))
            ->when($sort === 'price-desc', fn ($query) => $query->orderByDesc('price'))
            ->when($sort === 'stock-desc', fn ($query) => $query->orderByDesc(
                ProductVariant::query()
                    ->join('inventories', 'inventories.product_variant_id', '=', 'product_variants.id')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->when($request->filled('branch'), fn ($stock) => $stock->where('inventories.branch_id', $filters['branch']))
                    ->selectRaw('coalesce(sum(inventories.qty_on_hand - inventories.qty_reserved), 0)')
            ))
            ->when($sort === 'featured', fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        return view('guest.catalog', [
            'products' => $products,
            'categories' => Category::where('is_active', true)->orderBy('id')->get(),
            'branches' => Branch::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function about(): View
    {
        return view('guest.about', [
            'branches' => Branch::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function product(Product $product): View
    {
        abort_unless($product->is_active && $product->category()->where('is_active', true)->exists(), 404);
        $product->load(['category', 'variants.inventories.branch', 'reviews.user']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get();

        return view('guest.product', compact('product', 'branches'));
    }

    public function orders(Request $request): View
    {
        return view('customer.orders', [
            'orders' => CustomerOrder::with(['branch', 'items', 'payment'])
                ->where('user_id', $request->user()->id)
                ->latest()->paginate(10),
        ]);
    }

    public function wishlist(Request $request): View
    {
        $wishlist = Wishlist::firstOrCreate(['user_id' => $request->user()->id]);

        return view('customer.wishlist', [
            'products' => $wishlist->products()->with(['category', 'variants.inventories.branch'])->latest()->paginate(12),
        ]);
    }

    public function profile(Request $request): View
    {
        return view('customer.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
            'phone' => ['nullable', 'string', new IndonesianMobileNumber],
            'address' => ['nullable', 'string', 'max:1000'],
            'current_password' => ['required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);
        $attributes = Arr::only($data, ['name', 'email', 'phone', 'address']);
        if (! empty($data['password'])) {
            $attributes['password'] = $data['password'];
        }
        $request->user()->update($attributes);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function toggleWishlist(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->is_active && $product->category()->where('is_active', true)->exists(), 404);
        $wishlist = Wishlist::firstOrCreate(['user_id' => $request->user()->id]);
        $wishlist->products()->toggle($product->id);

        return back()->with('success', 'Daftar favorit berhasil diperbarui.');
    }

    public function review(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:1500'],
        ]);
        $variantIds = $product->variants()->select('id');
        $order = CustomerOrder::whereKey($data['order_id'])
            ->where('user_id', $request->user()->id)
            ->where('status', 'completed')
            ->whereHas('items', fn ($items) => $items->whereIn('product_variant_id', $variantIds))
            ->firstOrFail();

        Review::updateOrCreate(
            ['user_id' => $request->user()->id, 'product_id' => $product->id, 'order_id' => $order->id],
            ['rating' => $data['rating'], 'body' => $data['body'] ?? null]
        );

        return back()->with('success', 'Terima kasih atas ulasan Anda.');
    }

    public function confirmReceipt(Request $request, CustomerOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id && $order->status === 'shipped', 404);
        $order->update(['status' => 'completed', 'completed_at' => now()]);

        return back()->with('success', 'Pesanan telah dikonfirmasi diterima.');
    }
}
