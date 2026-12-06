<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#0b2447"><meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Private owner summary</title>
  <style>
    *{box-sizing:border-box}body{margin:0;min-height:100svh;display:grid;place-items:center;padding:24px max(20px,env(safe-area-inset-right)) max(24px,env(safe-area-inset-bottom)) max(20px,env(safe-area-inset-left));background:#f3f6fa;font:14px/1.5 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#142b49;-webkit-font-smoothing:antialiased}
    .panel{width:100%;max-width:410px;background:#fff;border:1px solid #e0e7f0;border-radius:24px;overflow:hidden;box-shadow:0 18px 60px #0b244710}.panel-top{display:flex;align-items:center;gap:10px;padding:22px 24px;background:#0b2447;color:white}.mark{display:grid;place-items:center;background:#ed142b;width:34px;height:34px;border-radius:9px;font-size:12px;font-weight:850;letter-spacing:-.06em}.brand{font-size:12px;font-weight:750;letter-spacing:.025em}.caption{color:#b6c7de;font-size:9px;letter-spacing:.1em;text-transform:uppercase;margin-top:2px}.content{padding:28px 28px 24px;text-align:center}.icon{margin:0 auto 18px;background:#edf2f9;color:#183b66;width:56px;height:56px;border-radius:17px;display:grid;place-items:center}.icon svg{width:26px;height:26px}h1{font-size:27px;line-height:1.2;letter-spacing:-.045em;margin:0 0 10px;font-weight:760}p{color:#63738a;font-size:13px;margin:0;line-height:1.65}label{display:flex;justify-content:space-between;align-items:center;text-align:left;margin:26px 0 9px;font-size:11px;font-weight:700}label span{color:#7b8799;font-weight:500;font-size:10px}input{width:100%;height:68px;border:1.5px solid #cdd8e6;border-radius:13px;font:30px system-ui;text-align:center;letter-spacing:.62em;padding-left:.62em;color:#0b2447;background:#f8fafd;transition:border-color .15s,box-shadow .15s}input:focus{outline:none;border-color:#315c9b;box-shadow:0 0 0 4px #315c9b10}input[aria-invalid="true"]{border-color:#bb3044;background:#fff8f8}input:disabled{opacity:.6}.progress{display:flex;justify-content:center;gap:7px;margin-top:13px}.progress span{height:4px;width:24px;border-radius:8px;background:#e6ebf2;transition:background .15s}.progress span.filled{background:#183b66}#status{min-height:39px;margin-top:18px;font-size:11px;color:#63738a}.error{color:#b42338!important}footer{border-top:1px solid #edf1f6;background:#fafbfd;padding:15px 20px;text-align:center;color:#748299;font-size:10px}.private{display:inline-flex;align-items:center;gap:6px}.private::before{content:'';display:block;width:5px;height:5px;background:#25835b;border-radius:50%}#refresh{background:#edf2f9;border:1px solid #d7e0ed;border-radius:9px;color:#0b2447;padding:10px 15px;font:inherit;font-size:12px;font-weight:650;min-height:44px;cursor:pointer}#refresh[hidden]{display:none}@media(max-width:350px){.content{padding:24px 20px}.panel-top{padding:20px}h1{font-size:24px}}@media(prefers-reduced-motion:reduce){*{transition:none!important}}
  </style>
</head>
<body>
<main class="panel">
  <header class="panel-top"><span class="mark" aria-hidden="true">FM</span><div><div class="brand">Fasmir Motors</div><div class="caption">Owner's daily briefing</div></div></header>
  <div class="content">
    <div class="icon">@include('owner-summary.icon', ['name' => 'lock'])</div>
    <h1>Your private daily summary</h1><p>Everything from the workshop,<br>ready when you are.</p>
    <form id="pin-form">
      <label for="pin">Owner PIN <span>4 digits</span></label>
      <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="off" aria-describedby="status" autofocus>
      <div class="progress" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
      <div id="status" role="status" aria-live="polite">Your report opens automatically<br>after the fourth digit.</div>
      <button type="button" id="refresh" hidden>Refresh secure session</button>
      <noscript>JavaScript is required to open this report automatically.</noscript>
    </form>
  </div>
  <footer><span class="private">PIN-protected · Read-only owner access</span></footer>
</main>
<script>
(() => {
  const pin = document.getElementById('pin');
  const status = document.getElementById('status');
  const refresh = document.getElementById('refresh');
  const progress = [...document.querySelectorAll('.progress span')];
  let busy = false;
  const updateProgress = () => progress.forEach((bar,index) => bar.classList.toggle('filled',index < pin.value.length));
  async function unlock() {
    if(busy || !/^\d{4}$/.test(pin.value)) return;
    busy = true; pin.disabled = true; pin.removeAttribute('aria-invalid'); status.className = ''; status.textContent = 'Opening your summary…';
    try {
      const response = await fetch(@json(route('owner-summary.unlock', $token)), {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({pin:pin.value})});
      if(response.status === 419) {
        status.className = 'error'; status.textContent = 'Your secure session expired. Refresh the page and try again.';
        refresh.hidden = false; pin.value = ''; updateProgress(); return;
      }
      const data = await response.json();
      if(response.ok && data.success){ window.location.reload(); return; }
      status.className = 'error'; status.textContent = data.message || 'Unable to open the report. Try again.';
      pin.setAttribute('aria-invalid','true');
    } catch(error) { status.className = 'error'; status.textContent = 'Connection problem. Please try again.'; }
    pin.value=''; updateProgress(); pin.disabled=false; busy=false; pin.focus();
  }
  pin.addEventListener('input', () => {pin.value = pin.value.replace(/\D/g, '').slice(0,4);pin.removeAttribute('aria-invalid');if(!busy){status.className='';status.textContent='Your report opens automatically after the fourth digit.';}updateProgress();unlock();});
  document.getElementById('pin-form').addEventListener('submit', event => {event.preventDefault();unlock();});
  refresh.addEventListener('click', () => window.location.reload());
})();
</script>
</body>
</html>
