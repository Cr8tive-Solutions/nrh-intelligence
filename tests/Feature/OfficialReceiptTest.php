<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

/**
 * Official receipts. The admin portal numbers each completed payment
 * (RC-DDMMYY-NN) when it is recorded; customers view and download that
 * receipt here. Anything without a receipt number has no receipt.
 */
beforeEach(function () {
    Fixtures::seedRoles();
    $this->customerId = Fixtures::customer();
    Fixtures::agreement($this->customerId, 'monthly');
    $this->accounts = Fixtures::user($this->customerId, 'Accounts');

    Fixtures::invoice($this->customerId, ['number' => 'INV-RC-CLIENT', 'total' => 106.00]);
    $this->paymentId = Fixtures::transaction($this->customerId, [
        'reference' => 'INV-RC-CLIENT',
        'amount' => 106.00,
        'receipt_number' => 'RC-301126-'.random_int(10, 99),
        'payment_reference' => 'MBB-CLIENT-1',
    ]);
});

it('shows the customer their receipt and lets them download the PDF', function () {
    $receiptNumber = DB::table('transactions')->where('id', $this->paymentId)->value('receipt_number');

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions'))
        ->assertOk()
        ->assertSee(route('client.billing.transactions.receipt', hid($this->paymentId)));

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions.receipt', hid($this->paymentId)))
        ->assertOk()
        ->assertSee($receiptNumber)
        ->assertSee('MBB-CLIENT-1')
        ->assertSee('Invoice INV-RC-CLIENT is fully settled.');

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions.receipt.pdf', hid($this->paymentId)))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('has no receipt for a transaction without a receipt number', function () {
    $adjustmentId = Fixtures::transaction($this->customerId, ['type' => 'adjustment']);

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions'))
        ->assertOk()
        ->assertDontSee(route('client.billing.transactions.receipt', hid($adjustmentId)));

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions.receipt', hid($adjustmentId)))
        ->assertNotFound();

    $this->actingAs($this->accounts, 'customer_user')
        ->get(route('client.billing.transactions.receipt.pdf', hid($adjustmentId)))
        ->assertNotFound();
});

it('never shows another customer their receipt', function () {
    $outsider = Fixtures::user(Fixtures::customer(), 'Accounts');

    $this->actingAs($outsider, 'customer_user')
        ->get(route('client.billing.transactions.receipt', hid($this->paymentId)))
        ->assertNotFound();

    $this->actingAs($outsider, 'customer_user')
        ->get(route('client.billing.transactions.receipt.pdf', hid($this->paymentId)))
        ->assertNotFound();
});
