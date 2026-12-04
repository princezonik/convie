<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Platform\Support\Money;
use App\Support\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The fake gateway's hosted payment page. Only for development. */
class FakeGatewayController extends Controller
{
    public function show(string $reference): View
    {
        $payment = $this->payment($reference);

        return view('fake-gateway', [
            'payment' => $payment,
            'amount' => Money::format($payment->amount_minor, $payment->currency),
        ]);
    }

    public function submit(Request $request, string $reference, Payments $payments): RedirectResponse
    {
        $outcome = $request->validate(['outcome' => ['required', 'in:success,failed']])['outcome'];
        $payment = $this->payment($reference);

        if ($payment->status === Payment::PENDING) {
            $payment->update(['fake_outcome' => $outcome]);
            $payments->confirm($payment);
        }

        $separator = str_contains($payment->callback_url, '?') ? '&' : '?';

        return redirect()->away($payment->callback_url.$separator.'reference='.$payment->reference);
    }

    private function payment(string $reference): Payment
    {
        abort_unless(config('payments.override') === 'fake', 404);

        return Payment::where('reference', $reference)->where('gateway', 'fake')->firstOrFail();
    }
}
