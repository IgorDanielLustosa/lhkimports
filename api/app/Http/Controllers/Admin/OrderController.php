<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Notifications\PedidoAtualizado;
use App\Services\Audit;
use App\Services\OrderFlow;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'string', 'max:25']]);
        $page = Order::with('user:id,name,email', 'items', 'payment:id,order_id,status,provider')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest()->paginate(20);

        // O endereço só aparece enquanto é necessário para o envio.
        return response()->json($page->through(fn (Order $order) => in_array($order->status, ['pago', 'em_preparacao', 'pronto_para_envio', 'enviado'], true)
            ? $order : $order->makeHidden('shipping_address')));
    }

    public function advance(Request $request, string $order, OrderFlow $flow): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:em_preparacao,pronto_para_envio,enviado,entregue'],
            'carrier' => ['required_if:status,enviado', 'nullable', 'string', 'max:60'],
            'tracking_code' => ['required_if:status,enviado', 'nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-]+$/'],
        ]);
        $updated = $flow->advance($order, $data['status'], $request->user()->id, $data['carrier'] ?? null, $data['tracking_code'] ?? null);
        Audit::log('pedido.'.$data['status'], $updated);

        return response()->json(['message' => 'Pedido atualizado.']);
    }

    public function refund(Request $request, string $order, Payments $payments): JsonResponse
    {
        $order = Order::findOrFail($order);
        $payments->refund($order, $request->user()->id);
        Audit::log('pedido.reembolso', $order, ['valor' => $order->total_cents]);

        return response()->json(['message' => 'Reembolso realizado.']);
    }

    public function requests(): JsonResponse
    {
        return response()->json(OrderRequest::with('user:id,name,email', 'order:id,status,total_cents')
            ->orderByRaw("status = 'solicitada' desc")->latest('id')->paginate(20));
    }

    /** Responde ao cliente. O reembolso é uma ação separada, com permissão e senha próprias. */
    public function answer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:aprovada,recusada,concluida'],
            'answer' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $item = OrderRequest::with('user')->findOrFail($id);
        abort_if(in_array($item->status, ['recusada', 'concluida'], true), 422, 'Esta solicitação já foi encerrada.');
        $item->update($data);
        Audit::log('solicitacao.'.$data['status'], $item);
        $item->user->notify(new PedidoAtualizado($item->order_id, 'Resposta à sua solicitação', $data['answer']));

        return response()->json(['data' => $item]);
    }
}
