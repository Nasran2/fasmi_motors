<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Setting;
use App\Models\StockBatch;
use App\Models\StoreStock;
use App\Models\Technician;
use App\Models\TechnicianCommission;
use App\Support\InvoiceNumber;
use App\Support\PreviousCustomerBalance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkshopService
{
    public function ledger(Account $account, string $type, float $amount, string $description, ?Model $reference = null, ?string $category = null): AccountTransaction
    {
        $accountType = match ($account->code) {
            'SPARE' => 'spare_parts',
            'BANK' => 'bank',
            default => 'main',
        };

        return app(AccountService::class)->recordTransaction(
            $accountType,
            $type,
            $amount,
            $description,
            $reference,
            null,
            null,
            $account->id,
            now(),
            $category,
        );
    }

    public function invoice(JobCard $job, float $paid, string $method, ?int $accountId = null, ?array $payments = null, ?int $partsTechnicianId = null, bool $includePrevious = true, $paidAt = null, ?array $allocations = null): Invoice
    {
        return DB::transaction(function () use ($job, $paid, $method, $accountId, $payments, $partsTechnicianId, $includePrevious, $paidAt, $allocations) {
            $job = JobCard::lockForUpdate()->findOrFail($job->id);
            if ($job->invoice) {
                throw ValidationException::withMessages(['invoice' => 'This job card is already billed.']);
            }
            $total = $job->total;
            if ($paid < 0) {
                throw ValidationException::withMessages(['paid_amount' => 'Paid amount cannot be negative.']);
            }
            $invoice = $job->invoices()->create([
                'number' => InvoiceNumber::next('Job Card Bill'),
                'invoice_type' => 'Job Card Bill',
                'bill_date' => $job->bill_date?->copy()->setTimeFrom(now()),
                'customer_id' => $job->customer_id,
                'bike_id' => $job->bike?->id,
                'subtotal' => $job->subtotal, 'discount' => $job->discount, 'tax' => $job->tax,
                'parts_amount' => $job->parts_total, 'service_amount' => $job->invoice_service_amount, 'labor_amount' => $job->labor_total,
                'washing_amount' => $job->washing_total, 'other_amount' => $job->other_total, 'payment_method' => $method,
                'total' => $total, 'paid_amount' => 0, 'due_amount' => $total,
                'status' => $paid >= $total ? 'Paid' : ($paid > 0 ? 'Partially Paid' : 'Unpaid'), 'due_date' => $paid < $total ? ($job->bill_date ?? today())->copy()->addDays(30) : null,
                'public_token' => Str::random(48), 'link_expires_at' => now()->addDays(90), 'created_by' => auth()->id(),
            ]);
            $settlement = app(SettlementService::class);
            $rows = $payments ?? $settlement->rows(['paid_amount' => $paid, 'payment_method' => $method, 'account_id' => $accountId ?? Account::systemAccount('main')->id]);
            $job->setRelation('invoice', $invoice);
            app(JobAdvanceService::class)->applyToInvoice($job, $invoice, $includePrevious);
            $available = (float) $invoice->due_amount + ($includePrevious && $job->show_previous_balance_on_bill ? PreviousCustomerBalance::total(PreviousCustomerBalance::selectedForJob($job)) : 0);
            if ($settlement->total(array_filter($rows, fn ($row) => $row['method'] !== 'Cash')) > round($available, 2)) {
                throw ValidationException::withMessages(['paid_amount' => 'Non-cash payments cannot exceed the available bill balances.']);
            }
            if ($allocations !== null) {
                if (array_key_exists('current', $allocations)) {
                    $allocations[$invoice->id] = $allocations['current'];
                    unset($allocations['current']);
                }
            }
            app(JobPaymentAllocationService::class)->receive($job, $invoice, $rows, $paidAt, includePrevious: $includePrevious, allocations: $allocations);
            $invoice->refresh();
            $invoice->payment_method = count($rows) > 1 ? 'Mixed' : $method;
            $settlement->saveStatus($invoice);
            $job->update(['status' => 'Billed']);
            app(ServiceReminderService::class)->createForJob($job);

            // Calculate Commission automatically if the technician is eligible
            if ($job->main_technician_id) {
                $technician = Technician::find($job->main_technician_id);
                if ($technician && $technician->commission_enabled) {

                    // Regular job commission includes service and labor only.
                    if ((float) $technician->commission_percentage > 0) {
                        $base = 0;
                        if (preg_match('/service|labou?r|bill/i', $technician->commission_type)) {
                            $base = $job->service_labor_commission_base;
                        }

                        if ($base > 0) {
                            TechnicianCommission::create([
                                'technician_id' => $technician->id,
                                'job_card_id' => $job->id,
                                'invoice_id' => $invoice->id,
                                'commission_type' => JobCommissionService::TYPE,
                                'percentage' => (float) $technician->commission_percentage,
                                'base_amount' => $base,
                                'amount' => round($base * ((float) $technician->commission_percentage / 100), 2),
                                'earned_date' => $invoice->bill_date->toDateString(),
                                'status' => 'Pending',
                                'created_by' => auth()->id(),
                            ]);
                        }
                    }
                }
            }

            // 2. Parts Commission (Assigned to $partsTechnicianId if provided, otherwise main_technician_id)
            $partsTechId = $partsTechnicianId ?? $job->main_technician_id;
            if ($partsTechId) {
                $partsTechnician = Technician::find($partsTechId);
                if ($partsTechnician && $partsTechnician->commission_enabled && (float) $partsTechnician->parts_commission_percentage > 0) {
                    $baseParts = 0;
                    if (stripos($partsTechnician->commission_type, 'profit') !== false) {
                        $baseParts = DB::table('job_card_parts')->where('job_card_id', $job->id)->sum('profit');
                    } else {
                        $baseParts = (float) $job->parts_total;
                    }

                    if ($baseParts > 0) {
                        TechnicianCommission::create([
                            'technician_id' => $partsTechnician->id,
                            'job_card_id' => $job->id,
                            'invoice_id' => $invoice->id,
                            'commission_type' => 'Job Card - Parts',
                            'percentage' => (float) $partsTechnician->parts_commission_percentage,
                            'base_amount' => $baseParts,
                            'amount' => round($baseParts * ((float) $partsTechnician->parts_commission_percentage / 100), 2),
                            'earned_date' => $invoice->bill_date->toDateString(),
                            'status' => 'Pending',
                            'created_by' => auth()->id(),
                        ]);
                    }
                }
            }

            app(WashingCommissionService::class)->sync($job);

            return $invoice;
        });
    }

    public function adjustStock(int $storeId, int $productId, float $quantity, string $type, ?Model $reference = null, ?string $note = null, ?int $stockBatchId = null, float $costPrice = 0, float $sellingPrice = 0): StoreStock
    {
        return DB::transaction(function () use ($storeId, $productId, $quantity, $type, $reference, $note, $stockBatchId, $costPrice, $sellingPrice) {
            $stock = StoreStock::query()->lockForUpdate()->firstOrCreate(['store_id' => $storeId, 'product_id' => $productId], ['quantity' => 0]);
            $new = (float) $stock->quantity + $quantity;
            if ($new < 0 && SettingValue::bool('negative_stock', false) === false) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient stock.']);
            }
            $stock->update(['quantity' => $new]);
            DB::table('stock_movements')->insert(['store_id' => $storeId, 'product_id' => $productId, 'stock_batch_id' => $stockBatchId, 'type' => $type, 'quantity' => $quantity, 'balance_after' => $new, 'cost_price' => $costPrice, 'selling_price' => $sellingPrice,
                'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(), 'note' => $note, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

            if ($stockBatchId) {
                $batch = StockBatch::lockForUpdate()->find($stockBatchId);
                if ($batch) {
                    if ($batch->product_id !== $productId || $batch->store_id !== $storeId || $batch->status !== 'active') {
                        throw ValidationException::withMessages(['stock_batch_id' => 'The selected batch does not belong to this product and store.']);
                    }
                    $newBatchQuantity = (float) $batch->available_qty + $quantity;
                    if ($newBatchQuantity < 0 && SettingValue::bool('negative_stock', false) === false) {
                        throw ValidationException::withMessages(['quantity' => 'Insufficient stock in the selected batch.']);
                    }
                    $batch->update(['available_qty' => $newBatchQuantity]);
                }
            }

            return $stock;
        });
    }
}

final class SettingValue
{
    public static function bool(string $key, bool $default): bool
    {
        return filter_var(Setting::valueFor($key, $default), FILTER_VALIDATE_BOOL);
    }
}
