<?php

namespace App\Http\Controllers;

use App\Billing\Billing;
use App\Billing\BillingException;
use App\Billing\Gateway;
use Illuminate\Http\Request;

/** Stripe and Razorpay tell us here that a subscription changed. */
class BillingWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway)
    {
        $client = Gateway::ready()[$gateway] ?? abort(404);
        try {
            $id = $client->webhook($request);
        } catch (BillingException) {
            abort(400);
        }
        if ($id) {
            try {
                Billing::sync($client, $id);
            } catch (BillingException) {
                abort(503); // They send it again.
            }
        }

        return response()->noContent();
    }
}
