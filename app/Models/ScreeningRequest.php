<?php

namespace App\Models;

use App\Traits\HasHashid;
use Database\Factories\ScreeningRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ScreeningRequest extends Model
{
    /** @use HasFactory<ScreeningRequestFactory> */
    use HasFactory;

    use HasHashid;
    use LogsActivity;

    /** Canonical status set — keep in sync with nrh-admin ScreeningRequest::STATUSES. */
    public const STATUSES = ['new', 'in_progress', 'rejected', 'complete', 'updated'];

    protected $fillable = ['customer_id', 'customer_user_id', 'package_id', 'invoice_id', 'reference', 'status', 'type', 'meta', 'rejection_reason', 'payment_slip_path', 'payment_slip_uploaded_at', 'payment_verified_at', 'payment_verified_by'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reference', 'status', 'type'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('screening_request')
            ->setDescriptionForEvent(fn (string $event) => "Screening request {$event}");
    }

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'payment_slip_uploaded_at' => 'datetime',
            'payment_verified_at' => 'datetime',
        ];
    }

    public function hasPaymentSlip(): bool
    {
        return ! empty($this->payment_slip_path);
    }

    public function isPaymentVerified(): bool
    {
        return ! is_null($this->payment_verified_at);
    }

    /**
     * Next request reference (REQ-YYYY-NNNN), year-scoped like the admin
     * portal's invoice numbering. Serialised with a transaction-scoped
     * advisory lock — a plain read-then-increment races under concurrent
     * submissions and trips the unique constraint on `reference`. Must be
     * called inside DB::transaction().
     *
     * Requests were briefly numbered REP- before that prefix moved to the
     * per-candidate report number (RequestCandidate::generateReportNumber);
     * the running number continues across both, so numbering never visually
     * repeats. We therefore scan either prefix (`RE_-`) for the year when
     * finding the last sequence.
     */
    public static function generateReference(): string
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['screening_requests.reference']);

        $year = now()->inDisplayTz()->format('Y');
        // `RE_-` matches both REQ- and the interim REP- request prefixes. Take the
        // max of the numeric tail — a string sort ranks REQ- above REP- and would
        // reissue a number already used under REP-.
        $last = self::where('reference', 'like', "RE_-{$year}-%")
            ->max(DB::raw("CAST(SUBSTRING(reference FROM '[0-9]+$') AS INTEGER)"));
        $seq = ((int) $last) + 1;

        return "REQ-{$year}-".str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The package this request was ordered from, or null for an ad-hoc scope
     * selection. Set only when the submitted cart exactly matched the package's
     * scopes; null again if the package is later deleted (nullOnDelete).
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(CustomerUser::class, 'customer_user_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(RequestCandidate::class);
    }

    public function reportVersions(): HasMany
    {
        return $this->hasMany(ReportVersion::class);
    }

    /**
     * Pre-tax cash amount = sum of scope prices across every candidate's
     * pivot rows, honouring customer-specific overrides (customer_scope_prices)
     * before falling back to scope_types.price — the same resolution the admin
     * portal uses (nrh-admin ScreeningRequest::calculateSubtotal).
     */
    public function cashSubtotal(): float
    {
        $candidateIds = $this->candidates()->pluck('id');
        if ($candidateIds->isEmpty()) {
            return 0.0;
        }

        // Package orders are billed at the package's fixed bundle price, per
        // candidate — not the per-scope sum. A request is only attributed to a
        // package when its scopes exactly match it, so every candidate carries
        // the full bundle. Mirrors nrh-admin ScreeningRequest::calculateSubtotal.
        $package = $this->package_id ? $this->package()->first() : null;
        if ($package && (float) $package->price > 0) {
            return round((float) $package->price * $candidateIds->count(), 2);
        }

        $scopeIds = DB::table('candidate_scope_type')
            ->whereIn('request_candidate_id', $candidateIds)
            ->pluck('scope_type_id');

        if ($scopeIds->isEmpty()) {
            return 0.0;
        }

        $customerPrices = DB::table('customer_scope_prices')
            ->where('customer_id', $this->customer_id)
            ->whereIn('scope_type_id', $scopeIds)
            ->pluck('price', 'scope_type_id');

        $defaultPrices = DB::table('scope_types')
            ->whereIn('id', $scopeIds)
            ->pluck('price', 'id');

        $total = 0.0;
        foreach ($scopeIds as $sid) {
            $total += (float) ($customerPrices[$sid] ?? $defaultPrices[$sid] ?? 0);
        }

        return round($total, 2);
    }

    /** SST on the cash subtotal (config('billing.sst_rate'), 6%). */
    public function cashTax(): float
    {
        return round($this->cashSubtotal() * (float) config('billing.sst_rate', 0.06), 2);
    }

    /**
     * Total cash-payable amount including SST — matches what the admin portal
     * books when verifying the payment (nrh-admin ScreeningRequest::calculateTotal).
     */
    public function cashTotal(): float
    {
        return round($this->cashSubtotal() + $this->cashTax(), 2);
    }

    /**
     * Only the latest, non-superseded versions per type — the ones customers should see.
     */
    public function currentReportVersions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)
            ->whereNotIn('id', fn ($q) => $q->select('supersedes_id')->from('report_versions')->whereNotNull('supersedes_id'))
            ->orderBy('type')
            ->orderByDesc('version');
    }

    /** @return Builder<static> */
    public function scopeActive(Builder $query): Builder
    {
        // 'prelim'/'flagged' were never valid request statuses (they belong to
        // report types / candidate statuses) — only the canonical set exists.
        return $query->whereIn('status', self::STATUSES);
    }

    /** @return Builder<static> */
    public function scopeComplete(Builder $query): Builder
    {
        return $query->whereIn('status', ['complete', 'updated']);
    }
}
