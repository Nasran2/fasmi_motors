<?php

namespace App\Http\Controllers;

use App\Models\Bike;
use App\Models\BikeIntake;
use App\Models\Customer;
use App\Models\Technician;
use App\Services\OpeningBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BikeIntakeController extends Controller
{
    public function index(Request $r)
    {
        $q = BikeIntake::with('bike.customer', 'jobCard')->latest('intake_date')->latest();
        $term = trim($r->string('q')->limit(120, '')->toString());
        if ($term !== '') {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $term);
            $words = array_filter(explode(' ', $term));
            $q->where(function ($query) use ($term, $clean, $words) {
                $query->where('intake_number', 'like', '%'.$term.'%')
                    ->orWhereHas('bike', fn ($x) => $x->where('number', 'like', '%'.$term.'%')->orWhere('model', 'like', '%'.$term.'%'))
                    ->orWhereHas('bike.customer', fn ($x) => $x->where('name', 'like', '%'.$term.'%')->orWhere('phone', 'like', '%'.$term.'%'));
                if ($clean !== '') {
                    $query->orWhereRaw("replace(replace(intake_number, '-', ''), ' ', '') like ?", ["%{$clean}%"])
                        ->orWhereHas('bike', fn ($b) => $b->whereRaw("replace(replace(number, '-', ''), ' ', '') like ?", ["%{$clean}%"]))
                        ->orWhereHas('bike.customer', fn ($c) => $c->whereRaw("replace(replace(phone, '-', ''), ' ', '') like ?", ["%{$clean}%"]));
                }
                if (count($words) > 1) {
                    $query->orWhere(function ($sub) use ($words) {
                        foreach ($words as $w) {
                            $sub->where(function ($wSub) use ($w) {
                                $wSub->where('intake_number', 'like', '%'.$w.'%')
                                    ->orWhereHas('bike', fn ($x) => $x->where('number', 'like', '%'.$w.'%')->orWhere('model', 'like', '%'.$w.'%'))
                                    ->orWhereHas('bike.customer', fn ($x) => $x->where('name', 'like', '%'.$w.'%')->orWhere('phone', 'like', '%'.$w.'%'));
                            });
                        }
                    });
                }
            });
        }

        if ($r->boolean('suggestions')) {
            return response()->json($q->limit(8)->get()->map(fn (BikeIntake $intake) => [
                'title' => $intake->intake_number,
                'detail' => implode(' · ', array_filter([$intake->bike?->number, $intake->bike?->model, $intake->bike?->customer?->name])),
                'url' => route('intakes.show', $intake),
            ]));
        }

        return view('intakes.index', ['intakes' => $q->paginate(15)->withQueryString()]);
    }

    public function create()
    {
        return view('intakes.create', ['technicians' => Technician::where('active', true)->get()]);
    }

    public function lookup(string $query)
    {
        $term = trim($query);
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $term);
        $words = array_filter(explode(' ', $term));

        $bikes = Bike::with([
            'customer',
            'technician',
            'intakes' => fn ($q) => $q->latest('intake_date')->latest('id')->with('jobCard.invoice'),
        ])
            ->withSum('invoices as total_due', 'due_amount')
            ->where(function ($q) use ($term, $clean, $words) {
                $q->where('number', 'like', "%{$term}%")
                    ->orWhere('model', 'like', "%{$term}%")
                    ->orWhere('chassis_number', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
                if ($clean !== '') {
                    $q->orWhereRaw("replace(replace(number, '-', ''), ' ', '') like ?", ["%{$clean}%"])
                        ->orWhereHas('customer', fn ($c) => $c->whereRaw("replace(replace(phone, '-', ''), ' ', '') like ?", ["%{$clean}%"]));
                }
                if (count($words) > 1) {
                    $q->orWhere(function ($sub) use ($words) {
                        foreach ($words as $w) {
                            $sub->where(function ($wSub) use ($w) {
                                $wSub->where('number', 'like', "%{$w}%")
                                    ->orWhere('model', 'like', "%{$w}%")
                                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$w}%")->orWhere('phone', 'like', "%{$w}%"));
                            });
                        }
                    });
                }
            })
            ->limit(10)
            ->get()
            ->each(function (Bike $bike) {
                $latestIntake = $bike->intakes->first();
                if ($bike->last_mileage === null && $latestIntake?->current_mileage !== null) {
                    $bike->last_mileage = $latestIntake->current_mileage;
                }
            });

        $customers = Customer::doesntHave('bikes')
            ->where(function ($q) use ($term, $clean, $words) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
                if ($clean !== '') {
                    $q->orWhereRaw("replace(replace(phone, '-', ''), ' ', '') like ?", ["%{$clean}%"]);
                }
                if (count($words) > 1) {
                    $q->orWhere(function ($sub) use ($words) {
                        foreach ($words as $w) {
                            $sub->where(function ($wSub) use ($w) {
                                $wSub->where('name', 'like', "%{$w}%")
                                    ->orWhere('phone', 'like', "%{$w}%");
                            });
                        }
                    });
                }
            })
            ->limit(5)
            ->get();

        return response()->json([
            'bikes' => $bikes,
            'customers' => $customers,
        ]);
    }

    public function store(Request $r)
    {
        $v = $r->validate(OpeningBalanceService::rules() + ['intake_date' => 'sometimes|required|date_format:Y-m-d', 'bike_number' => 'required|max:30', 'bike_model' => 'required|max:100', 'chassis_number' => ['nullable', 'string', 'max:100'], 'phone' => 'nullable|string|max:30', 'complaint' => 'required', 'customer_name' => 'nullable|max:150', 'estimated_amount' => 'nullable|numeric|min:0', 'advance_payment' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999.99', 'payment_method' => 'nullable|in:Cash,Card,Bank Transfer,QR', 'current_mileage' => 'nullable|integer|min:0', 'next_service_km' => 'nullable|integer|min:0', 'next_service_date' => 'nullable|date', 'technician_id' => 'nullable|required_if:is_technician_bike,1|exists:technicians,id']);
        $intake = DB::transaction(function () use ($r, $v) {
            $phone = $v['phone'] ?? '';
            $bike = Bike::with('customer')->where('number', strtoupper($v['bike_number']))->first();
            if ($bike) {
                $bike->customer->update([
                    'name' => filled($v['customer_name'] ?? null) ? $v['customer_name'] : $bike->customer->name,
                    'phone' => $phone !== '' ? $phone : $bike->customer->phone,
                    'address' => $r->filled('address') ? $r->address : $bike->customer->address,
                    'nic' => $r->filled('nic') ? $r->nic : $bike->customer->nic,
                ]);
                $isStaffBike = $r->boolean('is_technician_bike') || (bool) $bike->is_technician_bike;
                $staffTechId = $r->boolean('is_technician_bike') ? $r->technician_id : $bike->technician_id;
                $bike->update([
                    'model' => $v['bike_model'],
                    'chassis_number' => $r->filled('chassis_number') ? $v['chassis_number'] : $bike->chassis_number,
                    'brand' => $r->filled('brand') ? $r->brand : $bike->brand,
                    'color' => $r->filled('color') ? $r->color : $bike->color,
                    'last_mileage' => $r->filled('current_mileage') ? $r->current_mileage : $bike->last_mileage,
                    'is_technician_bike' => $isStaffBike,
                    'technician_id' => $staffTechId,
                ]);
            } else {
                $customer = $phone !== '' ? Customer::where('phone', $phone)->first() : null;
                if ($customer) {
                    $customer->update(['name' => $v['customer_name'] ?? $customer->name, 'address' => $r->address ?? $customer->address, 'nic' => $r->nic ?? $customer->nic]);
                } else {
                    $customer = Customer::create(['name' => $v['customer_name'] ?? null, 'phone' => $phone, 'address' => $r->address, 'nic' => $r->nic]);
                }
                $bike = Bike::create(['customer_id' => $customer->id, 'number' => strtoupper($v['bike_number']), 'model' => $v['bike_model'], 'chassis_number' => $v['chassis_number'] ?? null, 'brand' => $r->brand, 'color' => $r->color, 'last_mileage' => $r->current_mileage, 'is_technician_bike' => $r->boolean('is_technician_bike'), 'technician_id' => $r->technician_id]);
            }

            app(OpeningBalanceService::class)->record($bike->customer, $v, $bike);

            $intakeDate = $v['intake_date'] ?? today()->toDateString();

            $intake = $bike->intakes()->create([
                'intake_number' => BikeIntake::generateNumber($intakeDate),
                'intake_date' => $intakeDate,
                'complaint' => $v['complaint'],
                'current_mileage' => $r->current_mileage,
                'fuel_level' => $r->fuel_level,
                'condition_notes' => $r->condition_notes,
                'accessories' => $r->accessories,
                'estimated_delivery_date' => $r->estimated_delivery_date,
                'estimated_amount' => $r->estimated_amount ?? 0,
                'advance_payment' => $r->advance_payment ?? 0,
                'payment_method' => $r->payment_method,
                'is_service' => $r->boolean('is_service'),
                'next_service_km' => $r->next_service_km,
                'next_service_date' => $r->next_service_date,
                'created_by' => auth()->id(),
            ]);
            app(\App\Services\JobAdvanceService::class)->postIntake($intake);

            return $intake;
        });

        return redirect()->route('intakes.show', $intake)->with('success', 'Bike intake recorded.');
    }

    public function show(BikeIntake $intake)
    {
        return view('intakes.show', ['intake' => $intake->load('bike.customer', 'bike.intakes.jobCard.invoice', 'jobCard.technician')]);
    }

    public function edit(BikeIntake $intake)
    {
        return view('intakes.edit', [
            'intake' => $intake->load('bike.customer'),
            'technicians' => Technician::where('active', true)->get(),
        ]);
    }

    public function update(Request $r, BikeIntake $intake)
    {
        $v = $r->validate(['intake_date' => 'sometimes|required|date_format:Y-m-d', 'bike_number' => 'required|max:30', 'bike_model' => 'required|max:100', 'chassis_number' => ['nullable', 'string', 'max:100'], 'phone' => 'nullable|string|max:30', 'complaint' => 'required', 'customer_name' => 'nullable|max:150', 'estimated_amount' => 'nullable|numeric|min:0', 'advance_payment' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999.99', 'payment_method' => 'nullable|in:Cash,Card,Bank Transfer,QR', 'current_mileage' => 'nullable|integer|min:0', 'next_service_km' => 'nullable|integer|min:0', 'next_service_date' => 'nullable|date', 'technician_id' => 'nullable|required_if:is_technician_bike,1|exists:technicians,id']);

        DB::transaction(function () use ($r, $v, $intake) {
            $intake = BikeIntake::lockForUpdate()->findOrFail($intake->id);
            $locked = $intake->advance_payment > 0 || $intake->jobCard;
            if ($locked && (($r->has('advance_payment') && (float) $r->advance_payment !== (float) $intake->advance_payment)
                || ($intake->advance_payment > 0 && isset($v['intake_date']) && $v['intake_date'] !== $intake->intake_date?->toDateString()))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['advance_payment' => 'Manage payments on the job card. Keep the original intake date.']);
            }
            $phone = $v['phone'] ?? '';
            $bike = Bike::with('customer')->where('number', strtoupper($v['bike_number']))->first();
            if ($bike) {
                $bike->customer->update([
                    'name' => $v['customer_name'] ?? $bike->customer->name,
                    'phone' => array_key_exists('phone', $v) ? $phone : $bike->customer->phone,
                    'address' => $r->has('address') ? $r->address : $bike->customer->address,
                    'nic' => $r->has('nic') ? $r->nic : $bike->customer->nic,
                ]);
                $bike->update([
                    'model' => $v['bike_model'],
                    'chassis_number' => array_key_exists('chassis_number', $v) ? $v['chassis_number'] : $bike->chassis_number,
                    'brand' => $r->has('brand') ? $r->brand : $bike->brand,
                    'color' => $r->has('color') ? $r->color : $bike->color,
                    'last_mileage' => $r->has('current_mileage') ? $r->current_mileage : $bike->last_mileage,
                    'is_technician_bike' => $r->boolean('is_technician_bike'),
                    'technician_id' => $r->technician_id,
                ]);
            } else {
                $customer = $phone !== '' ? Customer::where('phone', $phone)->first() : null;
                if ($customer) {
                    $customer->update(['name' => $v['customer_name'] ?? $customer->name, 'address' => $r->address ?? $customer->address, 'nic' => $r->nic ?? $customer->nic]);
                } else {
                    $customer = Customer::create(['name' => $v['customer_name'] ?? null, 'phone' => $phone, 'address' => $r->address, 'nic' => $r->nic]);
                }
                $bike = Bike::create(['customer_id' => $customer->id, 'number' => strtoupper($v['bike_number']), 'model' => $v['bike_model'], 'chassis_number' => $v['chassis_number'] ?? null, 'brand' => $r->brand, 'color' => $r->color, 'last_mileage' => $r->current_mileage, 'is_technician_bike' => $r->boolean('is_technician_bike'), 'technician_id' => $r->technician_id]);
            }

            $intake->update(['bike_id' => $bike->id, 'intake_date' => $v['intake_date'] ?? $intake->intake_date, 'complaint' => $v['complaint'], 'current_mileage' => $r->current_mileage, 'fuel_level' => $r->fuel_level, 'condition_notes' => $r->condition_notes, 'accessories' => $r->accessories, 'estimated_delivery_date' => $r->estimated_delivery_date, 'estimated_amount' => $r->estimated_amount ?? 0, 'advance_payment' => $locked ? $intake->advance_payment : ($r->advance_payment ?? 0), 'payment_method' => $locked ? $intake->payment_method : $r->payment_method, 'is_service' => $r->boolean('is_service'), 'next_service_km' => $r->next_service_km, 'next_service_date' => $r->next_service_date]);
            if (! $locked) {
                app(\App\Services\JobAdvanceService::class)->postIntake($intake);
            }
        });

        return redirect()->route('intakes.show', $intake)->with('success', 'Bike intake updated.');
    }

    public function destroy(BikeIntake $intake)
    {
        if ($intake->advance_payment > 0) {
            return back()->with('error', 'Cannot delete an intake with an advance payment.');
        }

        if ($intake->jobCard) {
            return back()->with('error', 'Cannot delete intake because it already has a Job Card.');
        }

        $intake->delete();

        return redirect()->route('intakes.index')->with('success', 'Bike intake deleted successfully.');
    }
}
