<x-client.layouts.app pageTitle="{{ $candidate->isRedacted() ? 'Candidate erased' : $candidate->name }}">

    @php
        $req     = $candidate->screeningRequest;
        $isRedacted  = $candidate->isRedacted();
        $displayName = $isRedacted ? 'Candidate erased' : $candidate->name;
        $displayId   = $isRedacted ? '—' : $candidate->identity_number;
        $initials = $isRedacted ? '··' : initials($candidate->name);
        // Null for ad-hoc orders (scopes picked individually rather than from a package).
        $pkg = $req?->package?->name;

        $verdictMap = [
            'complete'    => ['text' => 'Cleared',        'cls' => 'clear'],
            'flagged'     => ['text' => 'Needs review',   'cls' => ''],
            'in_progress' => ['text' => 'In progress',    'cls' => ''],
            'new'         => ['text' => 'Awaiting consent', 'cls' => ''],
        ];
        $verdict = $verdictMap[$candidate->status] ?? ['text' => 'Pending', 'cls' => ''];

        $scopeTypes  = $candidate->scopeTypes;
        $checksTotal = $scopeTypes->count();
        $checksDone  = $scopeTypes->filter(fn ($s) => $s->pivot->status === 'complete')->count();
        $elapsed     = $candidate->created_at->diffForHumans(null, true);
    @endphp

    {{-- Page head --}}
    <div class="page-head">
        <div style="display:flex;align-items:center;gap:16px;">
            <a href="{{ route('client.candidates') }}" class="case-back" aria-label="Back to candidates">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            </a>
            <div>
                <div style="font-family:var(--font-mono);font-size:11px;color:var(--ink-400);letter-spacing:0.1em;text-transform:uppercase;">Candidates</div>
                <div style="font-size:14px;font-weight:600;color:var(--ink-900);">{{ $displayName }}</div>
            </div>
        </div>
        <div style="display:flex;gap:8px;">
            <button class="btn btn-ghost">Request info</button>
            <button class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M20 6L9 17l-5-5"/></svg>
                Mark clear
            </button>
        </div>
    </div>

    {{-- Case hero --}}
    <div class="case-hero">
        <div>
            <div class="case-id">
                <span>CASE · {{ $req->reference }}</span>
                @if ($candidate->report_number)
                    <span>REPORT · {{ $candidate->report_number }}</span>
                @endif
                @if ($pkg)
                    <span class="chip">{{ strtoupper($pkg) }}</span>
                @endif
            </div>
            <div class="case-name" @if($isRedacted) style="font-style:italic;color:var(--ink-400);" @endif>{{ $displayName }}</div>
            <div class="case-meta">
                @if ($isRedacted)
                    <span style="color:var(--ink-500);font-style:italic;">Data erased {{ $candidate->redacted_at->inDisplayTz()->format('d M Y') }} · per data subject request</span>
                @else
                <span>IC No. <b>{{ $candidate->identity_number }}</b></span>
                @endif
                <span>Ordered <b>{{ $req->created_at->inDisplayTz()->format('M d, Y') }}</b></span>
                <span>Due <b>{{ $req->created_at->inDisplayTz()->addDays(5)->format('M d, Y') }}</b></span>
                <span>Consent on file · <b>{{ $candidate->mobile ? 'mobile' : 'on record' }}</b></span>
            </div>
        </div>

        <div class="case-verdict">
            <div class="verdict-label">Provisional verdict</div>
            <div class="verdict-value {{ $verdict['cls'] }}">{{ $verdict['text'] }}</div>
            <div class="verdict-actions">
                <button class="btn btn-ghost">Request info</button>
                <button class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M20 6L9 17l-5-5"/></svg>
                    Mark clear
                </button>
            </div>
        </div>

        @if ($candidate->status === 'flagged')
            <div class="case-alert">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4M12 17h.01"/><path d="M12 2L2 22h20z"/></svg>
                <div>
                    <b>Flagged for review</b> — This candidate has been flagged and requires manual review before a verdict can be issued.
                </div>
                <div class="spacer"></div>
                <a>Review flags →</a>
            </div>
        @endif
    </div>

    {{-- Summary rail --}}
    <div class="summary-rail">
        <div class="summary-cell">
            <div class="l">Checks complete</div>
            <div class="v">{{ $checksDone }} <span style="color:var(--ink-400);font-size:16px;">of {{ $checksTotal }}</span></div>
        </div>
        <div class="summary-cell">
            <div class="l">Elapsed</div>
            <div class="v">{{ $elapsed }}</div>
        </div>
        <div class="summary-cell">
            <div class="l">Requester</div>
            <div class="v mono">{{ $req->submittedBy?->name ?? 'N/A' }}</div>
        </div>
        <div class="summary-cell">
            <div class="l">Risk score</div>
            @if ($candidate->status === 'flagged')
                <div class="v" style="color:var(--gold-700);">Moderate <span style="color:var(--ink-400);font-size:14px;font-family:var(--font-mono);">· 42/100</span></div>
            @elseif ($candidate->status === 'complete')
                <div class="v" style="color:var(--emerald-700);">Low <span style="color:var(--ink-400);font-size:14px;font-family:var(--font-mono);">· 8/100</span></div>
            @else
                <div class="v" style="color:var(--ink-500);">Pending</div>
            @endif
        </div>
    </div>

    {{-- Detail grid --}}
    <div class="case-grid">

        {{-- Checks list --}}
        <div class="card">
            <div class="card-head">
                <h3>Check results</h3>
                <div class="card-tabs">
                    <button class="active">All</button>
                    <button>Flagged <span style="color:var(--danger);margin-left:4px;">●</span></button>
                    <button>Cleared</button>
                    <button>Pending</button>
                </div>
            </div>

            <div class="checks-list" id="checksList">
                @if ($scopeTypes->count())
                    @foreach ($scopeTypes as $scope)
                        @php
                            $pivot = $scope->pivot;
                            $checkStatus = $pivot->status;
                            $iconCls = match($checkStatus) {
                                'flagged'  => 'flag',
                                'review'   => 'review',
                                default    => '',
                            };
                            $pillCls = match($checkStatus) {
                                'complete'    => 'pill-clear',
                                'flagged'     => 'pill-flagged',
                                'review'      => 'pill-review',
                                'in_progress' => 'pill-progress',
                                default       => 'pill-pending',
                            };
                            $pillTxt = match($checkStatus) {
                                'complete'    => 'Cleared',
                                'flagged'     => 'Flagged',
                                'review'      => 'Needs review',
                                'in_progress' => 'In progress',
                                default       => 'Pending',
                            };

                            $target = $scope->turnaround_hours;
                            $tatHours = $pivot->tatHours();
                            $isRunning = $pivot->isRunning();
                            $pct = $target ? $pivot->slaProgressPct($target) : 0;
                            $slaState = $pivot->slaState($target);
                        @endphp
                        <div class="check-row" data-idx="{{ $loop->index }}">
                            <div class="check-icon {{ $iconCls }}">
                                @if ($checkStatus === 'flagged')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 9v4M12 17h.01"/><path d="M12 2L2 22h20z"/></svg>
                                @elseif ($checkStatus === 'in_progress')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                                @else
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
                                @endif
                            </div>
                            <div class="check-info">
                                <div class="t">{{ $scope->name }}</div>
                                <div class="s">
                                    @if ($scope->description){{ $scope->description }} · @endif<span class="src">{{ strtoupper($scope->name) }}</span>
                                </div>
                            </div>
                            <span class="pill {{ $pillCls }}"><span class="dot"></span>{{ $pillTxt }}</span>
                            <div style="display:flex;align-items:center;gap:14px;">
                                <div class="tat-cell">
                                    @if ($isRunning && $target)
                                        <div class="tat-bar" data-state="{{ $pct >= 100 ? 'over' : ($pct >= 75 ? 'warn' : 'ok') }}">
                                            <div class="tat-fill" style="width:{{ min($pct, 100) }}%;"></div>
                                        </div>
                                        <div class="tat-label">{{ rtrim(rtrim(number_format($tatHours, 1), '0'), '.') }}h / {{ $target }}h</div>
                                    @elseif ($isRunning)
                                        <div class="tat-label tat-running">Running</div>
                                        <div class="tat-sub">{{ rtrim(rtrim(number_format($tatHours, 1), '0'), '.') }}h elapsed</div>
                                    @elseif ($pivot->completed_at && $target && $tatHours > $target)
                                        <div class="tat-label tat-over">{{ rtrim(rtrim(number_format($tatHours, 1), '0'), '.') }}h</div>
                                        <div class="tat-sub tat-over">{{ rtrim(rtrim(number_format($tatHours - $target, 1), '0'), '.') }}h over SLA</div>
                                    @elseif ($pivot->completed_at && $target)
                                        <div class="tat-label tat-within">{{ rtrim(rtrim(number_format($tatHours, 1), '0'), '.') }}h ✓</div>
                                        <div class="tat-sub">within SLA</div>
                                    @elseif ($pivot->completed_at)
                                        <div class="tat-label">{{ rtrim(rtrim(number_format($tatHours, 1), '0'), '.') }}h</div>
                                        <div class="tat-sub">elapsed</div>
                                    @else
                                        <div class="tat-label tat-muted">—</div>
                                    @endif
                                </div>
                                <div class="check-chev">
                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                                </div>
                            </div>
                        </div>
                        <div class="check-body" data-body="{{ $loop->index }}">
                            <div class="check-body-inner">
                                <div>
                                    <div class="detail-label">Check type</div>
                                    <div class="detail-value">{{ $scope->name }}</div>
                                </div>
                                <div>
                                    <div class="detail-label">Status</div>
                                    <div class="detail-value">{{ $pillTxt }}</div>
                                </div>
                                @if ($scope->description)
                                    <div style="grid-column:1/-1;">
                                        <div class="detail-label">Description</div>
                                        <div class="detail-value">{{ $scope->description }}</div>
                                    </div>
                                @endif

                                @php
                                    $findings = $pivot->findings ?? [];

                                    // Structured shapes written by the admin findings editor:
                                    // generic (result_type/records), employment (employer/validation),
                                    // academic (credentials[], or legacy top-level institution/validation),
                                    // referee (referees[], or legacy top-level referee_name/questions).
                                    $credentials = ! empty($findings['credentials']) && is_array($findings['credentials'])
                                        ? array_values(array_filter($findings['credentials'], 'is_array'))
                                        : ((! empty($findings['institution']) && ! empty($findings['validation'])) ? [$findings] : []);
                                    $referees = ! empty($findings['referees']) && is_array($findings['referees'])
                                        ? array_values(array_filter($findings['referees'], 'is_array'))
                                        : (! empty($findings['referee_name']) ? [$findings] : []);
                                    $employmentRows = (empty($credentials) && ! empty($findings['validation']) && is_array($findings['validation']))
                                        ? $findings['validation']
                                        : [];

                                    $overallRiskChip = function ($r) {
                                        return match (strtolower((string) $r)) {
                                            'low'                => ['Low risk', 'var(--emerald-700)', 'var(--emerald-50)'],
                                            'moderate', 'medium' => ['Moderate risk', 'var(--gold-700, #b8860b)', 'rgba(184,147,31,0.12)'],
                                            'high'               => ['High risk', 'var(--danger)', 'rgba(196,69,58,0.08)'],
                                            'critical'           => ['Critical risk', '#fff', 'var(--danger)'],
                                            default              => [null, null, null],
                                        };
                                    };

                                    $isStructured = ! empty($findings['result_type']) || ! empty($findings['records'])
                                        || $employmentRows || $credentials || $referees;
                                @endphp
                                @if ($isStructured)
                                    {{-- Structured findings format --}}
                                    @if (! empty($findings['risk_status_text']))
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Risk assessment</div>
                                            <div class="detail-value">{{ $findings['risk_status_text'] }}</div>
                                        </div>
                                    @endif
                                    @if (! empty($findings['implication']))
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Implication</div>
                                            <div class="detail-value">{{ $findings['implication'] }}</div>
                                        </div>
                                    @endif
                                    @if (! empty($findings['verification_method']))
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Verification method</div>
                                            <div class="detail-value" style="white-space:pre-wrap;line-height:1.6;">{{ $findings['verification_method'] }}</div>
                                        </div>
                                    @endif
                                    @foreach (($findings['records'] ?? []) as $rec)
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">{{ $rec['act'] ?? $rec['title'] ?? 'Record' }}</div>
                                            <div style="border:1px solid var(--line);border-radius:var(--radius);padding:12px 14px;font-size:12px;">
                                                @if (! empty($rec['section']))
                                                    <div style="font-weight:600;color:var(--ink-900);margin-bottom:4px;">{{ $rec['section'] }}</div>
                                                @endif
                                                @if (! empty($rec['description']))
                                                    <div style="color:var(--ink-700);margin-bottom:8px;">{{ $rec['description'] }}</div>
                                                @endif
                                                @if (! empty($rec['fields']) && is_array($rec['fields']))
                                                    <table style="width:100%;border-collapse:collapse;font-size:11px;margin-top:4px;">
                                                        @foreach ($rec['fields'] as $k => $v)
                                                            <tr>
                                                                <th style="text-align:left;font-weight:600;color:var(--ink-500);padding:3px 8px 3px 0;width:40%;border-bottom:1px solid var(--line);text-transform:capitalize;">{{ $k }}</th>
                                                                <td style="padding:3px 0;color:var(--ink-900);border-bottom:1px solid var(--line);">{{ is_scalar($v) ? $v : json_encode($v) }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </table>
                                                @endif
                                                @if (! empty($rec['verdict']))
                                                    <div style="margin-top:8px;font-size:11px;font-weight:700;color:{{ ($rec['risk_level'] ?? '') === 'high' ? 'var(--danger)' : 'var(--ink-600)' }};">{{ $rec['verdict'] }}</div>
                                                @endif
                                                @if (! empty($rec['penalty']))
                                                    <div style="margin-top:4px;font-size:11px;color:var(--ink-500);">Penalty: {{ $rec['penalty'] }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach

                                    {{-- Employment verification matrix --}}
                                    @if ($employmentRows)
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Employment verification{{ ! empty($findings['employer']) ? ' — '.$findings['employer'] : '' }}</div>
                                            @if (! empty($findings['verifier']))
                                                <div style="font-size:11px;color:var(--ink-500);margin:2px 0 4px;">Verified with: {{ $findings['verifier'] }}</div>
                                            @endif
                                            @include('client.candidates._findings-validation', ['rows' => $employmentRows])
                                            @php [$orTxt, $orFg, $orBg] = $overallRiskChip($findings['overall_risk'] ?? null); @endphp
                                            @if ($orTxt || ! empty($findings['overall_action']))
                                                <div style="margin-top:8px;font-size:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                    @if ($orTxt)
                                                        <span style="display:inline-block;padding:2px 10px;border-radius:99px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:{{ $orFg }};background:{{ $orBg }};">{{ $orTxt }}</span>
                                                    @endif
                                                    @if (! empty($findings['overall_action']))
                                                        <span style="color:var(--ink-700);">{{ $findings['overall_action'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Academic credentials --}}
                                    @foreach ($credentials as $cred)
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Academic credential — {{ $cred['institution'] ?? 'Institution' }}</div>
                                            @include('client.candidates._findings-validation', ['rows' => $cred['validation'] ?? []])
                                            @if (! empty($cred['recognition']) && is_array($cred['recognition']))
                                                @php $rec = $cred['recognition']; @endphp
                                                <div style="border:1px solid var(--line);border-radius:var(--radius);padding:10px 14px;font-size:11px;margin-top:8px;display:flex;gap:16px;flex-wrap:wrap;color:var(--ink-700);">
                                                    @if (! empty($rec['scenario']))<span><b>Recognition:</b> {{ $rec['scenario'] }}</span>@endif
                                                    @if (! empty($rec['institution_recognition']))<span>{{ $rec['institution_recognition'] }}</span>@endif
                                                    @if (! empty($rec['program_accreditation']))<span>{{ $rec['program_accreditation'] }}</span>@endif
                                                </div>
                                            @endif
                                            @php [$orTxt, $orFg, $orBg] = $overallRiskChip($cred['overall_risk'] ?? null); @endphp
                                            @if ($orTxt || ! empty($cred['overall_action']))
                                                <div style="margin-top:8px;font-size:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                    @if ($orTxt)
                                                        <span style="display:inline-block;padding:2px 10px;border-radius:99px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:{{ $orFg }};background:{{ $orBg }};">{{ $orTxt }}</span>
                                                    @endif
                                                    @if (! empty($cred['overall_action']))
                                                        <span style="color:var(--ink-700);">{{ $cred['overall_action'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach

                                    {{-- Referee interviews --}}
                                    @foreach ($referees as $ref)
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Referee — {{ $ref['referee_name'] ?? '—' }}</div>
                                            <div style="border:1px solid var(--line);border-radius:var(--radius);padding:12px 14px;font-size:12px;">
                                                <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:11px;color:var(--ink-500);margin-bottom:8px;">
                                                    @if (! empty($ref['designation']))<span><b style="color:var(--ink-700);">{{ $ref['designation'] }}</b></span>@endif
                                                    @if (! empty($ref['affiliated_org']))<span>{{ $ref['affiliated_org'] }}</span>@endif
                                                    @if (! empty($ref['relationship']))<span>Relationship: {{ $ref['relationship'] }}</span>@endif
                                                    @if (isset($ref['credibility_weight']))<span>Credibility: {{ (int) $ref['credibility_weight'] }}/5</span>@endif
                                                    @if (! empty($ref['contact_established']))<span>Contact: {{ ucfirst((string) $ref['contact_established']) }}</span>@endif
                                                    @if (! empty($ref['consent']))<span>{{ ucfirst((string) $ref['consent']) }}</span>@endif
                                                </div>
                                                @foreach (array_filter($ref['questions'] ?? [], 'is_array') as $q)
                                                    <div style="padding:6px 0;border-top:1px solid var(--line);">
                                                        <div style="display:flex;justify-content:space-between;gap:10px;align-items:baseline;">
                                                            <span style="font-size:10px;font-weight:700;color:var(--ink-500);text-transform:uppercase;letter-spacing:0.05em;">{{ $q['category'] ?? 'Question' }}</span>
                                                            @if (isset($q['rating']))
                                                                <span style="font-family:var(--font-mono);font-size:11px;color:{{ (int) $q['rating'] >= 4 ? 'var(--emerald-700)' : ((int) $q['rating'] <= 2 ? 'var(--danger)' : 'var(--ink-700)') }};">{{ (int) $q['rating'] }}/5</span>
                                                            @endif
                                                        </div>
                                                        @if (! empty($q['reply']))
                                                            <div style="color:var(--ink-700);margin-top:2px;line-height:1.5;">{{ $q['reply'] }}</div>
                                                        @endif
                                                    </div>
                                                @endforeach
                                                @php
                                                    $overallGroups = array_filter([
                                                        'Strong' => $ref['overall_strong'] ?? [],
                                                        'Moderate' => $ref['overall_moderate'] ?? [],
                                                        'Weak' => $ref['overall_weak'] ?? [],
                                                    ]);
                                                @endphp
                                                @if ($overallGroups)
                                                    <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:11px;margin-top:8px;padding-top:8px;border-top:1px solid var(--line);">
                                                        @foreach ($overallGroups as $grpLabel => $items)
                                                            @if (is_array($items) && $items)
                                                                <span style="color:{{ $grpLabel === 'Strong' ? 'var(--emerald-700)' : ($grpLabel === 'Weak' ? 'var(--danger)' : 'var(--ink-700)') }};">
                                                                    <b>{{ $grpLabel }}:</b> {{ implode(', ', array_filter($items, 'is_scalar')) }}
                                                                </span>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                @else
                                    {{-- Legacy findings format --}}
                                    @if (! empty($findings['comment']))
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Analyst comment</div>
                                            <div class="detail-value" style="white-space:pre-wrap;line-height:1.6;">{{ $findings['comment'] }}</div>
                                        </div>
                                    @endif
                                    @if (! empty($findings['record']) && is_array($findings['record']))
                                        <div style="grid-column:1/-1;">
                                            <div class="detail-label">Findings</div>
                                            <table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:4px;">
                                                @foreach ($findings['record'] as $k => $v)
                                                    <tr>
                                                        <th style="text-align:left;font-weight:600;color:var(--ink-500);padding:4px 8px 4px 0;width:40%;border-bottom:1px solid var(--line);text-transform:capitalize;">{{ str_replace('_', ' ', (string) $k) }}</th>
                                                        <td style="padding:4px 0;color:var(--ink-900);border-bottom:1px solid var(--line);">{{ is_scalar($v) ? $v : json_encode($v) }}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </div>
                                    @endif
                                @endif

                                @if ($checkStatus === 'flagged')
                                    <div class="detail-note">
                                        <b>Manual review required</b> — This check has been flagged and requires analyst review before the case can be closed.
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @else
                    <div style="padding:32px 20px;text-align:center;">
                        <p style="font-size:13px;color:var(--ink-400);margin:0;">No checks on this candidate yet.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Right col --}}
        <div class="side-col">

            {{-- Identity --}}
            <div class="card">
                <div class="card-head">
                    <h3>Identity</h3>
                    <span class="count-pill">{{ $isRedacted ? 'ERASED' : ($candidate->status === 'complete' ? 'VERIFIED' : 'PENDING') }}</span>
                </div>
                @if ($isRedacted)
                    <div style="padding:14px 18px;font-size:12px;color:var(--ink-500);line-height:1.6;">
                        This candidate's personal data was erased on <b>{{ $candidate->redacted_at->inDisplayTz()->format('d M Y') }}</b> in response to a data subject request. Identity details are no longer available in the system.
                    </div>
                @else
                <div class="identity">
                    <div class="id-row">
                        <span class="k">Legal name</span>
                        <span class="v" style="font-family:var(--font-ui);font-weight:600;white-space:normal;">{{ $candidate->name }}</span>
                        <span class="match"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>
                    </div>
                    <div class="id-row">
                        <span class="k">{{ $candidate->identityType?->name ?? 'ID' }}</span>
                        <span class="v">{{ $candidate->identity_number }}</span>
                        <span class="match"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>
                    </div>
                    @if ($candidate->mobile)
                        <div class="id-row">
                            <span class="k">Mobile</span>
                            <span class="v" style="font-family:var(--font-ui);">{{ $candidate->mobile }}</span>
                            <span class="match"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>
                        </div>
                    @endif
                    <div class="id-row">
                        <span class="k">Order ref.</span>
                        <span class="v">{{ $req->reference }}</span>
                        <span class="match"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>
                    </div>
                    @if ($candidate->report_number)
                        <div class="id-row">
                            <span class="k">Report no.</span>
                            <span class="v">{{ $candidate->report_number }}</span>
                            <span class="match"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>
                        </div>
                    @endif
                    @if ($candidate->remarks)
                        <div class="id-row">
                            <span class="k">Remarks</span>
                            <span class="v" style="font-family:var(--font-ui);font-size:11px;white-space:normal;">{{ $candidate->remarks }}</span>
                            <span class="match warn">!</span>
                        </div>
                    @endif
                    <div class="id-row">
                        <span class="k">Package</span>
                        <span class="v" style="font-family:var(--font-ui);font-weight:600;">{{ $pkg ?? 'Custom selection' }}</span>
                    </div>
                </div>
                @endif
            </div>

            {{-- Case timeline --}}
            <div class="card">
                <div class="card-head">
                    <h3>Case timeline</h3>
                </div>
                <div class="timeline">
                    @if ($candidate->status === 'flagged')
                        <div class="tl-item gold">
                            <div class="tl-time">{{ strtoupper($candidate->updated_at->inDisplayTz()->format('M d · H:i')) }}</div>
                            <div class="tl-title">Candidate flagged for review</div>
                            <div class="tl-desc">Auto-flag triggered · queued for analyst.</div>
                        </div>
                    @elseif ($candidate->status === 'complete')
                        <div class="tl-item">
                            <div class="tl-time">{{ strtoupper($candidate->updated_at->inDisplayTz()->format('M d · H:i')) }}</div>
                            <div class="tl-title">All checks cleared</div>
                            <div class="tl-desc">Request complete · verdict: clear.</div>
                        </div>
                    @elseif ($candidate->status === 'in_progress')
                        <div class="tl-item">
                            <div class="tl-time">{{ strtoupper($candidate->updated_at->inDisplayTz()->format('M d · H:i')) }}</div>
                            <div class="tl-title">Checks in progress</div>
                            <div class="tl-desc">Verification underway across all assigned checks.</div>
                        </div>
                    @endif
                    <div class="tl-item">
                        <div class="tl-time">{{ strtoupper($req->created_at->inDisplayTz()->format('M d · H:i')) }}</div>
                        <div class="tl-title">Consent received</div>
                        <div class="tl-desc">Candidate record submitted · checks initiated.</div>
                    </div>
                    <div class="tl-item">
                        <div class="tl-time">{{ strtoupper($req->created_at->inDisplayTz()->subMinutes(8)->format('M d · H:i')) }}</div>
                        <div class="tl-title">Order created</div>
                        <div class="tl-desc">by {{ $req->submittedBy?->name ?? 'requester' }} · {{ $pkg ? $pkg.' package' : 'custom scope selection' }}.</div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    @push('scripts')
    <script>
(function () {
    const list = document.getElementById('checksList');
    if (!list) { return; }

    list.querySelectorAll('.check-row').forEach(row => {
        row.addEventListener('click', () => {
            const idx  = row.dataset.idx;
            const body = list.querySelector(`[data-body="${idx}"]`);
            const isOpen = row.classList.contains('open');
            list.querySelectorAll('.check-row.open').forEach(r => r.classList.remove('open'));
            list.querySelectorAll('.check-body.open').forEach(b => b.classList.remove('open'));
            if (!isOpen) {
                row.classList.add('open');
                body.classList.add('open');
            }
        });
    });

    // open the first non-cleared check by default
    const firstFlagged = list.querySelector('.check-row[data-idx="1"]');
    if (firstFlagged) { firstFlagged.click(); }
})();
    </script>
    @endpush

</x-client.layouts.app>
