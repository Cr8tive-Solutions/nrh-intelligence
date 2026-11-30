<x-client.layouts.app pageTitle="Statement of Account">

    @php
        $period = ['from' => $statement->from->toDateString(), 'to' => $statement->to->toDateString()];
        // A negative balance means the account is in credit — shown as "CR" by accounting convention.
        $money = fn (float $v) => number_format(abs($v), 2).($v < 0 ? ' CR' : '');
        $canDownload = auth()->user()?->can('download-invoices');
    @endphp

    <div class="page-head">
        <div>
            <h1>Statement of <em>Account</em></h1>
            <div class="sub">Invoices and payments on your account</div>
        </div>
        @if ($canDownload)
            <a href="{{ route('client.billing.statement.download', $period) }}" target="_blank" rel="noopener" class="btn btn-ghost">Download PDF</a>
        @endif
    </div>

    {{-- Period --}}
    <form method="GET" action="{{ route('client.billing.statement') }}" class="card" style="padding:16px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
        <div class="field" style="flex:0 0 160px;margin:0;">
            <label for="soa-from">From</label>
            <input id="soa-from" name="from" type="date" value="{{ $period['from'] }}"/>
        </div>
        <div class="field" style="flex:0 0 160px;margin:0;">
            <label for="soa-to">To</label>
            <input id="soa-to" name="to" type="date" value="{{ $period['to'] }}"/>
        </div>
        <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary">View</button>
            <a href="{{ route('client.billing.statement') }}" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    {{-- Summary --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:16px;">
        @foreach ([
            ['Opening balance', $statement->openingBalance, 'As at '.$statement->from->format('d M Y')],
            ['Invoiced', $statement->totalDebit, 'In this period'],
            ['Paid', $statement->totalCredit, 'In this period'],
            ['Closing balance', $statement->closingBalance, 'As at '.$statement->to->format('d M Y')],
        ] as [$label, $value, $hint])
            <div class="card" style="padding:14px 16px;">
                <div style="font-size:10px;text-transform:uppercase;letter-spacing:0.14em;color:var(--ink-500);">{{ $label }}</div>
                <div style="font-family:var(--font-mono);font-size:18px;font-weight:600;margin-top:4px;color:{{ $loop->last && $value > 0 ? 'var(--danger)' : 'var(--ink-900)' }};">MYR {{ $money($value) }}</div>
                <div style="font-size:11px;color:var(--ink-400);margin-top:2px;">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    {{-- Ledger --}}
    <div class="card" style="margin-top:16px;">
        <div class="card-head">
            <h3>Account Activity</h3>
            <span class="count-pill">{{ $statement->entries->count() }} ENTRIES</span>
        </div>
        <div style="overflow-x:auto;">
            <div class="table-scroll"><table class="table">
                <thead>
                    <tr>
                        <th style="width:120px;">Date</th>
                        <th style="width:190px;">Reference</th>
                        <th>Description</th>
                        <th style="width:130px;text-align:right;">Debit</th>
                        <th style="width:130px;text-align:right;">Credit</th>
                        <th style="width:140px;text-align:right;">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="font-size:12px;color:var(--ink-500);font-family:var(--font-mono);">{{ $statement->from->format('d M Y') }}</td>
                        <td></td>
                        <td style="font-weight:600;color:var(--ink-900);">Opening balance</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:right;font-family:var(--font-mono);font-size:13px;font-weight:600;">{{ $money($statement->openingBalance) }}</td>
                    </tr>
                    @forelse ($statement->entries as $entry)
                        <tr>
                            <td style="font-size:12px;color:var(--ink-500);font-family:var(--font-mono);">{{ $entry['date']->format('d M Y') }}</td>
                            <td>
                                @if ($entry['invoice'] && $canDownload)
                                    <a href="{{ route('client.billing.invoices.show', hid($entry['invoice']->id)) }}" style="font-family:var(--font-mono);font-size:12px;font-weight:500;color:var(--emerald-700);text-decoration:none;">{{ $entry['reference'] }}</a>
                                @else
                                    <span style="font-family:var(--font-mono);font-size:12px;color:var(--ink-700);">{{ $entry['reference'] ?: '—' }}</span>
                                @endif
                            </td>
                            <td style="color:var(--ink-700);">{{ $entry['description'] }}</td>
                            <td style="text-align:right;font-family:var(--font-mono);font-size:13px;">{{ $entry['debit'] > 0 ? $money($entry['debit']) : '' }}</td>
                            <td style="text-align:right;font-family:var(--font-mono);font-size:13px;">{{ $entry['credit'] > 0 ? $money($entry['credit']) : '' }}</td>
                            <td style="text-align:right;font-family:var(--font-mono);font-size:13px;font-weight:600;color:var(--ink-900);">{{ $money($entry['balance']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding:40px 20px;text-align:center;">
                                <p style="font-size:13px;color:var(--ink-400);margin:0;">No invoices or payments in this period.</p>
                            </td>
                        </tr>
                    @endforelse
                    <tr>
                        <td colspan="3" style="font-weight:600;color:var(--ink-900);">Closing balance</td>
                        <td style="text-align:right;font-family:var(--font-mono);font-size:13px;font-weight:600;">{{ $money($statement->totalDebit) }}</td>
                        <td style="text-align:right;font-family:var(--font-mono);font-size:13px;font-weight:600;">{{ $money($statement->totalCredit) }}</td>
                        <td style="text-align:right;font-family:var(--font-mono);font-size:13px;font-weight:600;color:var(--ink-900);">{{ $money($statement->closingBalance) }}</td>
                    </tr>
                </tbody>
            </table></div>
        </div>
    </div>

    {{-- Aging --}}
    <div class="card" style="margin-top:16px;">
        <div class="card-head">
            <h3>Outstanding Invoices by Age</h3>
            <span style="font-family:var(--font-mono);font-size:11px;color:var(--ink-500);letter-spacing:0.08em;">
                TOTAL · <b style="color:var(--ink-900);">MYR {{ $money($statement->agingTotal) }}</b>
            </span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;padding:16px;">
            @foreach (\App\Services\StatementOfAccount::AGING_BUCKETS as $key => $label)
                <div>
                    <div style="font-size:11px;color:var(--ink-500);">{{ $label }}</div>
                    <div style="font-family:var(--font-mono);font-size:14px;margin-top:2px;font-weight:{{ $key !== 'current' && $statement->aging[$key] > 0 ? '600' : '400' }};color:{{ $key !== 'current' && $statement->aging[$key] > 0 ? 'var(--danger)' : 'var(--ink-900)' }};">{{ $money($statement->aging[$key]) }}</div>
                </div>
            @endforeach
        </div>
    </div>

</x-client.layouts.app>
