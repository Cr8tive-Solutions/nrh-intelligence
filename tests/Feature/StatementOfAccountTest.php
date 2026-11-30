<?php

use App\Models\Customer;
use App\Services\StatementOfAccount;
use Carbon\Carbon;
use Tests\Support\Fixtures;

/**
 * The client portal's Statement of Account. The ledger rules mirror the admin
 * portal's StatementOfAccount (covered in depth by its own test), so this file
 * pins the parts a customer depends on: the balance arithmetic, tenant
 * isolation, and the permission gates.
 */
beforeEach(function () {
    Fixtures::seedRoles();

    $this->customerId = Fixtures::customer();
    Fixtures::agreement($this->customerId, 'monthly');

    $this->period = ['from' => '2026-03-01', 'to' => '2026-03-31'];
});

it('runs the balance from the opening balance through the period', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-OLD', 'issued_at' => '2026-01-10', 'due_at' => '2026-02-09', 'total' => 300.00, 'status' => 'paid']);
    Fixtures::transaction($this->customerId, ['reference' => 'INV-OLD', 'amount' => 200.00, 'created_at' => '2026-01-20 02:00:00']);
    Fixtures::invoice($this->customerId, ['number' => 'INV-NEW', 'issued_at' => '2026-03-05', 'due_at' => '2026-04-04', 'total' => 106.00]);
    Fixtures::transaction($this->customerId, ['reference' => 'INV-NEW', 'amount' => 50.00, 'created_at' => '2026-03-10 02:00:00']);

    $tz = config('app.display_timezone');
    $soa = new StatementOfAccount(Customer::find($this->customerId), Carbon::parse('2026-03-01', $tz), Carbon::parse('2026-03-31', $tz));

    expect($soa->openingBalance)->toBe(100.0)
        ->and($soa->entries->pluck('balance')->all())->toBe([206.0, 156.0])
        ->and($soa->closingBalance)->toBe(156.0);
});

it('pairs a cash request payment with a charge so it nets to zero', function () {
    $user = Fixtures::user($this->customerId, 'Owner');
    Fixtures::screeningRequest($this->customerId, $user->id, ['reference' => 'REQ-CASH-1']);
    Fixtures::transaction($this->customerId, ['reference' => 'REQ-CASH-1', 'amount' => 68.00, 'created_at' => '2026-03-06 02:00:00']);

    $tz = config('app.display_timezone');
    $soa = new StatementOfAccount(Customer::find($this->customerId), Carbon::parse('2026-03-01', $tz), Carbon::parse('2026-03-31', $tz));

    expect($soa->entries->pluck('kind')->all())->toBe(['cash_charge', 'payment'])
        ->and($soa->closingBalance)->toBe(0.0);
});

it('leaves legacy topups off the statement', function () {
    Fixtures::transaction($this->customerId, ['type' => 'topup', 'amount' => 1000.00, 'created_at' => '2026-03-06 02:00:00']);

    $tz = config('app.display_timezone');
    $soa = new StatementOfAccount(Customer::find($this->customerId), Carbon::parse('2026-03-01', $tz), Carbon::parse('2026-03-31', $tz));

    expect($soa->entries)->toBeEmpty()
        ->and($soa->closingBalance)->toBe(0.0);
});

it('shows the signed-in customer their statement and PDF', function () {
    Fixtures::invoice($this->customerId, ['number' => 'INV-SOA-MINE', 'issued_at' => '2026-03-05', 'total' => 4321.99]);
    $accounts = Fixtures::user($this->customerId, 'Accounts');

    $this->actingAs($accounts, 'customer_user')
        ->get(route('client.billing.statement', $this->period))
        ->assertOk()
        ->assertSee('INV-SOA-MINE')
        ->assertSee('4,321.99');

    $this->actingAs($accounts, 'customer_user')
        ->get(route('client.billing.statement.download', $this->period))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('never shows another customer\'s invoices or payments', function () {
    $otherId = Fixtures::customer();
    Fixtures::invoice($otherId, ['number' => 'INV-SOA-THEIRS', 'issued_at' => '2026-03-05', 'total' => 9876.54]);
    Fixtures::transaction($otherId, ['reference' => 'TXN-SOA-THEIRS', 'created_at' => '2026-03-06 02:00:00']);

    $this->actingAs(Fixtures::user($this->customerId, 'Owner'), 'customer_user')
        ->get(route('client.billing.statement', $this->period))
        ->assertOk()
        ->assertDontSee('INV-SOA-THEIRS')
        ->assertDontSee('TXN-SOA-THEIRS')
        ->assertDontSee('9,876.54');
});

it('keeps the statement from a role that cannot see prices', function () {
    $user = Fixtures::user($this->customerId, 'Viewer');
    $user->givePermissionTo('view-billing');

    $this->actingAs($user, 'customer_user')
        ->get(route('client.billing.statement'))
        ->assertForbidden();
});

it('keeps the statement PDF from a role that cannot download invoices', function () {
    $user = Fixtures::user($this->customerId, 'Viewer');
    $user->givePermissionTo(['view-billing', 'view-prices']);

    $this->actingAs($user, 'customer_user')
        ->get(route('client.billing.statement'))
        ->assertOk()
        ->assertDontSee('Download PDF');

    $this->actingAs($user, 'customer_user')
        ->get(route('client.billing.statement.download'))
        ->assertForbidden();
});

it('keeps HR out of the statement', function () {
    $this->actingAs(Fixtures::user($this->customerId, 'HR'), 'customer_user')
        ->get(route('client.billing.statement'))
        ->assertForbidden();
});
