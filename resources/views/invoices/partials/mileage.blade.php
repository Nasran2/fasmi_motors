@php($invoiceIntake = $invoice->jobCard?->intake)
@if($invoiceIntake?->current_mileage !== null || $invoiceIntake?->next_service_km !== null)
    <div class="mileage-highlight">
        <table><tr>
            @if($invoiceIntake?->current_mileage !== null)
                <td class="mileage-current"><span class="mileage-label">Current KM: </span><strong class="mileage-value">{{ number_format($invoiceIntake->current_mileage) }} km</strong></td>
            @endif
            @if($invoiceIntake?->next_service_km !== null)
                <td class="mileage-next"><span class="mileage-label">Next KM: </span><strong class="mileage-value">{{ number_format($invoiceIntake->next_service_km) }} km</strong></td>
            @endif
        </tr></table>
    </div>
@endif
