<?php

use App\Models\Invoice;
use Tests\Support\Fixtures;

/**
 * Staff set an invoice's PO number in the admin portal; the customer sees it on
 * the invoice page and in the "P.O No" box on the PDF, with NIL when unset.
 */
beforeEach(function () {
    Fixtures::seedRoles();
    $this->customerId = Fixtures::customer();
    Fixtures::agreement($this->customerId, 'monthly');
    $this->accounts = Fixtures::user($this->customerId, 'Accounts');

    $this->pdfHtml = fn (Invoice $invoice) => (string) $this->view('client.billing.invoice-pdf', [
        'invoice' => $invoice->load(['items', 'customer.agreements', 'screeningRequests']),
        'logoSrc' => '',
        'bank' => config('billing.bank'),
        'company' => config('billing.company'),
        'chequePayee' => config('billing.cheque_payee'),
        'paymentTerm' => '30 DAYS',
        'statusBadge' => 'badge-unpaid',
    ]);
});

it('shows the PO number on the invoice page and PDF', function () {
    $invoice = Invoice::find(Fixtures::invoice($this->customerId, ['po_number' => 'PO-CLIENT-42']));

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.invoices.show', hid($invoice->id)))
        ->assertOk()
        ->assertSee('PO-CLIENT-42');

    expect(($this->pdfHtml)($invoice))->toContain('PO-CLIENT-42');
});

it('prints NIL when the invoice has no PO number', function () {
    $invoice = Invoice::find(Fixtures::invoice($this->customerId));

    expect(($this->pdfHtml)($invoice))->toMatch('/P\.O No<\/td><td class="v">NIL</');
});
