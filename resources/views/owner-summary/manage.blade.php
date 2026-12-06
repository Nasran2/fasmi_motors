<x-layouts::app title="Owner Daily Summary">
@include('owner-summary.styles')
<div class="os space-y-5">
  <div class="hero">
    <div class="hero-top"><span class="eyebrow">Owner daily summary</span><span class="badge">8:00 PM · Sri Lanka</span></div>
    <h1>Close the day, keep informed.</h1>
    <p class="muted" style="margin-top:8px">Preview any date and send its summary to the owner. Automatic delivery runs every evening.</p>
  </div>
  @if(session('success'))<div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-800" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
  <div class="hero">
    <h2 class="font-bold text-lg">Delivery setup</h2>
    <p class="muted" style="margin:8px 0 15px">SMS gateway: {{ $gateway->enabled ? 'Enabled' : 'Disabled' }} · Automatic SMS: {{ $gateway->auto_sms_enabled ? 'Enabled' : 'Disabled' }} · Manual SMS: {{ $gateway->manual_sms_enabled ? 'Enabled' : 'Disabled' }}.</p>
    @if(auth()->user()->canAccess('sms.settings'))<p class="muted" style="margin-bottom:15px"><a class="underline text-blue-800" href="{{ route('sms.settings') }}">Configure SMS gateway and credentials</a></p>@endif
    @if(!$settings->phone)<p class="note">Save the owner's mobile number below to start daily delivery.</p>@endif
    @if(!\App\Services\Sms\WorkshopSmsService::hasPublicBaseUrl())<p class="note">Set APP_URL to your live HTTPS address before sending. The owner must be able to open the protected link from their phone.</p>@endif
    <p class="muted" style="margin-bottom:15px">Scheduler: @if($settings->scheduler_checked_at && $settings->scheduler_checked_at->gt(now()->subMinutes(10))) Running · last checked {{ $settings->scheduler_checked_at->diffForHumans() }} @else No recent scheduler check. Configure the server's Laravel scheduler. @endif</p>
    @if(auth()->user()->canAccess('settings.sms'))
    <form method="POST" action="{{ route('owner-summary.settings') }}" class="space-y-4">
      @csrf
      <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-semibold">Owner mobile number<input type="tel" name="phone" value="{{ old('phone', $settings->phone) }}" placeholder="0771234567" required class="form-input mt-1 w-full"></label>
        <label class="block text-sm font-semibold">Change four-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" placeholder="Leave blank to keep current PIN" class="form-input mt-1 w-full"><small class="muted">Initial PIN: 0000. Changing it locks existing owner sessions.</small></label>
      </div>
      <input type="hidden" name="enabled" value="0">
      <label class="flex gap-2 items-center text-sm"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings->enabled))> Send automatically every day at 8:00 PM</label>
      <fieldset><legend class="text-sm font-semibold mb-2">Include in SMS and owner report</legend><div class="grid gap-3 sm:grid-cols-2">
        @foreach($sections as $key => $label)<label class="flex gap-2 items-center text-sm"><input type="checkbox" name="sections[]" value="{{ $key }}" @checked(in_array($key, old('sections', $settings->sections ?? array_keys($sections))))> {{ $label }}</label>@endforeach
      </div></fieldset>
      <button class="btn-primary w-full sm:w-auto" type="submit">Save delivery settings</button>
    </form>
    @endif
  </div>
  <div class="hero">
    <h2 class="font-bold text-lg mb-3">Choose summary date</h2>
    <div class="flex flex-wrap items-end gap-3">
      <form method="GET" action="{{ route('owner-summary.manage') }}" class="flex flex-wrap items-end gap-2"><label class="text-sm font-semibold">Date<input type="date" name="date" value="{{ $date }}" max="{{ today()->toDateString() }}" required class="form-input block mt-1"></label><button class="btn-secondary" type="submit">Preview date</button></form>
      @if(auth()->user()->canAccess('sms.send'))<form method="POST" action="{{ route('owner-summary.send') }}">@csrf<input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="_submission_token" value="{{ \Illuminate\Support\Str::uuid() }}"><button class="btn-primary" type="submit">Send {{ \Carbon\Carbon::parse($date)->format('d M') }} SMS</button></form>@endif
    </div>
    <p class="muted" style="margin-top:12px">Manual sends create a saved report for this date. They do not stop the automatic evening summary.</p>
  </div>
  <div><p class="eyebrow" style="margin:0 0 12px">Preview · {{ \Carbon\Carbon::parse($date)->format('d M Y') }}</p>@include('owner-summary.cards')</div>
  <div class="hero"><h2 class="font-bold text-lg mb-3">Recent reports</h2>
    @forelse($history as $report)<div class="row"><div class="row-title"><span>{{ $report->summary_date->format('d M Y') }}</span><span class="muted">{{ $report->sent_at ? 'SMS sent '.$report->sent_at->format('h:i A') : 'SMS not sent' }}</span></div><a class="text-blue-800 text-sm underline" target="_blank" rel="noopener noreferrer" href="{{ route('owner-summary.open', $report->token) }}">Open PIN-protected report</a></div>@empty<p class="muted">No owner summaries sent yet.</p>@endforelse
  </div>
</div>
</x-layouts::app>
