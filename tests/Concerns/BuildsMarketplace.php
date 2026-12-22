<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Inventory;
use Illuminate\Support\Str;

trait BuildsMarketplace
{
    protected function customer(): User
    {
        return User::factory()->create()->refresh();
    }

    protected function staff(Role $role): User
    {
        $user = $this->customer();
        $user->forceFill(['role' => $role, 'mfa_confirmed_at' => now()])->save();

        return $user;
    }

    protected function makeStore(string $status = 'aprovada', int $shipping = 1000): Store
    {
        $store = new Store(['name' => 'Loja '.Str::random(4), 'shipping_cents' => $shipping, 'shipping_days' => 5]);
        $store->forceFill([
            'user_id' => $this->customer()->id, 'slug' => Str::lower(Str::random(12)), 'status' => $status,
            'document' => '52998224725', 'document_hash' => hash('sha256', Str::random()), 'commission_bps' => 1000,
        ])->save();

        return $store;
    }

    protected function makeVariant(Store $store, int $price = 5000, int $stock = 10): ProductVariant
    {
        $name = 'Produto '.Str::random(5);
        $category = Category::first() ?? tap(new Category(['name' => 'Geral']), fn ($c) => $c->forceFill(['slug' => 'geral'])->save());
        $product = $store->products()->make(['name' => $name, 'description' => 'Descrição do produto', 'category_id' => $category->id]);
        $product->forceFill(['slug' => Str::slug($name), 'status' => 'ativo'])->save();
        $variant = $product->variants()->create(['name' => 'Padrão', 'price_cents' => $price]);
        app(Inventory::class)->move($variant->id, $stock, 'entrada');

        return $variant->refresh();
    }

    protected function makeAddress(User $user): int
    {
        return $user->addresses()->create([
            'recipient' => 'Ana', 'phone' => '61900000000', 'zip' => '70000000', 'street' => 'Rua A', 'number' => '1',
            'district' => 'Centro', 'city' => 'Brasília', 'state' => 'DF',
        ])->id;
    }

    /** @param array<int, int> $items variação => quantidade */
    protected function placeOrder(User $user, array $items): Order
    {
        foreach ($items as $variantId => $quantity) {
            $user->cartItems()->create(['product_variant_id' => $variantId, 'quantity' => $quantity]);
        }
        $total = $this->actingAs($user)->getJson('/v1/carrinho')->assertOk()->json('data.total_cents');
        $id = $this->postJson('/v1/pedidos', [
            'address_id' => $this->makeAddress($user), 'idempotency_key' => (string) Str::uuid(), 'total_cents' => $total,
        ])->assertCreated()->json('data.id');

        return Order::findOrFail($id);
    }

    protected function payOrder(Order $order): void
    {
        $this->actingAs($order->user)->postJson("/v1/dev/pedidos/{$order->id}/pagar")->assertOk();
    }

    protected function confirmedPassword(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }
}
