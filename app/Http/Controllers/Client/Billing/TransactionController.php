<?php

namespace App\Http\Controllers\Client\Billing;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\PaymentReceipt;
use Barryvdh\DomPDF\Facade\Pdf;

class TransactionController extends Controller
{
    public function index()
    {
        $customerId = session('client_customer_id');

        $transactions = Transaction::where('customer_id', $customerId)
            ->latest()
            ->get();

        return view('client.billing.transactions', compact('transactions'));
    }

    /**
     * Only completed payments carry a receipt number (issued by the admin
     * portal when the payment is recorded); anything else has no receipt.
     */
    public function receipt(string $id)
    {
        $transaction = $this->receiptTransaction($id);
        $receipt = new PaymentReceipt($transaction);

        return view('client.billing.transaction-receipt', compact('transaction', 'receipt'));
    }

    /** The official receipt PDF — same template the admin portal prints. */
    public function receiptPdf(string $id)
    {
        $transaction = $this->receiptTransaction($id);

        $logoPath = public_path('nrh-logo.png');
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
            : '';

        $pdf = Pdf::loadView('client.billing.receipt-pdf', [
            'receipt' => new PaymentReceipt($transaction),
            'logoSrc' => $logoSrc,
            'company' => config('billing.company'),
            'enquiryEmails' => config('billing.receipt_enquiry_emails'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($transaction->receipt_number.'.pdf');
    }

    private function receiptTransaction(string $id): Transaction
    {
        return Transaction::with('customer')
            ->where('customer_id', session('client_customer_id'))
            ->whereNotNull('receipt_number')
            ->findOrFail(hdecode($id));
    }
}
