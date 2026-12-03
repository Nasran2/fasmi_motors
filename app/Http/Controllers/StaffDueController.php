<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\StaffDueSettlement;
use App\Models\Technician;
use App\Models\TechnicianAdvance;
use App\Models\TechnicianDeduction;
use App\Services\StaffDueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffDueController extends Controller
{
    public function index(Request $request, StaffDueService $dues)
    {
        $request->validate(['technician' => ['nullable', 'integer', 'exists:technicians,id']]);
        $technician = $request->filled('technician') ? Technician::findOrFail($request->technician) : null;

        return view('technicians.dues', [
            'technician' => $technician, 'technicians' => Technician::orderBy('name')->get(),
            'dues' => $technician ? $dues->summary($technician->id) : null,
            'settlements' => $technician ? StaffDueSettlement::where('technician_id', $technician->id)->latest('payment_date')->latest('id')->paginate(15)->withQueryString() : null,
            'accounts' => Account::where('active', true)->get(),
        ]);
    }

    public function data(Request $request, StaffDueService $dues)
    {
        $data = $request->validate(['technician_id' => ['required', 'integer', 'exists:technicians,id'],
            'date' => ['required', 'date_format:Y-m-d'], 'advance_id' => ['nullable', 'integer', 'exists:technician_advances,id']]);
        $advance = ! empty($data['advance_id']) ? TechnicianAdvance::findOrFail($data['advance_id']) : null;
        if ($advance && (int) $advance->technician_id !== (int) $data['technician_id']) {
            $advance = null;
        }

        return response()->json($dues->summary((int) $data['technician_id'], $data['date'], $advance));
    }

    public function store(Request $request, StaffDueService $dues)
    {
        $data = $request->validate([
            'technician_id' => ['required', 'integer', 'exists:technicians,id'],
            'source_type' => ['required', Rule::in(array_keys(StaffDueService::TYPES))],
            'deduction_name' => ['required', 'string', 'max:150'],
            'deduction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999.99'],
            'reference_no' => ['nullable', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($data) {
            Technician::whereKey($data['technician_id'])->lockForUpdate()->firstOrFail();
            TechnicianDeduction::create(array_replace($data, ['reference_no' => ($data['reference_no'] ?? null) ?: 'DUE-'.Str::upper(Str::random(10)),
                'status' => 'pending', 'recovered_amount' => 0, 'created_by' => auth()->id()]));
        });

        return redirect()->route('technicians.dues.index', ['technician' => $data['technician_id']])->with('success', 'Staff due recorded separately.');
    }

    public function collect(Request $request, StaffDueService $dues)
    {
        $data = $request->validate(['technician_id' => ['required', 'integer', 'exists:technicians,id'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_allocations' => ['required', 'array', 'max:1000'],
            'due_allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('active', true)->where('shop_type', session('shop_mode', 'workshop'))],
            'payment_method' => ['required', Rule::in(['Cash', 'Bank Transfer'])], 'note' => ['nullable', 'string', 'max:1000']]);
        if (array_sum($data['due_allocations']) <= 0) {
            throw ValidationException::withMessages(['due_allocations' => 'Enter an amount against at least one due.']);
        }
        if ($data['payment_method'] !== 'Cash' && Account::findOrFail($data['account_id'])->type !== 'bank') {
            throw ValidationException::withMessages(['account_id' => 'Choose Bank Account for a bank transfer.']);
        }
        $dues->settle((int) $data['technician_id'], $data['due_allocations'], $data['payment_date'],
            accountId: (int) $data['account_id'], method: $data['payment_method'], note: $data['note'] ?? null);

        return back()->with('success', 'Payment received and each chosen due updated.');
    }

    public function cancel(TechnicianDeduction $debt)
    {
        DB::transaction(function () use ($debt) {
            Technician::whereKey($debt->technician_id)->lockForUpdate()->firstOrFail();
            $debt = TechnicianDeduction::whereKey($debt->id)->lockForUpdate()->firstOrFail();
            if (! array_key_exists($debt->source_type, StaffDueService::TYPES) || $debt->recovered_amount > 0 || $debt->status !== 'pending') {
                throw ValidationException::withMessages(['due' => 'Only an unrecovered manually added due can be cancelled.']);
            }
            $debt->update(['status' => 'cancelled', 'updated_by' => auth()->id()]);
        });

        return back()->with('success', 'Due cancelled.');
    }

    public function reverse(StaffDueSettlement $settlement, StaffDueService $dues)
    {
        if ($settlement->technician_advance_id) {
            throw ValidationException::withMessages(['due' => 'Edit or delete the originating advance to change its due deductions.']);
        }
        $dues->reverse($settlement);

        return back()->with('success', 'Repayment reversed and the original dues restored.');
    }
}
