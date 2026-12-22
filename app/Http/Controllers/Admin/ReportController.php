<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const TIMEZONE = 'America/Sao_Paulo';

    /** O que precisa de atenção agora. Não mostra valores: toda a equipe pode ver. */
    public function pending(): JsonResponse
    {
        return response()->json(['data' => [
            'to_prepare' => Order::where('status', 'pago')->count(),
            'to_ship' => Order::whereIn('status', ['em_preparacao', 'pronto_para_envio'])->count(),
            'requests' => OrderRequest::where('status', 'solicitada')->count(),
            'refunds' => Payment::where('status', 'reembolso_pendente')->count(),
            'reviews' => Review::where('status', 'pendente')->count(),
            'low_stock' => $this->lowStock()->count(),
        ]]);
    }

    public function show(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $paid = Order::whereBetween('paid_at', [$from, $to]);
        $sold = (clone $paid)->where('status', '!=', 'reembolsado');
        $orders = (clone $sold)->count();
        $total = (int) (clone $sold)->sum('total_cents');
        $items = fn (): Builder => DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->whereBetween('orders.paid_at', [$from, $to])->where('orders.status', '!=', 'reembolsado');
        $value = 'sum(order_items.quantity * order_items.unit_price_cents) as total_cents, sum(order_items.quantity) as quantity';

        return response()->json(['data' => [
            'sales_cents' => $total,
            'orders' => $orders,
            'average_cents' => $orders ? intdiv($total, $orders) : 0,
            'discount_cents' => (int) (clone $sold)->sum('discount_cents'),
            'shipping_cents' => (int) (clone $sold)->sum('shipping_cents'),
            'refunded_cents' => (int) (clone $paid)->where('status', 'reembolsado')->sum('total_cents'),
            'pending_cents' => (int) Order::where('status', 'aguardando_pagamento')->sum('total_cents'),
            'cost_cents' => (int) $items()->sum(DB::raw('order_items.quantity * coalesce(order_items.unit_cost_cents, 0)')),
            'items_without_cost' => (int) $items()->whereNull('order_items.unit_cost_cents')->sum('order_items.quantity'),
            'new_customers' => User::where('role', 'cliente')->whereBetween('created_at', [$from, $to])->count(),
            'returning_customers' => DB::query()->fromSub(Order::whereNotNull('paid_at')->select('user_id')->groupBy('user_id')
                ->havingRaw('count(*) > 1')->havingRaw('max(paid_at) >= ?', [$from]), 'repeat_buyers')->count(),
            'top_products' => $items()->groupBy('products.id', 'products.name')->selectRaw("products.name, {$value}")->orderByDesc('total_cents')->limit(10)->get(),
            'categories' => $items()->join('categories', 'categories.id', '=', 'products.category_id')
                ->groupBy('categories.id', 'categories.name')->selectRaw("categories.name, {$value}")->orderByDesc('total_cents')->limit(10)->get(),
        ]]);
    }

    public function stock(): JsonResponse
    {
        return response()->json($this->lowStock()->with('product:id,name')->orderBy('stock')->paginate(30));
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        Audit::log('exportacao.'.$type, details: ['de' => $from->toDateString(), 'ate' => $to->toDateString()]);

        // Sem nome, e-mail ou endereço: o relatório de vendas não precisa de dados pessoais.
        [$header, $rows] = match ($type) {
            'pedidos' => [
                ['Pedido', 'Pago em', 'Situação', 'Produtos', 'Desconto', 'Frete', 'Total'],
                Order::whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->lazy()->map(fn (Order $order) => [
                    $order->id, $order->paid_at->timezone(self::TIMEZONE)->format('d/m/Y H:i'), $order->status, $this->money($order->items_cents),
                    $this->money($order->discount_cents), $this->money($order->shipping_cents), $this->money($order->total_cents),
                ]),
            ],
            'estoque' => [
                ['Produto', 'Opção', 'SKU', 'Preço', 'Estoque', 'Mínimo', 'Ativo'],
                ProductVariant::with('product:id,name')->orderBy('id')->lazy()->map(fn (ProductVariant $variant) => [
                    $variant->product->name, $variant->name, $variant->sku, $this->money($variant->currentPrice()),
                    $variant->stock, $variant->min_stock, $variant->active ? 'sim' : 'não',
                ]),
            ],
        };

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';', escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map($this->safeCell(...), $row), ';', escape: '');
            }
            fclose($out);
        }, "{$type}-{$from->timezone(self::TIMEZONE)->format('Y-m-d')}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function lowStock()
    {
        return ProductVariant::where('active', true)->whereColumn('stock', '<=', 'min_stock')
            ->whereHas('product', fn ($q) => $q->where('status', 'ativo'));
    }

    /** @return array{Carbon, Carbon} */
    private function period(Request $request): array
    {
        $data = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d']]);
        $day = fn (?string $date, Carbon $default) => $date ? Carbon::createFromFormat('Y-m-d', $date, self::TIMEZONE) : $default;

        return [
            $day($data['de'] ?? null, now(self::TIMEZONE)->subDays(29))->startOfDay()->utc(),
            $day($data['ate'] ?? null, now(self::TIMEZONE))->endOfDay()->utc(),
        ];
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }

    /** Impede que um texto seja executado como fórmula ao abrir a planilha. */
    private function safeCell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
