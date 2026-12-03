@php($invoiceIntake = $invoice->jobCard?->intake)
@if($invoiceIntake?->current_mileage !== null)
    <div class="{{ $mileageClass }}">Current KM: {{ number_format($invoiceIntake->current_mileage) }} km</div>
@endif
@if($invoiceIntake?->next_service_km !== null)
    <div class="{{ $mileageClass }}">Next KM: {{ number_format($invoiceIntake->next_service_km) }} km</div>
@endif
