<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Private owner summary</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:24px;background:#eef4f3;font:15px/1.5 system-ui,-apple-system,sans-serif;color:#122c36}.panel{width:100%;max-width:400px;background:#fff;border:1px solid #dce5e8;border-radius:24px;padding:34px 25px;box-shadow:0 15px 50px #183d3410;text-align:center}.brand{font-size:11px;font-weight:800;letter-spacing:.17em;color:#087f73;text-transform:uppercase}.icon{margin:24px auto 16px;background:#e6f4ef;color:#087f73;width:64px;height:64px;border-radius:20px;display:grid;place-items:center}h1{font-size:26px;letter-spacing:-.04em;margin:0 0 8px}p{color:#62747c;font-size:14px;margin:0}label{display:block;text-align:left;margin:25px 0 9px;font-size:12px;font-weight:700}input{width:100%;height:68px;border:2px solid #dce5e8;border-radius:14px;font:32px system-ui;text-align:center;letter-spacing:.6em;padding-left:.6em;color:#122c36;background:#f9fbfb}input:focus{outline:none;border-color:#087f73;box-shadow:0 0 0 4px #087f7318}input:disabled{opacity:.6}#status{min-height:44px;margin-top:14px;font-size:13px}.error{color:#b42318}footer{margin-top:22px;color:#849298;font-size:11px}
</style></head><body><main class="panel">
<div class="brand">Fasmir Motors</div>
<div class="icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 14v3"/></svg></div>
<h1>For the owner's eyes</h1><p>Enter your four-digit PIN to open<br>the daily summary.</p>
<form id="pin-form"><label for="pin">Owner PIN</label><input id="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" aria-describedby="status" autofocus><div id="status" role="status" aria-live="polite">The report opens after the fourth digit.</div><noscript>JavaScript is required to open this report automatically.</noscript></form>
<footer>Private report · PIN-protected access</footer>
<script>
const pin = document.getElementById('pin');
const status = document.getElementById('status');
let busy = false;
async function unlock() {
  if(busy || !/^\d{4}$/.test(pin.value)) return;
  busy = true; pin.disabled = true; status.className = ''; status.textContent = 'Opening your summary…';
  try {
    const response = await fetch(@json(route('owner-summary.unlock', $token)), {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({pin:pin.value})});
    const data = await response.json();
    if(response.ok && data.success){ window.location.reload(); return; }
    status.className = 'error'; status.textContent = data.message || 'Unable to open the report. Try again.';
  } catch(error) { status.className = 'error'; status.textContent = 'Connection problem. Please try again.'; }
  pin.value=''; pin.disabled=false; busy=false; pin.focus();
}
pin.addEventListener('input', () => {pin.value = pin.value.replace(/\D/g, '').slice(0,4); unlock();});
document.getElementById('pin-form').addEventListener('submit', event => {event.preventDefault();unlock();});
</script></main></body></html>
