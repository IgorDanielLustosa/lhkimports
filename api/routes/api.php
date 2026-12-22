<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Seller;
use App\Http\Controllers\WebhookController;
use App\Models\Order;
use App\Services\Payments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/status', fn () => ['status' => 'ok']);

    Route::prefix('catalogo')->controller(CatalogController::class)->group(function (): void {
        Route::get('/categorias', 'categories');
        Route::get('/produtos', 'index');
        Route::get('/produtos/{slug}', 'show');
    });

    Route::post('/webhooks/mercadopago', [WebhookController::class, 'mercadoPago']);

    Route::controller(AuthController::class)->group(function (): void {
        Route::middleware('throttle:sensivel')->group(function (): void {
            Route::post('/cadastro', 'register');
            Route::post('/entrar', 'login');
            Route::post('/senha/esqueci', 'forgotPassword');
            Route::post('/senha/redefinir', 'resetPassword');
        });
        Route::get('/email/verificar/{id}/{hash}', 'verifyEmail')->whereNumber('id')->middleware('signed')->name('verification.verify');
    });

    Route::middleware(['auth:sanctum', 'ativo'])->group(function (): void {
        Route::get('/eu', [AuthController::class, 'me']);
        Route::post('/sair', [AuthController::class, 'logout']);
        Route::post('/email/reenviar', [AuthController::class, 'resendVerification'])->middleware('throttle:sensivel');

        Route::prefix('conta')->controller(AccountController::class)->group(function (): void {
            Route::middleware('throttle:sensivel')->group(function (): void {
                Route::post('/confirmar-senha', 'confirmPassword');
                Route::put('/senha', 'updatePassword');
                Route::post('/mfa/confirmar', 'confirmMfa');
                Route::post('/mfa/desativar', 'disableMfa');
            });
            Route::post('/mfa', 'startMfa')->middleware('password.confirm');
            Route::get('/sessoes', 'sessions');
            Route::delete('/sessoes', 'destroyOtherSessions');
            Route::get('/enderecos', 'addresses');
            Route::post('/enderecos', 'storeAddress');
            Route::delete('/enderecos/{id}', 'destroyAddress')->whereNumber('id');
        });

        Route::middleware('verified')->group(function (): void {
            Route::get('/carrinho', [CartController::class, 'show']);
            Route::put('/carrinho', [CartController::class, 'update']);

            Route::prefix('pedidos')->controller(OrderController::class)->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show');
                Route::post('/{id}/pagar', 'pay');
                Route::post('/{id}/cancelar', 'cancel');
                Route::post('/{id}/entregas/{sellerOrderId}/confirmar', 'confirmDelivery')->whereNumber('sellerOrderId');
            });

            Route::post('/loja', [Seller\StoreController::class, 'apply']);
            Route::get('/loja', [Seller\StoreController::class, 'show']);

            Route::prefix('loja')->middleware('vendedor')->group(function (): void {
                Route::put('/', [Seller\StoreController::class, 'update']);
                Route::get('/carteira', [Seller\StoreController::class, 'wallet']);
                Route::post('/repasses', [Seller\StoreController::class, 'requestPayout'])->middleware('password.confirm');
                Route::get('/pedidos', [Seller\OrderController::class, 'index']);
                Route::post('/pedidos/{id}/enviar', [Seller\OrderController::class, 'ship'])->whereNumber('id');

                Route::prefix('produtos')->controller(Seller\ProductController::class)
                    ->whereNumber(['id', 'variantId', 'imageId'])->group(function (): void {
                        Route::get('/', 'index');
                        Route::post('/', 'store');
                        Route::get('/{id}', 'show');
                        Route::put('/{id}', 'update');
                        Route::post('/{id}/variacoes/{variantId}/estoque', 'moveStock');
                        Route::post('/{id}/fotos', 'storeImage');
                        Route::delete('/{id}/fotos/{imageId}', 'destroyImage');
                    });
            });

            Route::prefix('admin')->controller(AdminController::class)->whereNumber('id')->group(function (): void {
                Route::get('/resumo', 'summary')->middleware('permissao:pedidos.ver');
                Route::get('/pedidos', 'orders')->middleware('permissao:pedidos.ver');
                Route::post('/entregas/{id}/confirmar', 'deliver')->middleware('permissao:pedidos.ver');
                Route::post('/pedidos/{order}/reembolsar', 'refund')->middleware(['permissao:pedidos.reembolsar', 'password.confirm']);
                Route::get('/lojas', 'stores')->middleware('permissao:lojas.gerir');
                Route::put('/lojas/{id}', 'updateStore')->middleware('permissao:lojas.gerir');
                Route::put('/lojas/{id}/comissao', 'updateCommission')->middleware(['permissao:comissoes.gerir', 'password.confirm']);
                Route::get('/produtos', 'products')->middleware('permissao:produtos.moderar');
                Route::put('/produtos/{id}', 'moderateProduct')->middleware('permissao:produtos.moderar');
                Route::post('/categorias', 'storeCategory')->middleware('permissao:categorias.gerir');
                Route::get('/repasses', 'payouts')->middleware('permissao:repasses.gerir');
                Route::put('/repasses/{id}', 'settlePayout')->middleware(['permissao:repasses.gerir', 'password.confirm']);
                Route::get('/usuarios', 'users')->middleware('permissao:usuarios.gerir');
                Route::put('/usuarios/{id}', 'updateUser')->middleware(['permissao:usuarios.gerir', 'password.confirm']);
                Route::get('/auditoria', 'audit')->middleware('permissao:auditoria.ver');
            });
        });
    });

    // Demonstração local: confirma o pagamento sem provedor. A rota não existe em produção.
    if (app()->environment('local', 'testing')) {
        Route::post('/dev/pedidos/{id}/pagar', function (Request $request, string $id, Payments $payments) {
            $order = $request->user()->orders()->findOrFail($id);
            abort_unless(config('marketplace.gateway') === 'simulado', 404);
            $payments->receive('dev-'.Order::findOrFail($order->id)->id, 'sim-'.$order->id);

            return ['message' => 'Pagamento simulado.'];
        })->middleware('auth:sanctum');
    }
});
