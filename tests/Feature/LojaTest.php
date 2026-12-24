<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Refunds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class LojaTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost');
    }

    public function test_toda_rota_do_painel_exige_permissao(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'v1/admin'));
        $this->assertGreaterThan(30, $routes->count());
        foreach ($routes as $route) {
            $this->assertTrue(collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'permissao:')), $route->uri());
        }

        $this->getJson('/v1/admin/pedidos')->assertUnauthorized();
        $this->actingAs($this->customer())->getJson('/v1/admin/pedidos')->assertForbidden();
        $this->actingAs(tap($this->staff(Role::Admin))->forceFill(['mfa_confirmed_at' => null]))->getJson('/v1/admin/pedidos')->assertForbidden();
    }

    public function test_cada_perfil_faz_so_o_que_lhe_cabe(): void
    {
        $can = fn (Role $role, string $path) => $this->actingAs($this->staff($role))->getJson("/v1/admin/{$path}")->status() === 200;
        $expected = [
            'pedidos' => ['atendimento', 'estoquista', 'financeiro', 'gerente', 'admin', 'proprietario', 'master'],
            'produtos' => ['estoquista', 'gerente', 'admin', 'proprietario', 'master'],
            'relatorio' => ['financeiro', 'gerente', 'admin', 'proprietario', 'master'],
            'cupons' => ['gerente', 'admin', 'proprietario', 'master'],
            'clientes' => ['atendimento', 'gerente', 'admin', 'proprietario', 'master'],
            'auditoria' => ['admin', 'proprietario', 'master'],
            'usuarios' => ['proprietario', 'master'],
        ];
        foreach ($expected as $path => $roles) {
            $this->assertSame($roles, collect(Role::cases())->filter(fn ($role) => $can($role, $path))->map->value->values()->all(), $path);
        }
    }

    public function test_so_o_proprietario_muda_perfis_e_ninguem_muda_o_proprio(): void
    {
        $person = $this->customer();
        $this->actingAs($this->staff(Role::Admin))->confirmedPassword()->putJson("/v1/admin/usuarios/{$person->id}/perfil", ['role' => 'gerente'])->assertForbidden();

        $owner = $this->staff(Role::Proprietario);
        $this->actingAs($owner)->confirmedPassword()->putJson("/v1/admin/usuarios/{$owner->id}/perfil", ['role' => 'cliente'])->assertForbidden();
        $this->putJson("/v1/admin/usuarios/{$person->id}/perfil", ['role' => 'proprietario'])->assertUnprocessable();
        $this->putJson("/v1/admin/usuarios/{$this->staff(Role::Proprietario)->id}", ['suspended' => true])->assertForbidden();
        $this->putJson("/v1/admin/usuarios/{$person->id}/perfil", ['role' => 'estoquista'])->assertOk();
        // Promoção só vale depois do convite; ver PerfilTest.
        $this->assertSame(Role::Cliente, $person->refresh()->role);
    }

    public function test_produto_preco_sku_e_estoque(): void
    {
        $category = $this->makeVariant()->product->category_id;
        $row = ['name' => 'Preto', 'sku' => 'FONE-1', 'price_cents' => 19990, 'cost_cents' => 9000, 'stock' => 3, 'min_stock' => 2];
        $data = ['name' => 'Fone Bluetooth', 'description' => 'Um fone muito bom.', 'category_id' => $category, 'status' => 'ativo', 'variants' => [$row]];

        $this->actingAs($this->staff(Role::Gerente));
        $product = $this->postJson('/v1/admin/produtos', $data)->assertCreated()->assertJsonPath('data.variants.0.cost_cents', 9000)->json('data');
        $variant = $product['variants'][0]['id'];
        $this->postJson('/v1/admin/produtos', $data)->assertJsonValidationErrors('variants.0.sku');
        $this->postJson("/v1/admin/estoque/{$variant}", ['quantity' => -4])->assertUnprocessable();
        $this->postJson("/v1/admin/estoque/{$variant}", ['quantity' => 2])->assertJsonPath('data.stock', 5);

        // Editar não muda o estoque; variação de outro produto é recusada; promoção precisa ser menor.
        $url = "/v1/admin/produtos/{$product['id']}";
        $data['variants'][0] = ['id' => $variant, 'stock' => 999, 'price_cents' => 18000] + $row;
        $this->putJson($url, $data)->assertOk()->assertJsonPath('data.variants.0.stock', 5);
        $data['variants'][0]['promo_price_cents'] = 18000;
        $this->putJson($url, $data)->assertUnprocessable();
        unset($data['variants'][0]['promo_price_cents']);
        $data['variants'][0]['id'] = $this->makeVariant()->id;
        $this->putJson($url, $data)->assertUnprocessable();
        $this->assertSame(1, AuditLog::where('action', 'produto.preco')->count());

        // O estoquista edita o produto, mas não vê nem altera o custo.
        $data['variants'][0] = ['id' => $variant, 'cost_cents' => 1] + $row;
        $this->actingAs($this->staff(Role::Estoquista))->putJson($url, $data)->assertOk()->assertJsonMissingPath('data.variants.0.cost_cents');
        $this->assertSame(9000, DB::table('product_variants')->where('id', $variant)->value('cost_cents'));
        $this->assertStringNotContainsString('cost', $this->getJson('/v1/catalogo/produtos/'.$product['slug'])->assertOk()->content());
        $this->assertStringNotContainsString('cost', $this->getJson('/v1/admin/produtos')->content());
    }

    public function test_catalogo_filtra_e_mostra_so_o_que_esta_a_venda(): void
    {
        $cheap = $this->makeVariant(5000);
        $sale = $this->makeVariant(9000, 0, ['promo_price_cents' => 3000]);
        $this->makeVariant(20000, 1, ['promo_price_cents' => 100, 'promo_ends_at' => now()->subDay()]);
        $draft = $this->makeVariant();
        $draft->product->update(['status' => 'rascunho']);

        $this->getJson('/v1/catalogo/produtos?ordem=menor-preco')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.price_cents', [3000, 5000, 20000])->assertJsonPath('data.0.regular_cents', 9000);
        $this->getJson('/v1/catalogo/produtos?min=2000&max=4000')->assertJsonPath('data.*.slug', [$sale->product->slug]);
        $this->getJson('/v1/catalogo/produtos?max=6000&disponivel=1')->assertJsonPath('data.*.slug', [$cheap->product->slug]);
        $this->getJson('/v1/catalogo/produtos?busca=%25')->assertJsonPath('meta.total', 0);
        $this->getJson('/v1/catalogo/produtos/'.$draft->product->slug)->assertNotFound();
        $this->getJson('/v1/catalogo/produtos?ofertas=1')->assertJsonPath('data.*.slug', [$sale->product->slug])->assertJsonPath('data.0.variant_id', $sale->id);
        $brand = tap(new Brand(['name' => 'Marca A']), fn ($b) => $b->forceFill(['slug' => 'marca-a'])->save());
        $cheap->product->update(['brand_id' => $brand->id, 'featured' => true]);
        $this->getJson('/v1/catalogo/produtos?marca=marca-a,outra')->assertJsonPath('data.*.slug', [$cheap->product->slug]);
        $this->getJson('/v1/catalogo/produtos')->assertJsonPath('data.0.slug', $cheap->product->slug);
        $this->actingAs($this->customer())->putJson('/v1/carrinho', ['variant_id' => $draft->id, 'quantity' => 1])->assertNotFound();
    }

    public function test_foto_e_reprocessada_e_arquivo_falso_e_recusado(): void
    {
        Storage::fake('public');
        $variant = $this->makeVariant();
        $url = "/v1/admin/produtos/{$variant->product_id}/fotos";
        $this->actingAs($this->staff(Role::Gerente));
        $this->post($url, ['image' => UploadedFile::fake()->image('foto.jpg', 2000, 1000)])->assertCreated()->assertJsonMissingPath('data.path');
        $path = $variant->product->images()->value('path');
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(1600, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
        $this->post($url, ['image' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1;')])->assertUnprocessable();
        $this->post($url, ['image' => UploadedFile::fake()->createWithContent('x.svg', '<svg onload="alert(1)"/>')])->assertUnprocessable();

        $banner = ['title' => 'Oferta', 'link' => '/loja?ordem=menor-preco'];
        $this->post('/v1/admin/banners', $banner)->assertCreated();
        foreach (['https://golpe.example', '//golpe.example', '/\\golpe.example', 'javascript:alert(1)'] as $link) {
            $this->post('/v1/admin/banners', ['link' => $link] + $banner)->assertUnprocessable();
        }
        $this->assertSame(1, Banner::count());
    }

    public function test_compra_do_pagamento_ate_a_avaliacao(): void
    {
        $a = $this->makeVariant(5000);
        $b = $this->makeVariant(3333, 10, ['promo_price_cents' => 3000]);
        $customer = $this->customer();
        $order = $this->placeOrder($customer, [$a->id => 2, $b->id => 1]);

        $this->assertSame([13000, 1000, 14000], [$order->items_cents, $order->shipping_cents, $order->total_cents]);
        $this->assertSame([8, 9], [$a->refresh()->stock, $b->refresh()->stock]);
        $this->assertSame(0, $customer->cartItems()->count());
        $this->assertStringNotContainsString('Rua A', DB::table('orders')->value('shipping_address'));

        $url = "/v1/admin/pedidos/{$order->id}/situacao";
        $staff = $this->staff(Role::Estoquista);
        $this->actingAs($staff)->putJson($url, ['status' => 'em_preparacao'])->assertUnprocessable();
        $this->payOrder($order);
        $this->payOrder($order);
        $this->assertSame('pago', $order->refresh()->status);

        $this->actingAs($staff)->putJson($url, ['status' => 'pago'])->assertUnprocessable();
        $this->putJson($url, ['status' => 'entregue'])->assertUnprocessable();
        $this->putJson($url, ['status' => 'em_preparacao'])->assertOk();
        $this->putJson($url, ['status' => 'enviado'])->assertUnprocessable();
        $this->putJson($url, ['status' => 'enviado', 'carrier' => 'Correios', 'tracking_code' => 'BR123'])->assertOk();

        $review = ['rating' => 5, 'comment' => 'Muito bom'];
        $this->actingAs($customer)->postJson("/v1/avaliacoes/{$a->product_id}", $review)->assertForbidden();
        $this->postJson("/v1/pedidos/{$order->id}/recebido")->assertOk();
        $this->postJson("/v1/pedidos/{$order->id}/recebido")->assertUnprocessable();
        $this->postJson("/v1/avaliacoes/{$a->product_id}", $review)->assertCreated();
        $this->postJson("/v1/avaliacoes/{$this->makeVariant()->product_id}", $review)->assertForbidden();

        $page = '/v1/catalogo/produtos/'.$a->product->slug;
        $this->getJson($page)->assertJsonPath('data.rating.count', 0);
        $this->actingAs($this->staff(Role::Gerente))->putJson('/v1/admin/avaliacoes/'.Review::value('id'), ['status' => 'publicada'])->assertOk();
        $this->getJson($page)->assertJsonPath('data.rating.count', 1)->assertJsonPath('data.reviews.0.author', strtok($customer->name, ' '));
        $this->getJson('/v1/catalogo/produtos?ordem=mais-vendidos')->assertJsonPath('data.0.slug', $a->product->slug);
        $this->getJson('/v1/catalogo/produtos?nota=4')->assertJsonPath('data.*.slug', [$a->product->slug])->assertJsonPath('data.0.reviews', 1);
    }

    public function test_cupom_e_validado_e_limitado_no_servidor(): void
    {
        $this->actingAs($this->staff(Role::Gerente))->postJson('/v1/admin/cupons', ['code' => 'tudo', 'type' => 'percentual', 'value' => 100])->assertUnprocessable();
        $this->postJson('/v1/admin/cupons', ['code' => 'dez', 'type' => 'percentual', 'value' => 10, 'min_items_cents' => 4000, 'max_uses' => 1])->assertCreated();

        // Só o cupom marcado para anúncio, e enquanto vale, aparece publicamente.
        $this->getJson('/v1/catalogo/inicio')->assertOk()->assertJsonPath('data.coupon', null);
        Coupon::first()->update(['announced' => true]);
        $this->getJson('/v1/catalogo/inicio')->assertJsonPath('data.coupon.code', 'DEZ');

        $variant = $this->makeVariant(5000);
        $order = $this->placeOrder($this->customerWithCpf(), [$variant->id => 1], 'dez');
        $this->getJson('/v1/catalogo/inicio')->assertJsonPath('data.coupon', null);
        $this->assertSame([500, 5500], [$order->discount_cents, $order->total_cents]);

        $second = $this->customerWithCpf('11144477735');
        $second->cartItems()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        $body = ['address_id' => $this->makeAddress($second), 'shipping_id' => $this->makeShipping()->id, 'coupon' => 'DEZ',
            'idempotency_key' => (string) Str::uuid(), 'total_cents' => 5500];
        $this->actingAs($second)->postJson('/v1/pedidos', $body)->assertJsonValidationErrors('cupom');
        $this->getJson('/v1/carrinho?cupom=DEZ')->assertJsonPath('data.discount_cents', 0)->assertJsonPath('data.coupon_error', 'Este cupom já atingiu o limite de usos.');

        // Cancelar sem pagar devolve o uso do cupom.
        $this->actingAs($order->user)->postJson("/v1/pedidos/{$order->id}/cancelar")->assertOk();
        $this->assertSame(0, Coupon::value('uses'));
        $this->actingAs($second)->postJson('/v1/pedidos', $body)->assertCreated();
    }

    public function test_cliente_usa_cada_cupom_uma_unica_vez(): void
    {
        $this->actingAs($this->staff(Role::Gerente))->postJson('/v1/admin/cupons', ['code' => 'UMA', 'type' => 'valor', 'value' => 100])->assertCreated();
        $variant = $this->makeVariant();
        $user = $this->customerWithCpf();
        $order = $this->placeOrder($user, [$variant->id => 1], 'UMA');
        $this->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.discount_cents', 0)->assertJsonPath('data.coupon_error', 'Você já usou este cupom.');
        $this->postJson('/v1/pedidos', ['address_id' => $user->addresses()->first()->id, 'shipping_id' => ShippingMethod::first()->id, 'coupon' => 'UMA',
            'idempotency_key' => (string) Str::uuid(), 'total_cents' => 5900])->assertJsonValidationErrors('cupom');
        // Sem o cupom a compra segue, e outro cupom vale normalmente.
        $this->getJson('/v1/carrinho')->assertJsonPath('data.coupon_error', null);
        Coupon::create(['code' => 'OUTRO', 'type' => 'valor', 'value' => 200, 'active' => true]);
        $this->getJson('/v1/carrinho?cupom=OUTRO')->assertJsonPath('data.discount_cents', 200);
        // Cancelar sem pagar devolve o uso, e outro cliente não é afetado.
        $this->postJson("/v1/pedidos/{$order->id}/cancelar")->assertOk();
        $this->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.discount_cents', 100);
        $this->placeOrder($this->customerWithCpf('11144477735'), [$variant->id => 1], 'UMA');
        // Depois de pago, o uso é definitivo.
        $user->cartItems()->delete();
        $this->payOrder($this->placeOrder($user, [$variant->id => 1], 'UMA'));
        $this->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.coupon_error', 'Você já usou este cupom.');
    }

    public function test_cupom_exige_cpf_e_vale_uma_vez_por_cpf(): void
    {
        Coupon::create(['code' => 'UMA', 'type' => 'valor', 'value' => 100, 'active' => true]);
        $variant = $this->makeVariant();
        $first = $this->customer();
        $body = fn (User $user) => ['address_id' => $this->makeAddress($user), 'shipping_id' => (ShippingMethod::first() ?? $this->makeShipping())->id,
            'coupon' => 'UMA', 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 5900];
        $fill = fn (User $user) => $user->cartItems()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);

        // Sem CPF: o carrinho avisa e o pedido com cupom é recusado, mesmo enviado direto.
        $fill($first);
        $this->actingAs($first)->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.coupon_needs_cpf', true)->assertJsonPath('data.discount_cents', 0);
        $this->postJson('/v1/pedidos', $body($first))->assertJsonValidationErrors('cupom');
        $this->putJson('/v1/conta/dados', ['cpf' => '529.982.247-25'])->assertOk();
        $this->actingAs($first->refresh())->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.coupon_needs_cpf', false)->assertJsonPath('data.discount_cents', 100);
        $response = $this->postJson('/v1/pedidos', $body($first))->assertCreated();

        // O pedido não expõe nem guarda o CPF.
        $order = Order::findOrFail($response->json('data.id'));
        $this->assertStringNotContainsString($order->coupon_cpf_hash, $this->getJson('/v1/pedidos/'.$order->id)->getContent());
        $this->assertStringNotContainsString('52998224725', (string) json_encode(DB::table('orders')->first()));

        // Outra conta com o mesmo CPF não usa. Apagar ou trocar o CPF da primeira não libera.
        $this->putJson('/v1/conta/dados', ['cpf' => null])->assertOk();
        $second = $this->customerWithCpf();
        $fill($second);
        $this->actingAs($second)->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.coupon_error', 'Este CPF já usou este cupom.');
        $this->postJson('/v1/pedidos', $body($second))->assertJsonValidationErrors('cupom');
        // Sem cupom, comprar continua sem exigir CPF.
        $this->placeOrder($this->customer(), [$variant->id => 1]);

        // Cancelar o primeiro pedido libera o CPF.
        $this->actingAs($first->refresh())->postJson("/v1/pedidos/{$order->id}/cancelar")->assertOk();
        $this->actingAs($second)->postJson('/v1/pedidos', $body($second))->assertCreated();

        $this->actingAs($this->staff(Role::Gerente))->getJson('/v1/carrinho?cupom=UMA')->assertJsonPath('data.coupon_error', 'Cupom é só para contas de cliente.');
    }

    public function test_entrega_respeita_estado_e_frete_gratis(): void
    {
        $this->makeShipping(['name' => 'Só SP', 'states' => ['SP'], 'price_cents' => 1]);
        $local = $this->makeShipping(['name' => 'DF', 'states' => ['DF'], 'price_cents' => 1500, 'free_above_cents' => 10000]);
        $variant = $this->makeVariant(5000);
        $user = $this->customer();
        $address = $this->makeAddress($user);
        $this->actingAs($user)->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1])->assertOk();
        $url = "/v1/carrinho?endereco={$address}&entrega={$local->id}";
        $this->getJson($url)->assertJsonCount(1, 'data.shipping_options')->assertJsonPath('data.total_cents', 6500);
        $this->postJson('/v1/pedidos', ['address_id' => $address, 'shipping_id' => $local->id - 1, 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 5001])
            ->assertJsonValidationErrors('entrega');
        $this->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->getJson($url)->assertJsonPath('data.total_cents', 10000);
    }

    public function test_cliente_nao_acessa_dados_de_outro(): void
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
        $intruder = $this->customer();
        $this->actingAs($intruder);

        $this->getJson("/v1/pedidos/{$order->id}")->assertNotFound()->assertDontSee($order->user->name);
        foreach (['cancelar', 'pagar', 'recebido', 'solicitacoes'] as $action) {
            $this->postJson("/v1/pedidos/{$order->id}/{$action}", ['type' => 'troca', 'reason' => 'Motivo'])->assertNotFound();
        }
        $this->getJson('/v1/pedidos')->assertJsonPath('total', 0);
        $address = $order->user->addresses()->value('id');
        $this->deleteJson("/v1/conta/enderecos/{$address}")->assertNotFound();
        $this->getJson("/v1/carrinho?endereco={$address}")->assertNotFound();
        $intruder->cartItems()->create(['product_variant_id' => $this->makeVariant()->id, 'quantity' => 1]);
        $this->postJson('/v1/pedidos', ['address_id' => $address, 'shipping_id' => 1, 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 6000])->assertNotFound();
    }

    public function test_navegador_nao_define_preco_e_clique_duplo_nao_duplica(): void
    {
        $variant = $this->makeVariant(5000, 2);
        $user = $this->customer();
        $this->actingAs($user)->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1, 'price_cents' => 1])
            ->assertJsonPath('data.total_cents', 5000);
        $this->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => -1])->assertUnprocessable();
        $data = ['address_id' => $this->makeAddress($user), 'shipping_id' => $this->makeShipping()->id, 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 1];
        $this->postJson('/v1/pedidos', $data)->assertJsonValidationErrors('total');
        $data['total_cents'] = 6000;
        $first = $this->postJson('/v1/pedidos', $data)->assertCreated()->json('data.id');
        $this->assertSame($first, $this->postJson('/v1/pedidos', $data)->assertCreated()->json('data.id'));
        $this->assertSame([1, 1], [Order::count(), $variant->refresh()->stock]);
    }

    public function test_pedido_vencido_devolve_estoque_uma_vez(): void
    {
        $variant = $this->makeVariant(stock: 1);
        $order = $this->placeOrder($this->customer(), [$variant->id => 1]);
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
    }

    public function test_cliente_nao_prende_o_estoque_com_pedidos_sem_pagar(): void
    {
        $variant = $this->makeVariant(stock: 50);
        $user = $this->customer();
        $address = $this->makeAddress($user);
        $shipping = $this->makeShipping()->id;
        $buy = function () use ($user, $variant, $address, $shipping) {
            $total = $this->actingAs($user)->putJson('/v1/carrinho', ['variant_id' => $variant->id, 'quantity' => 1])->json('data.total_cents');

            return $this->postJson('/v1/pedidos', ['address_id' => $address, 'shipping_id' => $shipping,
                'idempotency_key' => (string) Str::uuid(), 'total_cents' => $total + 1000]);
        };

        // Três pedidos abertos por vez.
        foreach (range(1, 3) as $n) {
            $buy()->assertCreated();
        }
        $buy()->assertJsonValidationErrors('pedidos');
        $this->assertSame(47, $variant->refresh()->stock);

        // Cancelar e refazer também tem limite: seis pedidos sem pagamento por dia.
        foreach (range(1, 3) as $n) {
            $user->orders()->where('status', 'aguardando_pagamento')->get()->each(fn ($order) => $this->postJson("/v1/pedidos/{$order->id}/cancelar")->assertOk());
            $buy()->assertCreated();
        }
        $user->orders()->where('status', 'aguardando_pagamento')->get()->each(fn ($order) => $this->postJson("/v1/pedidos/{$order->id}/cancelar")->assertOk());
        $buy()->assertJsonValidationErrors('pedidos');
        $this->assertSame(50, $variant->refresh()->stock);

        // Quem pagou não é contado, e no dia seguinte a conta volta ao normal.
        $user->orders()->update(['paid_at' => now()]);
        $buy()->assertCreated();
        $user->orders()->update(['paid_at' => null]);
        $this->travel(25)->hours();
        $this->artisan('pedidos:expirar');
        $buy()->assertCreated();
    }

    public function test_solicitacao_e_reembolso(): void
    {
        $variant = $this->makeVariant(stock: 5);
        $order = $this->placeOrder($this->customer(), [$variant->id => 2]);
        $url = "/v1/pedidos/{$order->id}/solicitacoes";
        $this->postJson($url, ['type' => 'cancelamento', 'reason' => 'Desisti da compra'])->assertUnprocessable();
        $this->payOrder($order);
        $this->postJson($url, ['type' => 'devolucao', 'reason' => 'Desisti da compra'])->assertUnprocessable();
        $id = $this->postJson($url, ['type' => 'cancelamento', 'reason' => 'Desisti da compra'])->assertCreated()->json('data.id');
        $this->postJson($url, ['type' => 'cancelamento', 'reason' => 'Desisti da compra'])->assertConflict();

        $this->actingAs($this->staff(Role::Atendimento))->putJson("/v1/admin/solicitacoes/{$id}", ['status' => 'aprovada', 'answer' => 'Certo, vamos devolver.'])->assertOk();
        $refund = "/v1/admin/pedidos/{$order->id}/reembolsar";
        $this->confirmedPassword()->postJson($refund)->assertForbidden();
        $this->app['session']->flush();
        $this->actingAs($this->staff(Role::Financeiro))->postJson($refund)->assertStatus(423);
        $this->confirmedPassword()->postJson($refund)->assertJsonValidationErrors('reason');
        $this->postJson($refund, ['reason' => 'Cliente desistiu'])->assertOk()->assertJsonPath('data.status', 'aguardando_confirmacao');
        // O gateway aceitou, mas ainda não confirmou: nada pode aparecer como devolvido.
        $this->assertSame([3, 'pago'], [$variant->refresh()->stock, $order->refresh()->status]);
        $this->postJson($refund, ['reason' => 'Cliente desistiu'])->assertConflict();
        app(Refunds::class)->followUp();
        $this->postJson($refund, ['reason' => 'Cliente desistiu'])->assertUnprocessable();
        $this->assertSame([5, 'reembolsado'], [$variant->refresh()->stock, $order->refresh()->status]);
    }

    public function test_relatorio_e_exportacao(): void
    {
        $variant = $this->makeVariant(5000, 10, ['cost_cents' => 2000, 'min_stock' => 9]);
        $variant->product->update(['name' => '=HYPERLINK("x")']);
        $this->payOrder($this->placeOrder($this->customer(), [$variant->id => 2]));
        $this->placeOrder($this->customer(), [$variant->id => 1]);

        $this->actingAs($this->staff(Role::Financeiro));
        $this->getJson('/v1/admin/relatorio')->assertOk()->assertJsonPath('data.sales_cents', 11000)->assertJsonPath('data.orders', 1)
            ->assertJsonPath('data.cost_cents', 4000)->assertJsonPath('data.pending_cents', 6000)->assertJsonPath('data.returning_customers', 0);
        $this->getJson('/v1/admin/pendencias')->assertJsonPath('data.to_prepare', 1)->assertJsonPath('data.low_stock', 1);
        $csv = $this->get('/v1/admin/exportar/estoque')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $orders = $this->get('/v1/admin/exportar/pedidos')->streamedContent();
        $this->assertStringContainsString('110,00', $orders);
        $this->assertStringNotContainsString('@', $orders);
        $this->assertSame(2, AuditLog::where('action', 'like', 'exportacao.%')->count());
    }

    public function test_favoritos_e_exclusao_da_conta(): void
    {
        $variant = $this->makeVariant();
        $user = $this->customer();
        $order = $this->placeOrder($user, [$variant->id => 1]);
        $this->putJson("/v1/favoritos/{$variant->product_id}")->assertOk();
        $this->putJson("/v1/favoritos/{$variant->product_id}")->assertOk();
        $this->getJson('/v1/favoritos')->assertJsonCount(1, 'data');

        $this->postJson('/v1/conta/excluir', ['password' => 'errada'])->assertUnprocessable();
        $this->postJson('/v1/conta/excluir', ['password' => 'password'])->assertUnprocessable();
        $order->forceFill(['status' => 'cancelado'])->save();
        $email = $user->email;
        $this->postJson('/v1/conta/excluir', ['password' => 'password'])->assertOk();
        $this->assertSame(0, User::where('email', $email)->count());
        $this->assertSame([0, 0, 1], [$user->addresses()->count(), $user->favorites()->count(), $user->orders()->count()]);
    }
}
