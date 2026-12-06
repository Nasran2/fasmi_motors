<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>Owner daily summary · {{ $snapshot['date'] }}</title>
@include('owner-summary.styles')
<style>body{margin:0;padding:20px 14px;background:#f1f5f5}@media(min-width:700px){body{padding:40px 24px}}</style>
</head><body><main class="os">
<div class="hero">
  <div class="hero-top"><span class="eyebrow">Fasmir Motors</span><form method="POST" action="{{ route('owner-summary.lock', $token) }}">@csrf<button class="lock" type="submit">Lock report</button></form></div>
  <h1>Your daily summary</h1>
  <p class="muted" style="margin-top:6px">{{ \Carbon\Carbon::parse($snapshot['date'])->format('l, d F Y') }}</p>
  <div style="margin-top:16px"><span class="badge">Private · Owner access</span></div>
</div>
@include('owner-summary.cards')
<p class="footer">Generated {{ \Carbon\Carbon::parse($snapshot['generated_at'])->timezone('Asia/Colombo')->format('d M Y, h:i A') }} · Sri Lanka<br>Read-only access · Session locks after 30 minutes</p>
</main></body></html>
