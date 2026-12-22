<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Product;
use App\Models\SellerOrder;
use App\Models\Store;
use App\Models\User;
use App\Notifications\Aviso;
use App\Services\Audit;
use App\Services\OrderFlow;
use App\Services\Payments;
use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function summary(): JsonResponse
    {
        return response()->json(['data' => [
            'paid_orders' => Order::where('status', 'pago')->count(),
            'sales_cents' => (int) Order::where('status', 'pago')->sum('total_cents'),
            'commission_cents' => (int) SellerOrder::whereIn('status', ['pago', 'enviado', 'entregue'])->sum('commission_cents'),
            'pending_stores' => Store::where('status', 'pendente')->count(),
            'pending_payouts' => Payout::where('status', 'solicitado')->count(),
            'active_products' => Product::visible()->count(),
        ]]);
    }

    public function stores(): JsonResponse
    {
        return response()->json(Store::with('user:id,name,email')->orderByRaw("status = 'pendente' desc")->latest('id')->paginate(20));
    }

    public function updateStore(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:aprovada,recusada,suspensa']]);
        $store = Store::with('user')->findOrFail($id);
        abort_if($store->user_id === $request->user()->id, 403, 'Você não pode avaliar a própria loja.');
        $store->forceFill(['status' => $data['status']])->save();
        Audit::log('loja.status', $store, $data);
        $store->user->notify(new Aviso('Atualização da sua loja', "A situação da sua loja agora é: {$data['status']}."));

        return response()->json(['data' => $store]);
    }

    public function updateCommission(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['commission_bps' => ['required', 'integer', 'between:0,5000']]);
        $store = Store::findOrFail($id);
        Audit::log('loja.comissao', $store, ['de' => $store->commission_bps, 'para' => $data['commission_bps']]);
        $store->forceFill($data)->save();

        return response()->json(['data' => $store]);
    }

    public function products(): JsonResponse
    {
        return response()->json(Product::with('store:id,name', 'images', 'variants')->latest('id')->paginate(20));
    }

    public function moderateProduct(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['blocked' => ['required', 'boolean']]);
        $product = Product::findOrFail($id);
        $product->forceFill(['status' => $data['blocked'] ? 'bloqueado' : 'rascunho'])->save();
        Audit::log('produto.moderacao', $product, $data);

        return response()->json(['data' => $product]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $request->merge(['slug' => Str::slug($data['name'])])->validate(['slug' => ['required', 'unique:categories,slug']]);
        $category = new Category($data);
        $category->forceFill(['slug' => $request->input('slug')])->save();
        Audit::log('categoria.criada', $category);

        return response()->json(['data' => $category], 201);
    }

    public function orders(): JsonResponse
    {
        return response()->json(Order::with('user:id,name,email', 'sellerOrders.store:id,name', 'payment:id,order_id,status,provider')
            ->latest()->paginate(20)->through(fn (Order $order) => $order->makeHidden('shipping_address')));
    }

    public function deliver(Request $request, int $id, OrderFlow $flow): JsonResponse
    {
        $sellerOrder = SellerOrder::with('store')->findOrFail($id);
        abort_if($sellerOrder->store->user_id === $request->user()->id, 403, 'Você não pode confirmar entregas da própria loja.');
        $flow->deliver($sellerOrder, $request->user()->id);
        Audit::log('pedido.entregue', $sellerOrder);

        return response()->json(['message' => 'Entrega registrada.']);
    }

    public function refund(Request $request, string $order, Payments $payments): JsonResponse
    {
        $order = Order::findOrFail($order);
        $payments->refund($order, $request->user()->id);
        Audit::log('pedido.reembolso', $order, ['valor' => $order->total_cents]);

        return response()->json(['message' => 'Reembolso realizado.']);
    }

    public function payouts(): JsonResponse
    {
        return response()->json(Payout::with('store:id,name')->orderByRaw("status = 'solicitado' desc")->latest('id')->paginate(20));
    }

    public function settlePayout(Request $request, int $id, Wallet $wallet): JsonResponse
    {
        $data = $request->validate([
            'paid' => ['required', 'boolean'],
            'reference' => ['required_if_accepted:paid', 'nullable', 'string', 'max:100'],
        ]);
        $payout = Payout::with('store')->findOrFail($id);
        abort_if($payout->store->user_id === $request->user()->id, 403, 'Você não pode aprovar o próprio repasse.');
        $payout = $wallet->settle($payout, $data['paid'], $data['reference'] ?? null, $request->user()->id);
        Audit::log('repasse.'.$payout->status, $payout, ['valor' => $payout->amount_cents]);

        return response()->json(['data' => $payout]);
    }

    public function users(Request $request): JsonResponse
    {
        $data = $request->validate(['busca' => ['nullable', 'string', 'max:80']]);
        $like = '%'.addcslashes($data['busca'] ?? '', '%_\\').'%';

        return response()->json(User::where(fn ($q) => $q->where('email', 'like', $like)->orWhere('name', 'like', $like))
            ->latest('id')->paginate(20, ['id', 'name', 'email', 'role', 'suspended_at', 'mfa_confirmed_at', 'created_at']));
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        abort_if($id === $request->user()->id, 403, 'Você não pode alterar a própria conta aqui.');
        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(Role::class)],
            'suspended' => ['sometimes', 'boolean'],
        ]);
        $user = User::findOrFail($id);

        if (isset($data['role'])) {
            $user->role = Role::from($data['role']);
        }
        if (isset($data['suspended'])) {
            $user->suspended_at = $data['suspended'] ? now() : null;
        }
        $user->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::log('usuario.alterado', $user, $data);

        return response()->json(['data' => $user->only('id', 'name', 'email', 'role', 'suspended_at')]);
    }

    /** Somente leitura: não existe rota para alterar ou apagar a trilha. */
    public function audit(): JsonResponse
    {
        return response()->json(AuditLog::latest('id')->paginate(50));
    }
}
