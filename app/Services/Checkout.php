<?php

namespace App\Services;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\SellerOrder;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Checkout
{
    public const MINUTES_TO_PAY = 60;

    public function __construct(private Inventory $inventory) {}

    /** Resumo do carrinho com preços e frete atuais do banco. */
    public function quote(User $user): array
    {
        $items = $user->cartItems()->with('variant.product.store', 'variant.product.images')->orderBy('id')->get();

        $lines = $items->map(fn (CartItem $item) => [
            'id' => $item->id,
            'variant_id' => $item->product_variant_id,
            'quantity' => $item->quantity,
            'product' => $item->variant->product->name,
            'slug' => $item->variant->product->slug,
            'variant' => $item->variant->name,
            'image' => $item->variant->product->images->first()?->url,
            'price_cents' => $item->variant->price_cents,
            'stock' => $item->variant->stock,
            'available' => $this->sellable($item->variant) && $item->variant->stock >= $item->quantity,
            'store_id' => $item->variant->product->store_id,
        ]);

        $stores = $items->map(fn (CartItem $item) => $item->variant->product->store)->unique('id')->map(fn ($store) => [
            'id' => $store->id,
            'name' => $store->name,
            'shipping_cents' => $store->shipping_cents,
            'shipping_days' => $store->shipping_days,
            'items' => $lines->where('store_id', $store->id)->values(),
        ])->values();

        $itemsCents = $lines->sum(fn ($line) => $line['price_cents'] * $line['quantity']);

        return [
            'stores' => $stores,
            'items_cents' => $itemsCents,
            'shipping_cents' => $stores->sum('shipping_cents'),
            'total_cents' => $itemsCents + $stores->sum('shipping_cents'),
            'available' => $lines->isNotEmpty() && $lines->every('available'),
        ];
    }

    /** Cria o pedido e reserva o estoque em uma única transação. */
    public function place(User $user, int $addressId, string $idempotencyKey, int $expectedTotal): Order
    {
        return DB::transaction(function () use ($user, $addressId, $idempotencyKey, $expectedTotal) {
            // Um fechamento por vez para cada cliente.
            User::lockForUpdate()->findOrFail($user->id);

            if ($existing = $user->orders()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            /** @var Address $address */
            $address = $user->addresses()->findOrFail($addressId);
            $cart = $user->cartItems()->get()->keyBy('product_variant_id');

            if ($cart->isEmpty()) {
                throw ValidationException::withMessages(['carrinho' => 'Seu carrinho está vazio.']);
            }

            // Bloqueio sempre na mesma ordem, para evitar impasse entre compras simultâneas.
            $variants = ProductVariant::whereIn('id', $cart->keys())->orderBy('id')->lockForUpdate()->get();
            $variants->load('product.store');

            foreach ($variants as $variant) {
                if (! $this->sellable($variant) || $variant->stock < $cart[$variant->id]->quantity) {
                    throw ValidationException::withMessages([
                        'carrinho' => "\"{$variant->product->name}\" não está mais disponível nessa quantidade.",
                    ]);
                }
                if ($variant->product->store->user_id === $user->id) {
                    throw ValidationException::withMessages(['carrinho' => 'Você não pode comprar da sua própria loja.']);
                }
            }

            $byStore = $variants->groupBy('product.store_id');
            $sumItems = fn (Collection $group) => $group->sum(fn ($v) => $v->price_cents * $cart[$v->id]->quantity);
            $items = $sumItems($variants);
            $shipping = $byStore->sum(fn (Collection $group) => $group->first()->product->store->shipping_cents);

            if ($items + $shipping !== $expectedTotal) {
                throw ValidationException::withMessages(['total' => 'O valor do pedido mudou. Revise o carrinho antes de continuar.']);
            }

            $order = Order::forceCreate([
                'user_id' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'status' => 'aguardando_pagamento',
                'shipping_address' => $address->only($address->getFillable()),
                'items_cents' => $items,
                'shipping_cents' => $shipping,
                'total_cents' => $items + $shipping,
                'expires_at' => now()->addMinutes(self::MINUTES_TO_PAY),
            ]);

            foreach ($byStore as $storeId => $group) {
                $store = $group->first()->product->store;
                $storeItems = $sumItems($group);

                $sellerOrder = SellerOrder::forceCreate([
                    'order_id' => $order->id,
                    'store_id' => $storeId,
                    'status' => 'aguardando_pagamento',
                    'items_cents' => $storeItems,
                    'shipping_cents' => $store->shipping_cents,
                    'commission_cents' => intdiv($storeItems * $store->commission_bps + 5000, 10000),
                ]);

                foreach ($group as $variant) {
                    $quantity = $cart[$variant->id]->quantity;
                    $sellerOrder->items()->forceCreate([
                        'product_variant_id' => $variant->id,
                        'product_name' => $variant->product->name,
                        'variant_name' => $variant->name,
                        'unit_price_cents' => $variant->price_cents,
                        'quantity' => $quantity,
                    ]);
                    $this->inventory->move($variant->id, -$quantity, 'reserva', $order->id, $user->id);
                }
            }

            $user->cartItems()->delete();
            app(OrderFlow::class)->record($order, 'aguardando_pagamento', userId: $user->id);

            return $order;
        }, attempts: 3);
    }

    private function sellable(ProductVariant $variant): bool
    {
        return $variant->active && $variant->product->status === 'ativo' && $variant->product->store->isApproved();
    }
}
