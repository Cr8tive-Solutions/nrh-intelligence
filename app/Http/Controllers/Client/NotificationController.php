<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Agreement;
use App\Models\Invoice;
use App\Models\InvoicePaymentReceipt;
use App\Models\ReportVersion;
use App\Models\ScreeningRequest;
use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index()
    {
        $customerId = session('client_customer_id');
        $user = Auth::guard('customer_user')->user();

        // Billing notifications follow the Billing section's gates: they only
        // appear for view-billing (their links lead there), and amounts only
        // for view-prices, the permission that hides money everywhere else.
        $canViewBilling = $user->can('view-billing');
        $canViewPrices = $user->can('view-prices');

        $notifications = collect();

        // Agreement expiry warning
        $agreement = Agreement::where('customer_id', $customerId)->first();
        if ($agreement && $agreement->days_left <= 60 && $agreement->days_left >= 0) {
            $notifications->push([
                'type' => $agreement->days_left <= 14 ? 'danger' : 'warning',
                'icon' => 'shield',
                'title' => $agreement->days_left === 0 ? 'Agreement has expired' : 'Agreement expiring in '.$agreement->days_left.' days',
                'body' => 'Your service agreement expires on '.$agreement->expiry_date->format('d M Y').'. Please contact your account manager to renew.',
                'time' => null,
                'read' => false,
            ]);
        }

        if ($canViewBilling) {
            // Unpaid / overdue invoices
            Invoice::where('customer_id', $customerId)
                ->whereIn('status', ['unpaid', 'overdue'])
                ->latest('issued_at')
                ->get()
                ->each(function ($inv) use (&$notifications, $canViewPrices) {
                    $notifications->push([
                        'type' => $inv->status === 'overdue' ? 'danger' : 'warning',
                        'icon' => 'invoice',
                        'title' => 'Invoice '.$inv->number.' is '.$inv->status,
                        'body' => ($canViewPrices ? 'Amount due: MYR '.number_format($inv->total, 2).'. ' : '').'Due date: '.$inv->due_at->format('d M Y').'.',
                        'time' => $inv->issued_at,
                        'read' => false,
                    ]);
                });
        }

        // Recent completed requests
        ScreeningRequest::where('customer_id', $customerId)
            ->complete()
            ->latest('updated_at')
            ->limit(3)
            ->get()
            ->each(function ($req) use (&$notifications) {
                $notifications->push([
                    'type' => 'success',
                    'icon' => 'check',
                    'title' => 'Request '.$req->reference.' completed',
                    'body' => 'All verifications have been finalised. View the report for details.',
                    'time' => $req->updated_at,
                    'read' => true,
                    'link' => route('client.history.details', hid($req->id)),
                ]);
            });

        if ($canViewBilling) {
            // Recent transactions
            Transaction::where('customer_id', $customerId)
                ->latest()
                ->limit(3)
                ->get()
                ->each(function ($txn) use (&$notifications, $canViewPrices) {
                    $notifications->push([
                        'type' => 'info',
                        'icon' => 'transaction',
                        'title' => ucfirst($txn->type).($canViewPrices ? ' of MYR '.number_format($txn->amount, 2) : '').' recorded',
                        'body' => $txn->reference ? 'Reference: '.$txn->reference.'.' : 'Processed via '.$txn->method.'.',
                        'time' => $txn->created_at,
                        'read' => true,
                        // Only completed payments have a receipt page.
                        'link' => $txn->receipt_number
                            ? route('client.billing.transactions.receipt', hid($txn->id))
                            : route('client.billing.transactions'),
                    ]);
                });
        }

        // New / in-progress requests
        ScreeningRequest::where('customer_id', $customerId)
            ->active()
            ->latest()
            ->limit(3)
            ->get()
            ->each(function ($req) use (&$notifications) {
                $notifications->push([
                    'type' => 'info',
                    'icon' => 'request',
                    'title' => 'Request '.$req->reference.' is '.str_replace('_', ' ', $req->status),
                    'body' => 'Your request is being processed by our verification team.',
                    'time' => $req->created_at,
                    'read' => true,
                    'link' => route('client.requests.details', hid($req->id)),
                ]);
            });

        // Preliminary report ready — keyed off issued prelim report versions.
        // ('prelim' was never a screening_requests.status; preliminary reports
        // are report_versions rows with type = 'prelim'.)
        ReportVersion::where('type', 'prelim')
            ->whereHas('screeningRequest', fn ($q) => $q->where('customer_id', $customerId))
            ->with('screeningRequest')
            ->latest('generated_at')
            ->limit(3)
            ->get()
            ->each(function ($rv) use (&$notifications) {
                $req = $rv->screeningRequest;
                $notifications->push([
                    'type' => 'info',
                    'icon' => 'check',
                    'title' => 'Preliminary report ready — '.$req->reference,
                    'body' => 'A preliminary screening report has been issued for this request. Full report to follow.',
                    'time' => $rv->generated_at,
                    'read' => false,
                    'link' => route('client.requests.details', hid($req->id)),
                ]);
            });

        // Updated (re-issued) reports
        ScreeningRequest::where('customer_id', $customerId)
            ->where('status', 'updated')
            ->latest('updated_at')
            ->limit(3)
            ->get()
            ->each(function ($req) use (&$notifications) {
                $notifications->push([
                    'type' => 'success',
                    'icon' => 'check',
                    'title' => 'Report updated — '.$req->reference,
                    'body' => 'A revised screening report has been issued for this request.',
                    'time' => $req->updated_at,
                    'read' => false,
                    'link' => route('client.history.details', hid($req->id)),
                ]);
            });

        if ($canViewBilling) {
            // Payment slip status — verified or rejected in the last 30 days
            InvoicePaymentReceipt::whereHas('invoice', fn ($q) => $q->where('customer_id', $customerId))
                ->whereIn('status', ['verified', 'rejected'])
                ->where('verified_at', '>=', now()->subDays(30))
                ->latest('verified_at')
                ->limit(5)
                ->get()
                ->each(function ($receipt) use (&$notifications, $canViewPrices) {
                    $invoice = $receipt->invoice;
                    if ($receipt->isVerified()) {
                        $notifications->push([
                            'type' => 'success',
                            'icon' => 'invoice',
                            'title' => 'Payment slip verified — '.($invoice?->number ?? ''),
                            'body' => $canViewPrices
                                ? 'Your payment of MYR '.number_format($receipt->amount_claimed, 2).' has been verified. Your account has been updated.'
                                : 'Your payment has been verified. Your account has been updated.',
                            'time' => $receipt->verified_at,
                            'read' => false,
                            'link' => $invoice ? route('client.billing.invoices.show', hid($invoice->id)) : null,
                        ]);
                    } else {
                        $notifications->push([
                            'type' => 'danger',
                            'icon' => 'invoice',
                            'title' => 'Payment slip rejected — '.($invoice?->number ?? ''),
                            'body' => 'Your payment slip could not be verified. Please upload a new slip or contact support.',
                            'time' => $receipt->verified_at,
                            'read' => false,
                            'link' => $invoice ? route('client.billing.invoices.show', hid($invoice->id)) : null,
                        ]);
                    }
                });
        }

        $notifications = $notifications->sortByDesc(fn ($n) => $n['time'])->values();
        $unreadCount = $notifications->where('read', false)->count();

        return view('client.notifications.index', compact('notifications', 'unreadCount'));
    }
}
