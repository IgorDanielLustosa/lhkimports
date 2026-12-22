<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Rules\Documento;
use App\Services\Audit;
use App\Services\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreController extends Controller
{
    private const RULES = [
        'name' => ['required', 'string', 'min:3', 'max:80'],
        'description' => ['nullable', 'string', 'max:1000'],
        'shipping_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
        'shipping_days' => ['required', 'integer', 'min:1', 'max:90'],
    ];

    public function apply(Request $request): JsonResponse
    {
        abort_if($request->user()->store()->exists(), 409, 'Você já tem uma loja.');
        $data = $request->validate(self::RULES + ['document' => ['required', 'string', 'max:20', new Documento]]);
        $document = preg_replace('/\D/', '', $data['document']);
        $hash = Store::hashDocument($document);

        if (Store::where('document_hash', $hash)->exists()) {
            throw ValidationException::withMessages(['document' => 'Não foi possível usar este documento. Fale com o atendimento.']);
        }

        $store = new Store(Arr::except($data, 'document'));
        $store->forceFill([
            'user_id' => $request->user()->id,
            'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
            'document' => $document,
            'document_hash' => $hash,
            'commission_bps' => config('marketplace.commission_bps'),
        ])->save();
        Audit::log('loja.solicitada', $store);

        return response()->json(['data' => $store->refresh()], 201);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->store]);
    }

    public function update(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        $store->update($request->validate(self::RULES));

        return response()->json(['data' => $store]);
    }

    public function wallet(Request $request, Wallet $wallet): JsonResponse
    {
        $store = $request->user()->store;

        return response()->json(['data' => $wallet->balance($store) + [
            'hold_days' => Wallet::HOLD_DAYS,
            'commission_bps' => $store->commission_bps,
            'entries' => $store->ledgerEntries()->latest('id')->limit(50)->get(['id', 'type', 'amount_cents', 'created_at']),
            'payouts' => $store->payouts()->latest('id')->limit(20)->get(['id', 'amount_cents', 'status', 'reference', 'created_at']),
        ]]);
    }

    public function requestPayout(Request $request, Wallet $wallet): JsonResponse
    {
        $data = $request->validate(['amount_cents' => ['required', 'integer', 'min:100']]);
        $payout = $wallet->request($request->user()->store, $data['amount_cents']);
        Audit::log('repasse.solicitado', $payout, ['valor' => $payout->amount_cents]);

        return response()->json(['data' => $payout], 201);
    }
}
