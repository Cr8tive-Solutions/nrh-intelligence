<?php

use App\Models\RequestCandidate;
use App\Models\ScreeningRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

/**
 * Each request has a REQ-YYYY-NNNN reference, and each candidate on it has
 * their own REP-YYYY-NNNN report number, printed on their screening report.
 */
beforeEach(function () {
    Fixtures::seedRoles();
    $this->countryId = Fixtures::country();
    $this->identityTypeId = Fixtures::identityType();
    $this->scopeTypeId = Fixtures::scopeType($this->countryId);
});

it('gives every candidate on a new request their own report number', function () {
    $customerId = Fixtures::customer();
    $user = Fixtures::user($customerId);
    Fixtures::agreement($customerId, 'monthly');

    $this->actingAs($user, 'customer_user')
        ->post(route('client.request.submit'), [
            'screening_type' => 'employment_global',
            'consent' => '1',
            'cart_data' => json_encode([['id' => $this->scopeTypeId]]),
            'candidates_data' => json_encode([
                ['identity_type_id' => $this->identityTypeId, 'name' => 'Ali bin Abu', 'identity_number' => '900101-01-1234', 'nationality' => 'Malaysian'],
                ['identity_type_id' => $this->identityTypeId, 'name' => 'Siti binti Ahmad', 'identity_number' => '910202-02-5678', 'nationality' => 'Malaysian'],
            ]),
        ])
        ->assertRedirect(route('client.request.success'));

    $request = ScreeningRequest::where('customer_id', $customerId)->sole();
    $numbers = RequestCandidate::where('screening_request_id', $request->id)->orderBy('id')->pluck('report_number');
    $year = now()->inDisplayTz()->format('Y');

    expect($request->reference)->toStartWith("REQ-{$year}-")
        ->and($numbers)->toHaveCount(2)
        ->and($numbers[0])->toMatch("/^REP-{$year}-\\d{4,}$/")
        ->and((int) substr($numbers[1], 9))->toBe((int) substr($numbers[0], 9) + 1);
});

it('numbers reports by the Malaysian year and continues the running sequence', function () {
    // 04:00 on 1 Jan 2031 in Malaysia, still 2030 in UTC.
    Carbon::setTestNow(Carbon::parse('2030-12-31 20:00:00', 'UTC'));

    $customerId = Fixtures::customer();
    $requestId = Fixtures::screeningRequest($customerId, Fixtures::user($customerId)->id);
    Fixtures::candidate($requestId, $this->identityTypeId, ['report_number' => 'REP-2031-0041']);

    $candidate = DB::transaction(fn () => RequestCandidate::create([
        'screening_request_id' => $requestId,
        'identity_type_id' => $this->identityTypeId,
        'name' => 'Tan Mei Ling',
        'identity_number' => '920303-03-9012',
        'status' => 'new',
    ]));

    expect($candidate->report_number)->toBe('REP-2031-0042');
});

it('finds a candidate by their report number on Track Request', function () {
    $customerId = Fixtures::customer();
    $user = Fixtures::user($customerId);
    $requestId = Fixtures::screeningRequest($customerId, $user->id);
    Fixtures::candidate($requestId, $this->identityTypeId, ['name' => 'Report Number Match', 'report_number' => 'REP-2030-7777']);

    $this->actingAs($user, 'customer_user')
        ->get(route('client.requests.track.search.get', ['q' => 'REP-2030-7777']))
        ->assertOk()
        ->assertSee('Report Number Match')
        ->assertSee('Report no. REP-2030-7777');
});
