<?php

namespace App\Http\Controllers\Client\Billing;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\StatementOfAccount;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StatementController extends Controller
{
    public function index(Request $request)
    {
        $statement = $this->statement($request);

        return view('client.billing.statement', compact('statement'));
    }

    /**
     * The statement as a PDF in the invoice's house style, streamed inline like
     * the invoice PDF.
     */
    public function download(Request $request)
    {
        $statement = $this->statement($request);
        $customer = $statement->customer;

        $logoPath = public_path('nrh-logo.png');
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
            : '';

        $company = config('billing.company');
        $bank = config('billing.bank');

        $pdf = Pdf::loadView('client.billing.statement-pdf', compact('customer', 'statement', 'logoSrc', 'company', 'bank'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream('statement-'.$statement->to->format('Ymd').'.pdf');
    }

    /**
     * The signed-in customer's statement for the requested period (display
     * timezone). Defaults to the start of the month two months back through
     * today; a reversed range is swapped rather than rejected. Same defaults as
     * the admin portal's statement page.
     */
    private function statement(Request $request): StatementOfAccount
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $tz = config('app.display_timezone');
        $today = now()->inDisplayTz();

        $from = $request->filled('from')
            ? Carbon::parse($request->from, $tz)
            : $today->copy()->subMonthsNoOverflow(2)->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to, $tz) : $today->copy();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $customer = Customer::findOrFail(session('client_customer_id'));

        return new StatementOfAccount($customer, $from, $to);
    }
}
