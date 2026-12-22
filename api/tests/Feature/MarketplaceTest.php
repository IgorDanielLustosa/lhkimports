<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Order;
use App\Models\SellerOrder;
use App\Models\Store;
use App\Services\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost');
    }

    public function test_loja_precisa_de_documento_valido_e_aprovacao(): void
    {
        $user = $this->customer();
        $data = ['name' => 'Minha Loja', 'document' => '111.111.111-11', 'shipping_cents' => 1500, 'shipping_days' => 5, 'status' => 'aprovada', 'commission_bps' => 0];
        $this->actingAs($user)->postJson('/v1/loja', $data)->assertJsonValidationErrors('document');
        $this->postJson('/v1/loja', ['document' => '529.982.247-25'] + $data)->assertCreated()
            ->assertJsonPath('data.status', 'pendente')->assertJsonPath('data.commission_bps', 1000)->assertJsonMissingPath('data.document');
        $this->assertStringNotContainsString('52998224725', DB::table('stores')->value('document'));
        $this->getJson('/v1/loja/produtos')->assertForbidden();

        $store = Store::first();
        $this->actingAs($this->staff(Role::Gerente))->putJson("/v1/admin/lojas/{$store->id}", ['status' => 'aprovada'])->assertOk();
        $this->actingAs($user->refresh())->getJson('/v1/loja/produtos')->assertOk();
        $this->actingAs($this->customer())->postJson('/v1/loja', ['document' => '11.222.333/0001-81'] + $data)->assertCreated();
    }

    public function test_produto_estoque_e_isolamento_entre_vendedores(): void
    {
        $mine = $this->makeStore();
        $other = $this->makeVariant($this->makeStore());
        $data = ['name' => 'Fone Bluetooth', 'description' => 'Um fone muito bom.', 'category_id' => $other->product->category_id, 'status' => 'ativo',
            'variants' => [['name' => 'Preto', 'price_cents' => 19990, 'stock' => 3]], 'store_id' => $other->product->store_id];
        $product = $this->actingAs($mine->user)->postJson('/v1/loja/produtos', $data)->assertCreated()->assertJsonPath('data.store_id', $mine->id)->json('data');
        $variant = $product['variants'][0]['id'];

        $this->postJson("/v1/loja/produtos/{$product['id']}/variacoes/{$variant}/estoque", ['quantity' => -4])->assertUnprocessable();
        $this->postJson("/v1/loja/produtos/{$product['id']}/variacoes/{$variant}/estoque", ['quantity' => 2])->assertJsonPath('data.stock', 5);

        $this->getJson("/v1/loja/produtos/{$other->product_id}")->assertNotFound();
        $this->putJson("/v1/loja/produtos/{$other->product_id}", $data)->assertNotFound();
        $this->postJson("/v1/loja/produtos/{$product['id']}/variacoes/{$other->id}/estoque", ['quantity' => 1])->assertNotFound();
        $data['variants'][0]['id'] = $other->id;
        $this->putJson("/v1/loja/produtos/{$product['id']}", $data)->assertNotFound();
        $this->assertSame(5000, $other->refresh()->price_cents);
    }

    public function test_catalogo_mostra_so_o_que_esta_a_venda(): void
    {
        $visible = $this->makeVariant($this->makeStore());
        $suspended = $this->makeVariant($this->makeStore('suspensa'));
        $draft = $this->makeVariant($this->makeStore());
        $draft->product->forceFill(['status' => 'rascunho'])->save();

        $this->getJson('/v1/catalogo/produtos')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.slug', $visible->product->slug);
        $this->getJson('/v1/catalogo/produtos?busca=%25')->assertJsonPath('meta.total', 0);
        $this->getJson('/v1/catalogo/produtos/'.$visible->product->slug)->assertOk()->assertJsonMissingPath('data.store.document');
        $this->getJson('/v1/catalogo/produtos/'.$suspended->product->slug)->assertNotFound();
        $this->getJson('/v1/catalogo/produtos/'.$draft->product->slug)->assertNotFound();
    }

    public function test_foto_e_reprocessada_e_arquivo_falso_e_recusado(): void
    {
        Storage::fake('public');
        $variant = $this->makeVariant($this->makeStore());
        $url = "/v1/loja/produtos/{$variant->product_id}/fotos";
        $this->actingAs($variant->product->store->user);
        $this->post($url, ['image' => UploadedFile::fake()->image('foto.jpg', 2000, 1000)])->assertCreated()->assertJsonMissingPath('data.path');
        $path = $variant->product->images()->value('path');
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(1600, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
        $this->post($url, ['image' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1;')])->assertUnprocessable();
        $this->post($url, ['image' => UploadedFile::fake()->createWithContent('x.svg', '<svg onload="alert(1)"/>')])->assertUnprocessable();
    }

    public function test_compra_de_dois_vendedores_ate_o_repasse(): void
    {
        $a = $this->makeVariant($this->makeStore(shipping: 1000), 5000, 10);
        $b = $this->makeVariant($this->makeStore(shipping: 2000), 3333, 10);
        $customer = $this->customer();
        $order = $this->placeOrder($customer, [$a->id => 2, $b->id => 1]);

        $this->assertSame(16333, $order->total_cents);
        $this->assertSame(2, $order->sellerOrders()->count());
        $this->assertSame([8, 9], [$a->refresh()->stock, $b->refresh()->stock]);
        $this->assertSame(0, $customer->cartItems()->count());
        $this->assertStringNotContainsString('Rua A', DB::table('orders')->value('shipping_address'));

        // Antes do pagamento o vendedor não vê o pedido.
        $seller = $a->product->store->user;
        $this->actingAs($seller)->getJson('/v1/loja/pedidos')->assertJsonPath('total', 0);
        $this->payOrder($order);
        $this->payOrder($order);
        $this->assertSame('pago', $order->refresh()->status);

        $list = $this->actingAs($seller)->getJson('/v1/loja/pedidos')->assertJsonPath('total', 1)->assertJsonPath('data.0.shipping_address.street', 'Rua A');
        $id = $list->json('data.0.id');
        $otherId = SellerOrder::where('store_id', $b->product->store_id)->value('id');
        $shipment = ['carrier' => 'Correios', 'tracking_code' => 'BR123'];
        $this->postJson("/v1/loja/pedidos/{$otherId}/enviar", $shipment)->assertNotFound();
        $this->postJson("/v1/loja/pedidos/{$id}/enviar", $shipment)->assertOk();
        $this->postJson("/v1/loja/pedidos/{$id}/enviar", $shipment)->assertUnprocessable();

        $wallet = app(Wallet::class);
        $store = $a->product->store;
        $this->assertSame(['available_cents' => 0, 'pending_cents' => 10000], $wallet->balance($store));
        $this->actingAs($customer)->postJson("/v1/pedidos/{$order->id}/entregas/{$id}/confirmar")->assertOk();
        $this->assertSame(0, $wallet->balance($store)['available_cents']);
        $this->travel(8)->days();
        $this->assertSame(['available_cents' => 10000, 'pending_cents' => 0], $wallet->balance($store));

        $this->actingAs($seller)->postJson('/v1/loja/repasses', ['amount_cents' => 10000])->assertStatus(423);
        $this->confirmedPassword()->postJson('/v1/loja/repasses', ['amount_cents' => 10001])->assertUnprocessable();
        $payout = $this->postJson('/v1/loja/repasses', ['amount_cents' => 10000])->assertCreated()->json('data.id');
        $this->postJson('/v1/loja/repasses', ['amount_cents' => 100])->assertUnprocessable();
        $this->putJson("/v1/admin/repasses/{$payout}", ['paid' => true, 'reference' => 'PIX'])->assertForbidden();

        $this->actingAs($this->staff(Role::Financeiro))->confirmedPassword()->putJson("/v1/admin/repasses/{$payout}", ['paid' => false])->assertOk();
        $this->putJson("/v1/admin/repasses/{$payout}", ['paid' => true, 'reference' => 'PIX'])->assertUnprocessable();
        $this->assertSame(10000, $wallet->balance($store)['available_cents']);
    }

    public function test_cliente_nao_acessa_pedido_de_outro(): void
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant($this->makeStore())->id => 1]);
        $intruder = $this->customer();
        $this->actingAs($intruder);
        $sellerOrder = $order->sellerOrders()->value('id');

        $this->getJson("/v1/pedidos/{$order->id}")->assertNotFound()->assertDontSee($order->user->name);
        $this->postJson("/v1/pedidos/{$order->id}/cancelar")->assertNotFound();
        $this->postJson("/v1/pedidos/{$order->id}/pagar")->assertNotFound();
        $this->postJson("/v1/pedidos/{$order->id}/entregas/{$sellerOrder}/confirmar")->assertNotFound();
        $this->getJson('/v1/pedidos')->assertJsonPath('total', 0);
        $address = $order->user->addresses()->value('id');
        $this->deleteJson("/v1/conta/enderecos/{$address}")->assertNotFound();
        $intruder->cartItems()->create(['product_variant_id' => $this->makeVariant($this->makeStore())->id, 'quantity' => 1]);
        $this->postJson('/v1/pedidos', ['address_id' => $address, 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 6000])->assertNotFound();
    }

    public function test_navegador_nao_define_preco_e_clique_duplo_nao_duplica(): void
    {
        $variant = $this->makeVariant($this->makeStore(), 5000, 2);
        $user = $this->customer();
        $this->actingAs($user)->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1, 'price_cents' => 1])
            ->assertJsonPath('data.total_cents', 6000);
        $this->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => -1])->assertUnprocessable();
        $data = ['address_id' => $this->makeAddress($user), 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 1];
        $this->postJson('/v1/pedidos', $data)->assertJsonValidationErrors('total');
        $data['total_cents'] = 6000;
        $first = $this->postJson('/v1/pedidos', $data)->assertCreated()->json('data.id');
        $this->assertSame($first, $this->postJson('/v1/pedidos', $data)->assertCreated()->json('data.id'));
        $this->assertSame([1, 1], [Order::count(), $variant->refresh()->stock]);
    }

    public function test_pedido_vencido_devolve_estoque_uma_vez(): void
    {
        $variant = $this->makeVariant($this->makeStore(), stock: 1);
        $order = $this->placeOrder($this->customer(), [$variant->id => 1]);
        $this->assertSame(0, $variant->refresh()->stock);
        $this->artisan('pedidos:expirar');
        $this->assertSame(0, $variant->refresh()->stock);
        $this->travel(61)->minutes();
        $this->artisan('pedidos:expirar');
        $this->artisan('pedidos:expirar');
        $this->assertSame(1, $variant->refresh()->stock);
        $this->assertSame('cancelado', $order->refresh()->status);

        // Pagou depois do cancelamento: não vira venda, fica para devolver.
        $this->payOrder($order);
        $this->assertSame('cancelado', $order->refresh()->status);
        $this->assertSame('reembolso_pendente', $order->payment->status);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_reembolso_zera_saldo_e_devolve_estoque(): void
    {
        $variant = $this->makeVariant($this->makeStore(), stock: 5);
        $order = $this->placeOrder($this->customer(), [$variant->id => 2]);
        $this->payOrder($order);
        $url = "/v1/admin/pedidos/{$order->id}/reembolsar";
        $this->actingAs($this->staff(Role::Atendimento))->confirmedPassword()->postJson($url)->assertForbidden();
        $this->actingAs($this->staff(Role::Financeiro))->confirmedPassword()->postJson($url)->assertOk();
        $this->postJson($url)->assertUnprocessable();
        $this->assertSame(5, $variant->refresh()->stock);
        $this->assertSame(['available_cents' => 0, 'pending_cents' => 0], app(Wallet::class)->balance($variant->product->store));
    }
}
