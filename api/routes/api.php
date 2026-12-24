<?php

use App\Contact\ContactSettings;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileActivationController;
use App\Http\Controllers\WebhookController;
use App\Models\Order;
use App\Services\Payments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/status', fn () => ['status' => 'ok']);

    Route::prefix('catalogo')->controller(CatalogController::class)->group(function (): void {
        Route::get('/inicio', 'home');
        Route::get('/categorias', 'categories');
        Route::get('/produtos', 'index');
        Route::get('/produtos/{slug}', 'show');
    });

    Route::post('/webhooks/mercadopago', [WebhookController::class, 'mercadoPago']);

    Route::controller(AuthController::class)->group(function (): void {
        Route::middleware('throttle:sensivel')->group(function (): void {
            Route::post('/cadastro', 'register');
            Route::post('/entrar', 'login');
            Route::post('/email/confirmar', 'confirmEmail');
            Route::post('/email/reenviar', 'resendCode');
            Route::post('/senha/esqueci', 'forgotPassword');
            Route::post('/senha/redefinir', 'resetPassword');
        });
    });

    Route::post('/perfil/convite', [ProfileActivationController::class, 'preview'])->middleware('throttle:perfil');

    Route::middleware(['auth:sanctum', 'ativo', 'sessao'])->group(function (): void {
        Route::get('/eu', [AuthController::class, 'me']);
        Route::post('/sair', [AuthController::class, 'logout']);

        Route::prefix('conta')->controller(AccountController::class)->group(function (): void {
            Route::middleware('throttle:sensivel')->group(function (): void {
                Route::post('/confirmar-senha', 'confirmPassword');
                Route::put('/senha', 'updatePassword');
                Route::post('/excluir', 'destroy');
                Route::post('/mfa/confirmar', 'confirmMfa');
                Route::post('/mfa/desativar', 'disableMfa');
                Route::post('/mfa/codigos', 'renewRecoveryCodes');
            });
            Route::post('/mfa', 'startMfa')->middleware('password.confirm');
            Route::get('/sessoes', 'sessions');
            Route::delete('/sessoes', 'destroyOtherSessions');
            Route::get('/enderecos', 'addresses');
            Route::post('/enderecos', 'storeAddress');
            Route::delete('/enderecos/{id}', 'destroyAddress')->whereNumber('id');
        });

        Route::controller(ContactController::class)->group(function (): void {
            Route::get('/conta/dados', 'show');
            Route::put('/conta/dados', 'update')->middleware('throttle:sensivel');
            Route::get('/cep/{cep}', 'cep')->where('cep', '\d{8}')->middleware('throttle:perfil');
            // Recusadas enquanto o canal estiver desligado no painel.
            Route::middleware(['verified', 'throttle:sensivel'])->group(function (): void {
                Route::post('/conta/telefone/codigo', 'sendCode');
                Route::post('/conta/telefone/confirmar', 'confirmCode');
            });
        });

        Route::middleware('verified')->group(function (): void {
            // Ativação do novo perfil pela própria pessoa convidada.
            Route::get('/perfil/pendente', [ProfileActivationController::class, 'pending']);
            Route::prefix('perfil')->middleware('throttle:perfil')->controller(ProfileActivationController::class)->group(function (): void {
                Route::post('/confirmar', 'confirm');
                Route::post('/codigo', 'sendCode');
                Route::post('/codigo/confirmar', 'verifyCode');
                Route::post('/ativar', 'activate');
            });

            Route::get('/carrinho', [CartController::class, 'show']);
            Route::put('/carrinho', [CartController::class, 'update']);

            Route::prefix('pedidos')->controller(OrderController::class)->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('/{id}', 'show');
                Route::post('/{id}/pagar', 'pay');
                Route::post('/{id}/cancelar', 'cancel');
                Route::post('/{id}/recebido', 'confirmDelivery');
                Route::post('/{id}/solicitacoes', 'requestChange');
            });

            Route::post('/avaliacoes/{productId}', [OrderController::class, 'review'])->whereNumber('productId');
            Route::get('/favoritos', [FavoriteController::class, 'index']);
            Route::put('/favoritos/{id}', [FavoriteController::class, 'store'])->whereNumber('id');
            Route::delete('/favoritos/{id}', [FavoriteController::class, 'destroy'])->whereNumber('id');

            // Toda rota do painel exige uma permissão, que por sua vez exige a verificação em duas etapas.
            Route::prefix('admin')->whereNumber(['id', 'imageId', 'variantId'])->group(function (): void {
                Route::controller(Admin\OrderController::class)->group(function (): void {
                    Route::get('/pedidos', 'index')->middleware('permissao:pedidos.ver');
                    Route::put('/pedidos/{order}/situacao', 'advance')->middleware('permissao:pedidos.operar');
                    Route::post('/pedidos/{order}/reembolsar', 'refund')->middleware(['permissao:pagamentos.reembolsar', 'password.confirm']);
                    Route::post('/estornos/{refund}/repetir', 'retryRefund')->middleware(['permissao:pagamentos.reembolsar', 'password.confirm']);
                    Route::get('/solicitacoes', 'requests')->middleware('permissao:solicitacoes.gerir');
                    Route::put('/solicitacoes/{id}', 'answer')->middleware('permissao:solicitacoes.gerir');
                });

                Route::controller(Admin\ProductController::class)->group(function (): void {
                    Route::middleware('permissao:produtos.gerir')->group(function (): void {
                        Route::get('/produtos', 'index');
                        Route::post('/produtos', 'store');
                        Route::get('/produtos/{id}', 'show');
                        Route::put('/produtos/{id}', 'update');
                        Route::post('/produtos/{id}/fotos', 'storeImage');
                        Route::delete('/produtos/{id}/fotos/{imageId}', 'destroyImage');
                        Route::post('/categorias', 'storeCategory');
                        Route::delete('/categorias/{id}', 'destroyCategory');
                        Route::post('/marcas', 'storeBrand');
                    });
                    Route::post('/estoque/{variantId}', 'moveStock')->middleware('permissao:estoque.gerir');
                    Route::get('/estoque/movimentos', 'movements')->middleware('permissao:estoque.gerir');
                });

                Route::controller(Admin\ReportController::class)->group(function (): void {
                    Route::get('/pendencias', 'pending')->middleware('permissao:pedidos.ver');
                    Route::get('/estoque/baixo', 'stock')->middleware('permissao:estoque.gerir');
                    Route::get('/relatorio', 'show')->middleware('permissao:relatorios.ver');
                    Route::get('/exportar/{type}', 'export')->whereIn('type', ['pedidos', 'estoque'])->middleware('permissao:relatorios.ver');
                });

                Route::controller(Admin\PaymentSettingsController::class)->middleware('permissao:pagamentos.configurar')->group(function (): void {
                    Route::get('/pagamentos', 'show');
                    // Senha digitada há no máximo 15 minutos.
                    Route::put('/pagamentos', 'update')->middleware(['throttle:sensivel', 'password.confirm:,900']);
                });

                Route::prefix('contato')->controller(Admin\ContactSettingsController::class)->middleware('permissao:contato.configurar')
                    ->whereIn('channel', array_keys(ContactSettings::CHANNELS))->group(function (): void {
                        Route::get('/', 'show');
                        Route::middleware(['throttle:sensivel', 'password.confirm'])->group(function (): void {
                            Route::put('/', 'updateLimits');
                            Route::put('/{channel}', 'updateProvider');
                            Route::post('/{channel}/testar', 'test');
                            Route::post('/{channel}/conferir', 'confirmTest');
                            Route::put('/{channel}/situacao', 'toggle');
                        });
                    });

                Route::controller(Admin\UserController::class)->middleware('permissao:usuarios.gerir')->group(function (): void {
                    Route::get('/usuarios', 'index');
                    Route::get('/usuarios/{id}/historico', 'history');
                    Route::middleware('password.confirm')->group(function (): void {
                        Route::put('/usuarios/{id}', 'suspend');
                        Route::put('/usuarios/{id}/perfil', 'changeProfile');
                        Route::post('/alteracoes-de-perfil/{id}/reenviar', 'resend');
                        Route::post('/alteracoes-de-perfil/{id}/cancelar', 'cancel');
                    });
                });

                Route::controller(Admin\StoreController::class)->group(function (): void {
                    Route::middleware('permissao:promocoes.gerir')->group(function (): void {
                        Route::get('/cupons', 'coupons');
                        Route::post('/cupons', 'saveCoupon');
                        Route::put('/cupons/{id}', 'saveCoupon');
                    });
                    Route::middleware('permissao:entregas.gerir')->group(function (): void {
                        Route::get('/entregas', 'shippingMethods');
                        Route::post('/entregas', 'saveShippingMethod');
                        Route::put('/entregas/{id}', 'saveShippingMethod');
                    });
                    Route::middleware('permissao:vitrine.gerir')->group(function (): void {
                        Route::get('/banners', 'banners');
                        Route::post('/banners', 'saveBanner');
                        Route::post('/banners/{id}', 'saveBanner');
                        Route::delete('/banners/{id}', 'destroyBanner');
                        Route::get('/avaliacoes', 'reviews');
                        Route::put('/avaliacoes/{id}', 'moderateReview');
                    });
                    Route::get('/clientes', 'customers')->middleware('permissao:clientes.ver');
                });

                Route::prefix('auditoria')->controller(Admin\AuditController::class)->group(function (): void {
                    Route::middleware('permissao:auditoria.ver')->group(function (): void {
                        Route::get('/', 'index');
                        Route::get('/resumo', 'summary');
                        Route::get('/opcoes', 'options');
                        Route::get('/{id}', 'show');
                    });
                    Route::middleware(['permissao:auditoria.exportar', 'throttle:sensivel'])->group(function (): void {
                        Route::get('/exportar', 'export');
                        Route::post('/conferir', 'verify');
                    });
                    // Não há como alterar nem apagar. Quem tentar recebe recusa e fica registrado.
                    Route::match(['post', 'put', 'patch', 'delete'], '/{qualquer?}', 'refuse')->where('qualquer', '.*')->middleware('permissao:auditoria.ver');
                });
            });
        });
    });

    // Demonstração local: confirma o pagamento sem provedor. A rota não existe em produção.
    if (app()->environment('local', 'testing')) {
        Route::post('/dev/pedidos/{id}/pagar', function (Request $request, string $id, Payments $payments) {
            $order = $request->user()->orders()->findOrFail($id);
            abort_unless(config('loja.gateway') === 'simulado', 404);
            $payments->receive('dev-'.Order::findOrFail($order->id)->id, 'sim-'.$order->id);

            return ['message' => 'Pagamento simulado.'];
        })->middleware('auth:sanctum');
    }
});
