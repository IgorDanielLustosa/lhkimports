<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Store;
use App\Models\User;
use App\Services\Images;
use App\Services\Inventory;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/** Dados fictícios para desenvolvimento. Recusa-se a rodar em produção. */
class DatabaseSeeder extends Seeder
{
    public function run(Inventory $inventory, Images $images): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados de demonstração não podem ser usados em produção.');
        }

        $user = function (string $name, string $email, Role $role = Role::Cliente) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => 'demonstracao-local']);
            $user->forceFill(['email_verified_at' => now(), 'role' => $role])->save();

            return $user;
        };
        $user('Cliente Demo', 'cliente@example.com');
        $user('Admin Demo', 'admin@example.com', Role::Admin);

        $stores = collect([['Loja Tech Demo', '11222333000181', 1990], ['Loja Estilo Demo', '52998224725', 2490]])
            ->map(function ($data, $i) use ($user) {
                $store = new Store(['name' => $data[0], 'description' => 'Loja fictícia para demonstração.', 'shipping_cents' => $data[2], 'shipping_days' => 5 + $i * 2]);
                $store->forceFill([
                    'user_id' => $user('Vendedor '.($i + 1), 'vendedor'.($i + 1).'@example.com')->id, 'slug' => Str::slug($data[0]),
                    'status' => 'aprovada', 'document' => $data[1], 'document_hash' => Store::hashDocument($data[1]), 'commission_bps' => 1000,
                ])->save();

                return $store;
            });

        foreach ([
            ['Informática', 0, 'Placa de vídeo 8 GB', 'cat-informatica', [['Padrão', 219900, 4]]],
            ['Eletrônicos', 0, 'Fone de ouvido sem fio', 'cat-eletronicos', [['Preto', 34990, 12], ['Branco', 36990, 2]]],
            ['Games', 0, 'Controle sem fio', 'cat-games', [['Padrão', 42900, 7]]],
            ['Mobilidade', 0, 'Bicicleta elétrica urbana', 'cat-mobilidade', [['Aro 26', 589900, 1]]],
            ['Perfumes', 1, 'Perfume amadeirado', 'cat-perfumes', [['50 ml', 28990, 9], ['100 ml', 42990, 5]]],
            ['Acessórios', 1, 'Kit relógio e fone', 'cat-acessorios', [['Padrão', 79900, 0]]],
        ] as [$categoryName, $storeIndex, $name, $image, $variants]) {
            $category = new Category(['name' => $categoryName]);
            $category->forceFill(['slug' => Str::slug($categoryName)])->save();
            $product = $stores[$storeIndex]->products()->make(['name' => $name, 'brand' => 'Demo', 'category_id' => $category->id,
                'description' => "Produto fictício para demonstração.\n\nEste texto aparece na página do produto e é escrito pelo vendedor."]);
            $product->forceFill(['slug' => Str::slug($name), 'status' => 'ativo'])->save();
            foreach ($variants as [$variantName, $price, $stock]) {
                $variant = $product->variants()->create(['name' => $variantName, 'price_cents' => $price]);
                if ($stock) {
                    $inventory->move($variant->id, $stock, 'entrada');
                }
            }
            if (is_file($file = base_path("../src/assets/{$image}.jpg"))) {
                $product->images()->create(['path' => $images->store(new UploadedFile($file, 'foto.jpg'))]);
            }
        }
    }
}
