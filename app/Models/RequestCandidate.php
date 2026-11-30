<?php

namespace App\Models;

use App\Models\Concerns\EncryptsIdentityNumber;
use Database\Factories\RequestCandidateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class RequestCandidate extends Model
{
    use EncryptsIdentityNumber;

    /** @use HasFactory<RequestCandidateFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'screening_request_id',
        'identity_type_id',
        'name',
        'identity_number',
        'nationality',
        'date_of_birth',
        'mobile',
        'remarks',
        'status',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'redacted_at' => 'datetime',
    ];

    /**
     * Every candidate gets their own report number the moment they are added
     * to a request; it is printed on that candidate's screening report.
     */
    protected static function booted(): void
    {
        static::creating(function (RequestCandidate $candidate) {
            $candidate->report_number ??= self::generateReportNumber();
        });
    }

    /**
     * Next report number (REP-YYYY-NNNN), a running sequence per year in the
     * display timezone — separate from the request's REQ- reference.
     * Serialised with a transaction-scoped advisory lock like request
     * references; the unique index on report_number backs it up. Must be
     * called inside DB::transaction().
     */
    public static function generateReportNumber(): string
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['request_candidates.report_number']);

        $year = now()->inDisplayTz()->format('Y');
        $last = self::where('report_number', 'like', "REP-{$year}-%")
            ->max(DB::raw("CAST(SUBSTRING(report_number FROM '[0-9]+$') AS INTEGER)"));

        return "REP-{$year}-".str_pad((string) (((int) $last) + 1), 4, '0', STR_PAD_LEFT);
    }

    public function isRedacted(): bool
    {
        return $this->redacted_at !== null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'status', 'remarks'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('candidate')
            ->setDescriptionForEvent(fn (string $event) => "Candidate {$event}");
    }

    public function screeningRequest(): BelongsTo
    {
        return $this->belongsTo(ScreeningRequest::class);
    }

    public function identityType(): BelongsTo
    {
        return $this->belongsTo(IdentityType::class);
    }

    public function scopeTypes(): BelongsToMany
    {
        // Same ordering as the admin portal, so both apps list a candidate's
        // checks in the admin-curated sort_order.
        return $this->belongsToMany(ScopeType::class, 'candidate_scope_type', 'request_candidate_id', 'scope_type_id')
            ->using(CandidateScopeType::class)
            ->withPivot('status', 'assigned_at', 'started_at', 'completed_at', 'findings')
            ->orderBy('scope_types.sort_order')
            ->orderBy('scope_types.id');
    }

    public function consentRecords(): HasMany
    {
        return $this->hasMany(ConsentRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CandidateDocument::class);
    }
}
