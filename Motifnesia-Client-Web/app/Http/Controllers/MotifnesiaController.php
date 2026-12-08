<?php

namespace App\Http\Controllers;

use App\Support\MotifnesiaApi;
use App\Support\PageData;
use App\Support\Viewer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class MotifnesiaController
{
    private const AUTH_VIEWS = [
        'auth.login' => 'auth.login',
        'auth.register' => 'auth.register',
        'auth.forgot' => 'auth.forgot',
    ];

    private const ADMIN_PAGES = [
        'admin.payments.index' => ['is-finance', 'admin/order-status', 'admin.pages.orderStatus'],
        'admin.packing.index' => ['is-gudang', 'admin/order-status', 'admin.pages.packing'],
    ];

    public function __invoke(Request $request, MotifnesiaApi $api)
    {
        try {
            return $this->handle($request, $api);
        } catch (ConnectionException $exception) {
            report($exception);
            abort(503, 'Server Motifnesia sedang tidak dapat dihubungi.');
        }
    }

    private function handle(Request $request, MotifnesiaApi $api)
    {
        Auth::guard()->forgetUser();
        $session = $request->session();
        $token = $session->get('motifnesia_token');
        $name = $request->route()->getName();
        $adminPage = self::ADMIN_PAGES[$name] ?? null;
        if (! $token && ($adminPage || in_array($name, ['admin.return-inspections.index', 'admin.refunds.index'], true))) {
            return redirect()->route('auth.login');
        }

        $path = match ($name) {
            'customer.checkout.index', 'customer.checkout.store' => 'checkout/midtrans',
            default => $adminPage[1] ?? $request->path(),
        };

        if ($name === 'home' || isset(self::AUTH_VIEWS[$name])) {
            if ($token) {
                $response = $api->send($request, 'viewer', $token);
                if ($response->unauthorized()) {
                    $session->forget('motifnesia_token');
                } else {
                    abort_unless($response->successful(), 503, 'Sesi Motifnesia tidak dapat diperiksa.');

                    return redirect($this->viewerHome($response->json('viewer') ?? []));
                }
            }

            return $name === 'home' ? redirect()->route('customer.home') : view(self::AUTH_VIEWS[$name]);
        }

        $response = $api->send($request, $path, $token);
        if ($response->unauthorized() && $token) {
            $session->forget('motifnesia_token');
            if (in_array($name, ['customer.home', 'customer.search.live', 'customer.product.detail'], true)) {
                $response = $api->send($request, $path);
            }
        }

        if ($name === 'auth.logout' && ($response->successful() || $response->unauthorized())) {
            $session->invalidate();
            $session->regenerateToken();

            return redirect()->route('auth.login')->with('success', 'Berhasil logout.');
        }

        $contentType = $response->header('Content-Type');
        if (! str_contains($contentType, 'json')) {
            $isDocument = $name === 'admin.reports.export'
                || ($name === 'admin.stock-procurements.po' && $contentType === 'application/pdf');
            $isProof = in_array($name, ['admin.orders.payment.proof', 'admin.returns.proof', 'customer.returns.proof',
                'admin.orders.shipment.photo', 'customer.orders.shipment.photo'], true)
                && in_array($contentType, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
            abort_unless($response->successful() && ($isDocument || $isProof), 502);

            return response($response->body(), $response->status(), [
                'Content-Type' => $contentType,
                'Content-Disposition' => $response->header('Content-Disposition'),
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $payload = $response->json();
        if ($response->successful() && $name === 'auth.doLogin') {
            $session->regenerate();
            $session->put('motifnesia_token', $payload['token']);
            $chat = $session->pull('motifnesia_chat_intended');
            $viewer = $payload['viewer'] ?? [];

            return redirect(($viewer['role'] ?? null) === 'customer' && $chat ? $chat : $this->viewerHome($viewer))
                ->with('success', $payload['message'] ?? 'Berhasil login!');
        }

        if ($response->successful() && ($adminPage || isset($payload['page']))) {
            if (isset($payload['viewer'])) {
                Auth::guard()->setUser(new Viewer($payload['viewer']));
            }

            if ($adminPage) {
                abort_unless(Gate::allows($adminPage[0]), 403);
            }

            if ($name === 'admin.orders.status' && ! Gate::allows('is-kasir')) {
                return match ($payload['viewer']['admin_role'] ?? null) {
                    'gudang' => redirect()->route('admin.packing.index'),
                    'finance' => redirect()->route('admin.payments.index'),
                    default => abort(403),
                };
            }

            return response()->view($adminPage[2] ?? $payload['page'], PageData::decode($payload['data'] ?? []))
                ->header('Cache-Control', 'no-store');
        }

        if ($request->expectsJson()) {
            return response()->json($payload, $response->status())->header('Cache-Control', 'no-store');
        }

        if ($response->unauthorized()) {
            if ($name === 'customer.chat.index') {
                $session->put('motifnesia_chat_intended', route('customer.chat.index', $request->only('product_id'), absolute: false));
            }
            return redirect()->route('auth.login')->with('error', $payload['message']);
        }

        $target = MotifnesiaApi::localPath($payload['redirect'] ?? null);
        if ($response->unprocessableEntity() && in_array($name, ['admin.reports.sales', 'admin.reports.export', 'admin.warehouse-reports.index'], true)) {
            $target = route($name === 'admin.reports.export' ? 'admin.reports.sales' : $name, absolute: false);
        }
        if ($name === 'admin.stock-procurements.store' && $response->successful() && isset($payload['flash']['success'])) {
            $target = route('admin.stock-procurements.index', absolute: false);
        }
        if ($target || $response->unprocessableEntity() || ($name === 'auth.doLogin' && $response->forbidden())) {
            $redirect = redirect($target ?? $api->previousPath($request))->with($payload['flash'] ?? []);
            if (! $response->successful()) {
                $redirect->withErrors(($payload['errors'] ?? []) ?: ['form' => $payload['message'] ?? 'Periksa kembali formulir.'])
                    ->withInput($request->except([
                        '_token', '_method', 'password', 'password_confirmation', 'secret_answer',
                        'new_password', 'new_password_confirmation', 'payment_number',
                    ]));
                if (isset($payload['message'])) {
                    $redirect->with('error', $payload['message']);
                }
            }

            return $redirect;
        }

        if ($response->successful()) {
            return response()->json($payload, $response->status());
        }

        abort($response->serverError() ? 502 : $response->status());
    }

    private function viewerHome(array $viewer): string
    {
        if (($viewer['role'] ?? null) === 'admin') {
            return match ($viewer['admin_role'] ?? null) {
                'kasir' => '/admin/order-status',
                'finance' => '/admin/payments',
                default => MotifnesiaApi::localPath($viewer['home'] ?? null) ?? '/admin/notifications',
            };
        }

        return MotifnesiaApi::localPath($viewer['home'] ?? null) ?? '/homePage';
    }
}
