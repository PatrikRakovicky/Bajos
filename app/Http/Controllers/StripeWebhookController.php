<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\User;
use App\Services\EscrowService;
use App\Services\SellerAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, EscrowService $escrow, SellerAccountService $sellers): Response
    {
        $event = $this->verifiedEvent($request);

        if (! $event) {
            return response('Invalid signature', 400);
        }

        $this->handle($event, $escrow, $sellers);

        return response('OK');
    }

    private function verifiedEvent(Request $request): ?Event
    {
        foreach (config('services.stripe.webhook_secrets') as $secret) {
            try {
                return Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
            } catch (SignatureVerificationException) {
                continue;
            } catch (UnexpectedValueException) {
                return null;
            }
        }

        return null;
    }

    private function handle(Event $event, EscrowService $escrow, SellerAccountService $sellers): void
    {
        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
            case 'checkout.session.async_payment_failed':
            case 'checkout.session.expired':
                $order = Order::query()->where('stripe_checkout_session_id', $object->id)->first();

                if ($order) {
                    $escrow->syncCheckout($order);
                }
                break;

            case 'charge.dispute.created':
                $escrow->chargebackOpened((string) $object->charge);
                break;

            case 'account.updated':
                $seller = User::query()->where('stripe_account_id', $object->id)->first();

                if ($seller) {
                    $sellers->refresh($seller);
                }
                break;
        }
    }
}
