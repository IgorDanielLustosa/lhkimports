<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Models\Refund;
use App\Notifications\PedidoAtualizado;
use App\Services\Audit;
use App\Services\OrderFlow;
use App\Services\Refunds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'string', 'max:25']]);
        $page = Order::with('user:id,name,email', 'items', 'payment:id,order_id,status,provider,amount_cents,refunded_cents,method',
            'payment.refunds:id,payment_id,status,amount_cents,confirmed_cents,reason,requester_name,error_message,created_at,confirmed_at')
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
        $flow->advance($order, $data['status'], $request->user()->id, $data['carrier'] ?? null, $data['tracking_code'] ?? null);

        return response()->json(['message' => 'Pedido atualizado.']);
    }

    public function refund(Request $request, string $order, Refunds $refunds): JsonResponse
    {
        $data = $request->validate([
            'amount_cents' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.*' => 'Escreva o motivo do estorno, com pelo menos 5 letras.']);

        return $this->refundAnswer($refunds->request($order, $data['amount_cents'] ?? null, $data['reason'], $request->user()));
    }

    public function retryRefund(string $refund, Refunds $refunds): JsonResponse
    {
        return $this->refundAnswer($refunds->retry($refund));
    }

    /** Nunca diz que o dinheiro voltou: isso só a confirmação do gateway diz. */
    private function refundAnswer(Refund $refund): JsonResponse
    {
        return response()->json([
            'data' => $refund->only('id', 'status', 'amount_cents', 'error_message'),
            'message' => match ($refund->status) {
                'recusado' => 'O gateway recusou o estorno: '.$refund->error_message,
                'falha' => 'O gateway não respondeu. O pedido de estorno ficou guardado e será tentado de novo.',
                default => 'Estorno solicitado. O valor só aparece como devolvido depois da confirmação do gateway.',
            },
        ]);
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
        $before = $item->status;
        $item->update($data);
        Audit::log('solicitacao.'.$data['status'], $item, ['tipo' => $item->type, 'resposta' => $data['answer']], before: ['situacao' => $before], after: ['situacao' => $data['status']], order: $item->order);
        $item->user->notify(new PedidoAtualizado($item->order_id, 'Resposta à sua solicitação', $data['answer']));

        return response()->json(['data' => $item]);
    }
}
