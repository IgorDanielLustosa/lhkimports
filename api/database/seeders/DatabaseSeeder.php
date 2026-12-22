<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\TeamMember;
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
            TeamMember::sync($user);

            return $user;
        };
        $user('Cliente Demo', 'cliente@example.com');
        foreach ([Role::Master, Role::Proprietario, Role::Estoquista, Role::Atendimento] as $role) {
            $user(ucfirst($role->value).' Demo', $role->value.'@example.com', $role);
        }

        ShippingMethod::create(['name' => 'Entrega local', 'states' => ['DF', 'GO'], 'price_cents' => 1500, 'free_above_cents' => 30000, 'days' => 3]);
        ShippingMethod::create(['name' => 'Entrega nacional', 'price_cents' => 3490, 'days' => 10]);
        Coupon::create(['code' => 'BEMVINDO10', 'type' => 'percentual', 'value' => 10, 'announced' => true]);
        $brand = new Brand(['name' => 'Demo']);
        $brand->forceFill(['slug' => 'demo'])->save();

        foreach ([
            ['Informática', null, 'Placa de vídeo 8 GB', 'cat-informatica', [['Padrão', 219900, 4]]],
            ['Eletrônicos', 29990, 'Fone de ouvido sem fio', 'cat-eletronicos', [['Preto', 34990, 12], ['Branco', 36990, 2]]],
            ['Games', null, 'Controle sem fio', 'cat-games', [['Padrão', 42900, 7]]],
            ['Mobilidade', null, 'Bicicleta elétrica urbana', 'cat-mobilidade', [['Aro 26', 589900, 1]]],
            ['Perfumes', null, 'Perfume amadeirado', 'cat-perfumes', [['50 ml', 28990, 9], ['100 ml', 42990, 5]]],
            ['Acessórios', null, 'Kit relógio e fone', 'cat-acessorios', [['Padrão', 79900, 0]]],
        ] as [$categoryName, $promo, $name, $image, $variants]) {
            $category = new Category(['name' => $categoryName]);
            $category->forceFill(['slug' => Str::slug($categoryName)])->save();
            $product = new Product(['name' => $name, 'brand_id' => $brand->id, 'category_id' => $category->id, 'status' => 'ativo', 'featured' => $promo === null,
                'summary' => 'Produto fictício para demonstração.', 'description' => "Produto fictício para demonstração.\n\nEste texto aparece na página do produto."]);
            $product->forceFill(['slug' => Str::slug($name)])->save();
            foreach ($variants as [$variantName, $price, $stock]) {
                $variant = $product->variants()->create(['name' => $variantName, 'price_cents' => $price, 'promo_price_cents' => $promo, 'min_stock' => 2]);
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
