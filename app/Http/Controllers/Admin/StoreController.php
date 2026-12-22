<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Banner;
use App\Models\Coupon;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Audit;
use App\Services\Images;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Promoções, entregas, vitrine, avaliações, clientes, equipe e auditoria. */
class StoreController extends Controller
{
    private const STATES = 'AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO';

    public function coupons(): JsonResponse
    {
        return response()->json(Coupon::latest('id')->paginate(30));
    }

    public function saveCoupon(Request $request, ?int $id = null): JsonResponse
    {
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9\-]{3,30}$/', Rule::unique('coupons')->ignore($id)],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => ['required_unless:type,frete', 'nullable', 'integer', 'min:1', $request->input('type') === 'percentual' ? 'max:90' : 'max:100000000'],
            'min_items_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'active' => ['boolean'],
            'announced' => ['boolean'],
        ]);
        $data['value'] = $data['value'] ?? 0;
        $data['min_items_cents'] = $data['min_items_cents'] ?? 0;

        return $this->save($id ? Coupon::findOrFail($id) : new Coupon, $data, 'cupom', $id);
    }

    public function shippingMethods(): JsonResponse
    {
        return response()->json(ShippingMethod::latest('id')->paginate(50));
    }

    public function saveShippingMethod(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'states' => ['nullable', 'array'],
            'states.*' => ['in:'.self::STATES],
            'price_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'free_above_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'days' => ['required', 'integer', 'between:1,120'],
            'active' => ['boolean'],
        ]);

        return $this->save($id ? ShippingMethod::findOrFail($id) : new ShippingMethod, $data, 'entrega', $id);
    }

    public function banners(): JsonResponse
    {
        return response()->json(Banner::latest('id')->paginate(30));
    }

    public function saveBanner(Request $request, Images $images, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            // Só páginas do próprio site: evita que o banner leve a um endereço externo.
            'link' => ['required', 'string', 'max:200', 'regex:#^/(?![/\\\\])[A-Za-z0-9/_\-?=&%.]*$#'],
            'active' => ['boolean'],
            'image' => ['nullable', ...array_slice(Images::RULES, 1)],
        ]);
        $banner = $id ? Banner::findOrFail($id) : new Banner;
        if ($request->hasFile('image')) {
            if ($banner->exists && $banner->image_path) {
                Storage::disk('public')->delete($banner->image_path);
            }
            $banner->image_path = $images->store($request->file('image'));
        }

        return $this->save($banner, Arr::except($data, 'image'), 'banner', $id);
    }

    public function destroyBanner(int $id): JsonResponse
    {
        $banner = Banner::findOrFail($id);
        $banner->delete();
        if ($banner->image_path) {
            Storage::disk('public')->delete($banner->image_path);
        }
        Audit::log('banner.excluido', $banner);

        return response()->json(['message' => 'Banner excluído.']);
    }

    public function reviews(): JsonResponse
    {
        return response()->json(Review::with('user:id,name', 'product:id,name')->orderByRaw("status = 'pendente' desc")->latest('id')->paginate(20));
    }

    public function moderateReview(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:publicada,oculta']]);

        return $this->save(Review::findOrFail($id), $data, 'avaliacao', $id);
    }

    public function customers(Request $request): JsonResponse
    {
        $page = $this->search($request)->where('role', Role::Cliente)
            ->withCount(['orders as paid_orders' => fn ($q) => $q->whereNotNull('paid_at')])
            ->withSum(['orders as spent_cents' => fn ($q) => $q->whereNotNull('paid_at')->where('status', '!=', 'reembolsado')], 'total_cents')
            ->paginate(20);

        return response()->json($page->through(fn (User $user) => $user->only('id', 'name', 'email', 'created_at', 'suspended_at', 'paid_orders', 'spent_cents')));
    }

    public function users(Request $request): JsonResponse
    {
        return response()->json($this->search($request)->orderByRaw("role = 'cliente'")
            ->paginate(20, ['id', 'name', 'email', 'role', 'suspended_at', 'mfa_confirmed_at', 'created_at']));
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        abort_if($id === $request->user()->id, 403, 'Você não pode alterar a própria conta aqui.');
        $data = $request->validate([
            // Outro proprietário só pode ser definido no servidor.
            'role' => ['sometimes', Rule::enum(Role::class)->except(Role::Proprietario)],
            'suspended' => ['sometimes', 'boolean'],
        ]);
        $user = User::findOrFail($id);
        abort_if($user->role === Role::Proprietario, 403, 'A conta do proprietário não pode ser alterada aqui.');

        if (isset($data['role'])) {
            abort_unless($user->hasVerifiedEmail(), 422, 'A pessoa precisa confirmar o e-mail primeiro.');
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

    private function search(Request $request)
    {
        $data = $request->validate(['busca' => ['nullable', 'string', 'max:80']]);
        $like = '%'.addcslashes($data['busca'] ?? '', '%_\\').'%';

        return User::where(fn ($q) => $q->where('email', 'like', $like)->orWhere('name', 'like', $like))->latest('id');
    }

    private function save(Coupon|ShippingMethod|Banner|Review $model, array $data, string $name, ?int $id): JsonResponse
    {
        $model->fill($data)->save();
        Audit::log($name.($id ? '.alterado' : '.criado'), $model);

        return response()->json(['data' => $model->refresh()], $id ? 200 : 201);
    }
}
