<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountPresenter;
use App\Jobs\ConfirmGatewayPayment;
use App\Models\Competition;
use App\Models\Order;
use App\Models\User;
use App\Payments\CashflowsGateway;
use App\Payments\GatewayAnswer;
use App\Payments\PaymentGateway;
use App\Services\FreeEntry;
use App\Services\Orders;
use App\Services\Pricing;
use App\Services\Reveal;
use App\Tracking\MetaEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    private function present(): AccountPresenter
    {
        return app(AccountPresenter::class);
    }

    public function price(Request $r, Pricing $pricing): JsonResponse
    {
        $d = $this->validateLines($r);
        $p = $pricing->price($d['lines'], $r->user(), $d['promoCode'] ?? null);
        unset($p['competitions'], $p['subtotalPence']);

        return response()->json($p);
    }

    public function checkout(Request $r, Orders $orders): JsonResponse
    {
        $d = $this->validateLines($r) + $r->validate([
            'payWith' => ['required', 'in:wallet,card'],
            'useWallet' => ['sometimes', 'boolean'],
            'requestId' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);
        $res = $orders->checkout($r->user(), $d['lines'], $d['payWith'], (bool) ($d['useWallet'] ?? false), $d['promoCode'] ?? null, $d['requestId']);
        app(MetaEvents::class)->remember($r, $r->user(), 'Purchase', $res['order']->number, $res['order']);

        return response()->json([
            'order' => ['number' => $res['order']->number, 'status' => $res['order']->status],
            'next' => $res['next'],
            'redirectUrl' => $res['redirectUrl'],
        ], 201);
    }

    /** Claim the one free ticket for a free-to-enter competition (docs/free-entry.md). No Purchase event: nothing is paid. */
    public function freeEntry(Request $r, string $slug, FreeEntry $free): JsonResponse
    {
        $c = Competition::query()->published()->where('slug', $slug)->firstOrFail();
        $order = $free->claim($r->user(), $c);

        return response()->json(['order' => ['number' => $order->number, 'status' => $order->status]], 201);
    }

    public function show(Request $r, string $number): JsonResponse
    {
        return response()->json($this->present()->order($this->own($r->user(), $number)));
    }

    /** The return pages and the order page: ask the gateway, then report. */
    public function return(Request $r, string $number, Orders $orders): JsonResponse
    {
        $d = $r->validate(['leftAs' => ['sometimes', 'nullable', 'in:failed,cancelled']]);
        $o = $orders->syncWithGateway($this->own($r->user(), $number), $d['leftAs'] ?? null);

        return response()->json($this->present()->order($o));
    }

    public function play(Request $r, string $number, Reveal $reveal): JsonResponse
    {
        $o = $this->own($r->user(), $number);
        abort_unless($o->status === 'paid', 409, "This order isn't paid yet.");

        return response()->json($reveal->forOrder($o, $r->user()));
    }

    /**
     * Cashflows' notification. Never trusted: the order is found only by the job reference stored at
     * checkout, and confirmed only after asking Cashflows about that job.
     */
    public function webhook(Request $r, PaymentGateway $gateway): JsonResponse
    {
        $ref = $r->input('paymentJobReference');
        if (! GatewayAnswer::isReference($ref)) {
            return response()->json(['message' => 'Invalid notification'], 400);
        }
        // Cashflows counts a notification as delivered only when we answer 200 echoing the references it sent
        // (anything else is retried for a month, with a failed-notification email each time). Only well-formed
        // references are echoed, and the reply says nothing about the order.
        $pay = $r->input('paymentReference');
        $ack = response()->json(['paymentJobReference' => $ref, 'paymentReference' => GatewayAnswer::isReference($pay) ? $pay : '']);
        // Nothing in the message is trusted either way (the job asks Cashflows itself). A wrong signature is
        // acknowledged so it isn't retried, but acts on nothing.
        if ($r->hasHeader('Hash') && $gateway instanceof CashflowsGateway && ! $gateway->signatureValid($r->getContent(), (string) $r->header('Hash'))) {
            Log::warning('Cashflows notification with a wrong signature');

            return $ack;
        }
        $o = Order::query()->where('gateway_ref', $ref)->first();
        if (! $o) {
            Log::warning('Cashflows notification for an unknown payment job');

            return $ack;
        }
        // Answer Cashflows at once; asking it about the payment and issuing tickets happen in the background
        // (Cashflows gives up on a slow answer and emails a failed-notification warning).
        if (! in_array($o->status, ['paid', 'refunded'], true)) {
            ConfirmGatewayPayment::dispatch($o->id);
        }

        return $ack;
    }

    private function own(User $u, string $number): Order
    {
        return Order::query()->where('number', $number)->where('user_id', $u->id)->firstOrFail();
    }

    private function validateLines(Request $r): array
    {
        return $r->validate([
            'lines' => ['required', 'array', 'min:1', 'max:'.Pricing::MAX_LINES],
            'lines.*.competitionId' => ['required', 'string', 'max:64'],
            // A bundle line's quantity is ignored (the site sends 0); single tickets need at least one.
            'lines.*.quantity' => ['required_without:lines.*.bundleId', 'nullable', 'integer', 'min:0', 'max:100000'],
            'lines.*.bundleId' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'lines.*.boxId' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+$/'],
            'promoCode' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);
    }
}
