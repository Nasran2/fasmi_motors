<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#0b2447">
  <title>Owner daily summary · {{ $snapshot['date'] }}</title>
  @include('owner-summary.styles')
  <style>html{background:#f3f6fa;scroll-behavior:smooth}body{margin:0;padding:18px max(14px,env(safe-area-inset-right)) max(14px,env(safe-area-inset-bottom)) max(14px,env(safe-area-inset-left))}body>.os{width:100%}@media(min-width:700px){body{padding:32px 24px}}@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}</style>
</head>
<body>
<main class="os" id="report-top" data-session-expires="{{ $sessionExpiresAt ?? '' }}">
  <header class="hero report-hero">
    <div class="hero-top">
      <div class="identity"><span class="brand-mark" aria-hidden="true">FM</span><span><span class="brand-name">Fasmir Motors</span><span class="brand-caption">Owner's daily briefing</span></span></div>
      <form method="POST" action="{{ route('owner-summary.lock', $token) }}">@csrf<button class="lock" type="submit" aria-label="Lock report">@include('owner-summary.icon', ['name' => 'lock'])<span>Lock report</span></button></form>
    </div>
    <p class="eyebrow">Your workshop, at a glance</p>
    <h1>Your daily summary</h1>
    <div class="report-date"><span class="date">{{ \Carbon\Carbon::parse($snapshot['date'])->format('l, d M Y') }}</span><span class="private-dot" aria-hidden="true"></span><span class="badge">@include('owner-summary.icon', ['name' => 'lock'])Private report</span></div>
  </header>
  @include('owner-summary.cards')
  <footer class="footer">
    <span>Saved {{ \Carbon\Carbon::parse($snapshot['generated_at'])->timezone('Asia/Colombo')->format('d M Y · h:i A') }} · Sri Lanka</span>
    <span>Read-only access · Session locks after 30 minutes</span>
    <a href="#report-top">Back to top ↑</a>
  </footer>
</main>
<script>
(() => {
  const expires = Number(document.getElementById('report-top').dataset.sessionExpires) * 1000;
  if (!expires) return;
  const check = () => {
    if (Date.now() >= expires) {
      document.body.replaceChildren();
      window.location.reload();
    }
  };
  window.setTimeout(check, Math.max(0,expires - Date.now()));
  window.addEventListener('pageshow',check);
  document.addEventListener('visibilitychange',() => { if(!document.hidden) check(); });
})();
</script>
</body>
</html>
