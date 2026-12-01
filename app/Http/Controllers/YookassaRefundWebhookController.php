<?php

namespace App\Http\Controllers;

use App\Services\YookassaPayments;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class YookassaRefundWebhookController extends Controller
{
    public function __invoke(Request $request, YookassaPayments $payments): Response
    {
        $notification = $request->json();
        if ($notification->get('type') !== 'notification' || $notification->get('event') !== 'refund.succeeded') {
            return response('', 200);
        }

        $refundId = data_get($notification->all(), 'object.id');
        $paymentId = data_get($notification->all(), 'object.payment_id');
        if (! is_string($refundId) || ! Str::isUuid($refundId) || ! is_string($paymentId) || ! Str::isUuid($paymentId)) {
            return response('', 400);
        }

        try {
            return response('', $payments->syncRefund($refundId, $paymentId) ? 200 : 503);
        } catch (ValidationException) {
            return response('', 503);
        }
    }
}
