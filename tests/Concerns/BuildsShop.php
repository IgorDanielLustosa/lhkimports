<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Inventory;
use Illuminate\Support\Str;

trait BuildsShop
{
    protected function customer(): User
    {
        return User::factory()->create()->refresh();
    }

    /** Cliente com CPF, que pode usar cupom. */
    protected function customerWithCpf(string $cpf = '52998224725'): User
    {
        $user = $this->customer();
        $user->forceFill(['cpf' => $cpf])->save();

        return $user;
    }

    protected function staff(Role $role): User
    {
        $user = $this->customer();
        $user->forceFill(['role' => $role, 'mfa_confirmed_at' => now()])->save();

        return $user;
    }

    protected function makeVariant(int $price = 5000, int $stock = 10, array $extra = []): ProductVariant
    {
        $name = 'Produto '.Str::random(5);
        $category = Category::first() ?? tap(new Category(['name' => 'Geral']), fn ($c) => $c->forceFill(['slug' => 'geral'])->save());
        $product = new Product(['name' => $name, 'description' => 'Descrição do produto', 'category_id' => $category->id, 'status' => 'ativo']);
        $product->forceFill(['slug' => Str::slug($name)])->save();
        $variant = $product->variants()->create(['name' => 'Padrão', 'price_cents' => $price] + $extra);
        app(Inventory::class)->move($variant->id, $stock, 'entrada');

        return $variant->refresh();
    }

    protected function makeShipping(array $data = []): ShippingMethod
    {
        return ShippingMethod::create($data + ['name' => 'Entrega padrão', 'price_cents' => 1000, 'days' => 5]);
    }

    protected function makeAddress(User $user): int
    {
        return $user->addresses()->create([
            'recipient' => 'Ana', 'phone' => '61900000000', 'zip' => '70000000', 'street' => 'Rua A', 'number' => '1',
            'district' => 'Centro', 'city' => 'Brasília', 'state' => 'DF',
        ])->id;
    }

    /** @param array<int, int> $items variação => quantidade */
    protected function placeOrder(User $user, array $items, ?string $coupon = null): Order
    {
        foreach ($items as $variantId => $quantity) {
            $user->cartItems()->create(['product_variant_id' => $variantId, 'quantity' => $quantity]);
        }
        $address = $this->makeAddress($user);
        $shipping = (ShippingMethod::first() ?? $this->makeShipping())->id;
        $total = $this->actingAs($user)->getJson("/v1/carrinho?endereco={$address}&entrega={$shipping}&cupom={$coupon}")
            ->assertOk()->json('data.total_cents');
        $id = $this->postJson('/v1/pedidos', [
            'address_id' => $address, 'shipping_id' => $shipping, 'coupon' => $coupon,
            'idempotency_key' => (string) Str::uuid(), 'total_cents' => $total,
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
