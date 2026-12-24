<?php

namespace App\Services;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Checkout
{
    public const MINUTES_TO_PAY = 60;

    /** Pedido sem pagamento prende o estoque: sem estes limites, uma conta só deixaria a loja sem nada para vender. */
    private const MAX_OPEN = 3;

    private const MAX_UNPAID_PER_DAY = 6;

    public function __construct(private Inventory $inventory) {}

    /** Resumo do carrinho com preços, cupom e entrega atuais do banco. */
    public function quote(User $user, ?string $couponCode = null, ?int $addressId = null, ?int $shippingId = null): array
    {
        $lines = $user->cartItems()->with('variant.product.images')->orderBy('id')->get()->map(fn (CartItem $item) => [
            'id' => $item->id,
            'variant_id' => $item->product_variant_id,
            'quantity' => $item->quantity,
            'product' => $item->variant->product->name,
            'slug' => $item->variant->product->slug,
            'variant' => $item->variant->name,
            'image' => $item->variant->product->images->first()?->url,
            'price_cents' => $item->variant->currentPrice(),
            'stock' => $item->variant->stock,
            'available' => $this->sellable($item->variant) && $item->variant->stock >= $item->quantity,
        ]);
        $items = $lines->sum(fn ($line) => $line['price_cents'] * $line['quantity']);

        $options = collect();
        if ($addressId !== null) {
            $state = $user->addresses()->findOrFail($addressId)->state;
            $options = ShippingMethod::where('active', true)->orderBy('price_cents')->get()
                ->filter(fn (ShippingMethod $method) => $method->serves($state))
                ->map(fn (ShippingMethod $method) => [
                    'id' => $method->id, 'name' => $method->name, 'days' => $method->days, 'price_cents' => $method->priceFor($items),
                ])->values();
        }
        $shipping = $options->firstWhere('id', $shippingId)['price_cents'] ?? null;

        $coupon = $this->findCoupon($couponCode);
        $couponError = filled($couponCode) ? ($coupon ? $coupon->problemFor($user, $items) : 'Cupom não encontrado.') : null;
        $discount = $coupon && ! $couponError ? $coupon->discount($items, $shipping ?? 0) : 0;

        return [
            'items' => $lines,
            'items_cents' => $items,
            'shipping_options' => $options,
            'shipping_cents' => $shipping,
            'coupon_error' => $couponError,
            'coupon_needs_cpf' => $couponError === Coupon::NEEDS_CPF,
            'discount_cents' => $discount,
            'total_cents' => $items + ($shipping ?? 0) - $discount,
            'available' => $lines->isNotEmpty() && $lines->every('available'),
        ];
    }

    /** Cria o pedido e reserva o estoque em uma única transação. */
    public function place(User $user, int $addressId, int $shippingId, ?string $couponCode, string $idempotencyKey, int $expectedTotal): Order
    {
        return DB::transaction(function () use ($user, $addressId, $shippingId, $couponCode, $idempotencyKey, $expectedTotal) {
            // Um fechamento por vez para cada cliente.
            $user = User::lockForUpdate()->findOrFail($user->id);

            if ($existing = $user->orders()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            $this->limitUnpaid($user);

            /** @var Address $address */
            $address = $user->addresses()->findOrFail($addressId);
            $cart = $user->cartItems()->get()->keyBy('product_variant_id');

            if ($cart->isEmpty()) {
                $this->fail('carrinho', 'Seu carrinho está vazio.');
            }

            $method = ShippingMethod::find($shippingId);
            if (! $method?->serves($address->state)) {
                $this->fail('entrega', 'Escolha uma forma de entrega disponível para o endereço.');
            }

            // Bloqueio sempre na mesma ordem, para evitar impasse entre compras simultâneas.
            $coupon = filled($couponCode) ? $this->findCoupon($couponCode, lock: true) : null;
            $variants = ProductVariant::whereIn('id', $cart->keys())->orderBy('id')->lockForUpdate()->get();
            $variants->load('product');

            foreach ($variants as $variant) {
                if (! $this->sellable($variant) || $variant->stock < $cart[$variant->id]->quantity) {
                    $this->fail('carrinho', "\"{$variant->product->name}\" não está mais disponível nessa quantidade.");
                }
            }

            $items = $variants->sum(fn ($v) => $v->currentPrice() * $cart[$v->id]->quantity);
            $shipping = $method->priceFor($items);
            $discount = 0;

            if (filled($couponCode)) {
                if ($problem = $coupon ? $coupon->problemFor($user, $items, lock: true) : 'Cupom não encontrado.') {
                    $this->fail('cupom', $problem);
                }
                $discount = $coupon->discount($items, $shipping);
                $coupon->increment('uses');
            }

            $total = $items + $shipping - $discount;
            if ($total !== $expectedTotal) {
                $this->fail('total', 'O valor do pedido mudou. Revise o carrinho antes de continuar.');
            }
            if ($total < 100) {
                $this->fail('total', 'O valor mínimo para pagamento é R$ 1,00.');
            }

            $order = Order::forceCreate([
                'user_id' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'status' => 'aguardando_pagamento',
                'shipping_address' => $address->only($address->getFillable()),
                'coupon_id' => $coupon?->id,
                'coupon_cpf_hash' => $coupon ? Cpf::digest($user->cpf) : null,
                'items_cents' => $items,
                'discount_cents' => $discount,
                'shipping_cents' => $shipping,
                'total_cents' => $total,
                'shipping_method' => $method->name,
                'shipping_days' => $method->days,
                'expires_at' => now()->addMinutes(self::MINUTES_TO_PAY),
            ]);

            foreach ($variants as $variant) {
                $quantity = $cart[$variant->id]->quantity;
                $order->items()->forceCreate([
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'unit_price_cents' => $variant->currentPrice(),
                    'unit_cost_cents' => $variant->cost_cents,
                    'quantity' => $quantity,
                ]);
                $this->inventory->move($variant->id, -$quantity, 'reserva', $order->id, $user->id);
            }

            $user->cartItems()->delete();
            app(OrderFlow::class)->record($order, 'aguardando_pagamento', $user->id);

            return $order;
        }, attempts: 3);
    }

    private function limitUnpaid(User $user): void
    {
        if ($user->orders()->where('status', 'aguardando_pagamento')->count() >= self::MAX_OPEN) {
            $this->fail('pedidos', 'Você já tem '.self::MAX_OPEN.' pedidos esperando pagamento. Pague ou cancele um deles antes de fazer outro.');
        }
        if ($user->orders()->whereNull('paid_at')->where('created_at', '>', now()->subDay())->count() >= self::MAX_UNPAID_PER_DAY) {
            $this->fail('pedidos', 'Você fez muitos pedidos sem pagar hoje. Tente de novo amanhã ou fale com o atendimento.');
        }
    }

    private function sellable(ProductVariant $variant): bool
    {
        return $variant->active && $variant->product->status === 'ativo';
    }

    private function findCoupon(?string $code, bool $lock = false): ?Coupon
    {
        return blank($code) ? null : Coupon::where('code', Str::upper(trim($code)))->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
