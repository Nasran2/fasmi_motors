<?php

namespace App\Services\Sms;

use App\Models\TechnicianAdvance;
use App\Models\SmsLog;
use Illuminate\Support\Facades\Log;
use App\Services\StaffDueService;

class StaffAdvanceSmsService
{
    public function message(TechnicianAdvance $advance): string
    {
        $money = fn ($value) => number_format((float) $value, 2);
        $dues = app(StaffDueService::class)->summary($advance->technician_id, $advance->payment_date->toDateString());
        $settlement = app(StaffDueService::class)->advanceSettlement($advance);
        $lines = ['Fasmir Motors', 'Advance payment · '.$advance->payment_date->format('d M Y'),
            $advance->technician->name.' · '.$advance->number, 'Advance: Rs. '.$money($advance->amount)];
        foreach ($settlement?->allocations ?? [] as $item) {
            $lines[] = $item['label'].' ('.$item['date'].'): deducted Rs. '.$money($item['amount']).', due Rs. '.$money($item['after']).' ['.($item['reference'] ?? '').']';
        }
        $lines[] = 'Total dues deducted: Rs. '.$money($advance->due_recovered_amount);
        $lines[] = 'Cash/payment given: Rs. '.$money($advance->net_amount);
        $lines[] = 'Salary deduction: Rs. '.$money($advance->amount).' in '.$advance->deduct_month->format('M Y');
        if ($dues['total'] > 0) {
            $lines[] = 'Remaining total due: Rs. '.$money($dues['total']);
            foreach ($dues['items'] as $item) {
                $lines[] = $item['label'].' ('.$item['date'].'): Rs. '.$money($item['remaining']).' ['.($item['reference'] ?? '').']';
            }
        } else {
            $lines[] = 'Remaining due: Rs. 0.00';
        }

        return implode("\n", $lines);
    }

    public function send(TechnicianAdvance $advance): array
    {
        try {
            $message = $this->message($advance);
            return app(TextitSmsService::class)->send($advance->technician->phone ?? '', $message, [
                'module' => 'staff_advance', 'message_type' => 'Staff Advance Payment', 'recipient_type' => 'staff',
                'recipient_name' => $advance->technician->name, 'reference_no' => $advance->number,
                'related_type' => $advance->getMorphClass(), 'related_id' => $advance->id,
            ]);
        } catch (\Throwable $error) {
            Log::warning('Staff advance saved but SMS failed.', ['advance_id' => $advance->id, 'exception' => $error::class]);
            SmsLog::create(['phone' => $advance->technician->phone ?? '', 'phone_number' => $advance->technician->phone ?? '',
                'message' => $message ?? 'Advance '.$advance->number, 'module' => 'staff_advance',
                'message_type' => 'Staff Advance Payment', 'recipient_type' => 'staff', 'recipient_name' => $advance->technician->name,
                'reference_no' => $advance->number, 'reference_type' => $advance->getMorphClass(), 'reference_id' => $advance->id,
                'status' => 'failed', 'provider' => 'textit', 'failure_reason' => 'SMS service unavailable. Review settings and retry.', 'sent_by' => auth()->id()]);
            return ['success' => false];
        }
    }
}
