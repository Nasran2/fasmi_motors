<?php

namespace App\Services;

use App\Models\BikeIntake;
use App\Models\Expense;
use App\Models\ExtraIncome;
use App\Models\Invoice;
use App\Models\JobAdvance;
use App\Models\JobCard;
use App\Models\OwnerDailySummary;
use App\Models\OwnerSummarySetting;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SmsSetting;
use App\Models\TechnicianAdvance;
use App\Scopes\ShopScope;
use App\Services\Sms\PhoneFormatter;
use App\Services\Sms\TextitSmsService;
use App\Services\Sms\WorkshopSmsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class OwnerDailySummaryService
{
    public const SECTIONS = [
        'intakes' => 'Bike intakes', 'parts_sales' => 'Parts-only sales',
        'job_payments' => 'Job card payments received', 'waiting' => 'Waiting after intake',
        'unfinished' => 'Unfinished job cards', 'expenses' => 'Expenses',
        'advances' => 'Customer advances received', 'staff_advances' => 'Staff advances paid',
        'extra_income' => 'Other income', 'low_stock' => 'Low-stock parts',
    ];

    public function build(string $date): array
    {
        // Owner reports always cover the workshop, irrespective of the staff member's selected shop.
        $intakes = BikeIntake::with('bike.customer')->whereDate('intake_date', $date)->orderBy('id')->get();
        $waiting = BikeIntake::with('bike.customer')->doesntHave('jobCard')->orderBy('intake_date')->get();
        $unfinished = JobCard::with(['intake.bike.customer', 'technician'])->whereNotIn('status', ['Completed', 'Billed', 'Delivered', 'Cancelled'])->orderBy('created_at')->get();
        $parts = Invoice::withoutGlobalScopes()->with('customer')->where('shop_type', 'workshop')->where('invoice_type', 'Parts Sale')->where('status', '!=', 'Cancelled')->billDatedOn($date)->get();
        $payments = Payment::with(['invoice' => fn ($q) => $q->withoutGlobalScopes()->with(['customer', 'jobCard.intake.bike.customer'])])
            ->where('status', 'Completed')->whereNull('job_advance_id')
            ->whereNotIn('method', ['Salary Deduction', 'Manual Clearance', 'Advance Deduction', 'Staff Due Payment'])
            ->whereDate('paid_at', $date)->whereHas('invoice', fn ($q) => $q->withoutGlobalScopes()->where('shop_type', 'workshop')->whereNotNull('job_card_id')->where('status', '!=', 'Cancelled')->where('invoice_type', '!=', 'Quotation'))->get();
        $accountService = app(AccountService::class);
        $paymentRows = $payments->map(function ($payment) use ($accountService) {
            $allocation = $payment->receiving_account
                ? [app(OutgoingFundingService::class)->type($payment->receiving_account) => (int) round((float) $payment->amount * 100)]
                : $accountService->paymentReceiptAllocation($payment->invoice, $payment);
            $job = $payment->invoice->jobCard;

            return ['title' => $payment->number, 'subtitle' => implode(' · ', array_filter([$payment->invoice->number, $job?->number, $job?->bike?->number, $job?->customer?->name, $payment->method])),
                'amount' => round((float) $payment->amount, 2), 'main' => ($allocation['main'] ?? 0) / 100,
                'spare_parts' => ($allocation['spare_parts'] ?? 0) / 100, 'washing' => ($allocation['washing'] ?? 0) / 100, 'bank' => ($allocation['bank'] ?? 0) / 100];
        })->all();
        $expenses = Expense::withoutGlobalScope(ShopScope::class)->with('account')->where('shop_type', 'workshop')->whereDate('expense_date', $date)->get();
        $advances = JobAdvance::with('jobCard.intake.bike.customer')->whereDate('paid_at', $date)->where('status', 'Completed')->get();
        $staff = TechnicianAdvance::with('technician')->whereDate('payment_date', $date)->whereNull('cancelled_at')->where('status', '!=', 'Cancelled')->get();
        $extra = ExtraIncome::withoutGlobalScope(ShopScope::class)->where('shop_type', 'workshop')->whereDate('income_date', $date)
            ->where(fn ($q) => $q->whereNull('cheque_id')->orWhereHas('cheque', fn ($c) => $c->where('status', 'Cleared')))->get();
        $stock = Product::withoutGlobalScope(ShopScope::class)->where('shop_type', 'workshop')->withSum('stocks', 'quantity')->where('active', true)
            ->whereRaw('(select coalesce(sum(quantity), 0) from store_stocks where store_stocks.product_id = products.id) <= products.minimum_stock')
            ->orderBy('stocks_sum_quantity')->orderBy('id')->get();
        $bikeRow = fn ($intake) => ['title' => optional($intake->bike)->number ?? 'Bike', 'subtitle' => implode(' · ', array_filter([$intake->intake_number, $intake->bike?->customer?->name, $intake->intake_date?->format('d M Y'), $intake->complaint]))];
        $rows = [
            'intakes' => $intakes->map($bikeRow)->all(),
            'parts_sales' => $parts->map(fn ($p) => ['title' => $p->number, 'subtitle' => optional($p->customer)->name ?? 'Walk-in customer', 'amount' => (float) $p->total])->all(),
            'job_payments' => $paymentRows,
            'waiting' => $waiting->map($bikeRow)->all(),
            'unfinished' => $unfinished->map(fn ($j) => ['title' => optional($j->bike)->number ?? $j->number, 'subtitle' => implode(' · ', array_filter([$j->number, $j->customer?->name, $j->status, $j->technician?->name]))])->all(),
            'expenses' => $expenses->map(fn ($e) => ['title' => $e->category, 'subtitle' => implode(' · ', array_filter([$e->vendor, $e->account?->name, $e->note])), 'amount' => (float) $e->amount])->all(),
            'advances' => $advances->map(fn ($a) => ['title' => $a->number, 'subtitle' => implode(' · ', array_filter([$a->jobCard?->number, $a->jobCard?->bike?->number, $a->method])), 'amount' => (float) $a->amount])->all(),
            'staff_advances' => $staff->map(fn ($a) => ['title' => optional($a->technician)->name ?? $a->number, 'subtitle' => $a->number.' · '.$a->payment_method, 'amount' => (float) $a->net_amount])->all(),
            'extra_income' => $extra->map(fn ($i) => ['title' => $i->title, 'subtitle' => $i->number.' · '.$i->destination_label, 'amount' => (float) $i->amount])->all(),
            'low_stock' => $stock->map(fn ($p) => ['title' => $p->name, 'subtitle' => $p->code, 'quantity' => (float) ($p->stocks_sum_quantity ?? 0), 'minimum' => (float) $p->minimum_stock])->all(),
        ];
        $sections = OwnerSummarySetting::instance()->sections ?? array_keys(self::SECTIONS);
        $result = ['date' => $date, 'generated_at' => now('Asia/Colombo')->toIso8601String(), 'sections' => []];
        foreach (self::SECTIONS as $key => $label) {
            if (! in_array($key, $sections, true)) {
                continue;
            }
            $money = in_array($key, ['parts_sales', 'job_payments', 'expenses', 'advances', 'staff_advances', 'extra_income'], true);
            $result['sections'][$key] = ['label' => $label, 'money' => $money, 'total' => $money ? round(array_sum(array_column($rows[$key], 'amount')), 2) : count($rows[$key]), 'rows' => $rows[$key]];
        }
        $result['job_allocation'] = ['main' => round(array_sum(array_column($paymentRows, 'main')), 2), 'spare_parts' => round(array_sum(array_column($paymentRows, 'spare_parts')), 2), 'washing' => round(array_sum(array_column($paymentRows, 'washing')), 2), 'bank' => round(array_sum(array_column($paymentRows, 'bank')), 2)];
        if (isset($result['sections']['job_payments']) || isset($result['sections']['parts_sales'])) {
            $result['account_summary'] = app(OwnerAccountSummaryService::class)->build($date);
        }

        return $result;
    }

    public function send(string $date, bool $manual = false): array
    {
        return Cache::lock('owner-summary:'.$date, 180)->block(5, function () use ($date, $manual) {
            $settings = OwnerSummarySetting::instance();
            $gateway = SmsSetting::instance();
            if (! $manual && ! $settings->enabled) {
                return ['success' => false, 'status' => 'disabled', 'error' => 'Automatic owner summaries are switched off.'];
            }
            if (! $gateway->enabled || ($manual ? ! $gateway->manual_sms_enabled : ! $gateway->auto_sms_enabled)) {
                return ['success' => false, 'status' => 'disabled', 'error' => 'Enable the SMS gateway and '.($manual ? 'manual' : 'automatic').' SMS in SMS Settings.'];
            }
            if (! PhoneFormatter::isValid(PhoneFormatter::format((string) $settings->phone))) {
                return ['success' => false, 'status' => 'failed', 'error' => 'Save a valid owner mobile number first.'];
            }
            if (! WorkshopSmsService::hasPublicBaseUrl()) {
                return ['success' => false, 'status' => 'failed', 'error' => 'Set APP_URL to the live HTTPS address so the owner can open the protected report.'];
            }
            $alreadySent = OwnerDailySummary::whereDate('summary_date', $date)->where('delivery_mode', 'automatic')->whereNotNull('sent_at')->exists();
            if (! $manual && $alreadySent) {
                return ['success' => true, 'status' => 'duplicate'];
            }
            if (! $manual) {
                $attempts = OwnerDailySummary::whereDate('summary_date', $date)->where('delivery_mode', 'automatic');
                if ((clone $attempts)->count() >= 3) {
                    return ['success' => false, 'status' => 'disabled', 'error' => 'Three automatic attempts failed today. Check SMS logs and send manually.'];
                }
                if ((clone $attempts)->where('created_at', '>', now()->subMinutes(15))->exists()) {
                    return ['success' => false, 'status' => 'disabled', 'error' => 'Waiting 15 minutes before retrying the owner summary.'];
                }
            }
            // Each explicit resend receives its own immutable snapshot and link. Old links remain accurate.
            $snapshot = $this->build($date);
            $report = OwnerDailySummary::create(['summary_date' => $date, 'token' => Str::random(64), 'snapshot' => $snapshot, 'delivery_mode' => $manual ? 'manual' : 'automatic']);
            $result = app(TextitSmsService::class)->send($settings->phone, $this->message($report), [
                'module' => 'Owner daily summary', 'message_type' => 'Owner daily summary', 'recipient_name' => 'Owner', 'recipient_type' => 'owner',
                'reference_no' => 'DAY-'.$date, 'related_type' => $report->getMorphClass(), 'related_id' => $report->id,
            ]);
            $report->update(['sent_at' => $result['success'] ? now() : null, 'sms_log_id' => $result['log_id']]);

            return $result;
        });
    }

    public function message(OwnerDailySummary $report): string
    {
        $snapshot = $report->snapshot;
        $lines = ['Fasmir Motors | '.$snapshot['date']];
        foreach ($snapshot['sections'] as $key => $section) {
            $lines[] = $section['label'].': '.($section['money'] ? 'Rs '.number_format($section['total'], 2) : $section['total']);
            if ($key === 'job_payments') {
                $lines[] = 'Main Rs '.number_format($snapshot['job_allocation']['main'], 2).'; Parts Rs '.number_format($snapshot['job_allocation']['spare_parts'], 2);
                if (($snapshot['job_allocation']['bank'] ?? 0) > 0) {
                    $lines[] = 'Direct bank Rs '.number_format($snapshot['job_allocation']['bank'], 2);
                }
            }
        }
        $lines[] = 'PIN-protected details: '.WorkshopSmsService::publicBaseUrl().route('owner-summary.open', $report->token, false);

        return implode("\n", $lines);
    }
}
