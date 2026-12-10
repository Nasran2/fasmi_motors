<style>
.os {
  --ink:#142b49; --navy:#0b2447; --brand:#ed142b; --muted:#63738a; --line:#e2e8f0;
  color:var(--ink); font:14px/1.5 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
  max-width:1000px; margin:0 auto; -webkit-font-smoothing:antialiased;
}
.os *, .os *::before, .os *::after { box-sizing:border-box; }
.os h1,.os h2,.os p { margin:0; }
.os svg { display:block; width:20px; height:20px; flex-shrink:0; }
.os h1 { font-size:clamp(26px,5vw,36px); font-weight:780; line-height:1.15; letter-spacing:-.045em; }
.os .eyebrow { font-size:10px; letter-spacing:.15em; font-weight:750; text-transform:uppercase; color:var(--brand); }
.os .muted { color:var(--muted); font-size:13px; }
.os .hero { padding:24px; background:#fff; border:1px solid var(--line); border-radius:20px; margin-bottom:18px; }
.os .hero-top { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:24px; }
.os .badge { display:inline-flex; align-items:center; gap:6px; font-size:11px; font-weight:650; background:#edf3fb; color:var(--navy); padding:6px 10px; border-radius:24px; }
.os .badge svg { width:12px; height:12px; }
.os .report-hero { position:relative; overflow:hidden; color:white; background:linear-gradient(115deg,#0b2447 0%,#183b66 100%); border:0; padding:26px; margin-bottom:22px; box-shadow:0 12px 28px #0b244714; }
.os .report-hero::after { content:''; position:absolute; width:180px; height:180px; border:1px solid #ffffff0c; border-radius:50%; right:-60px; bottom:-95px; pointer-events:none; box-shadow:0 0 0 28px #ffffff03,0 0 0 56px #ffffff03; }
.os .identity { display:flex; align-items:center; gap:10px; }
.os .brand-mark { display:grid; place-items:center; width:36px; height:36px; border-radius:10px; background:var(--brand); color:white; font-size:12px; font-weight:850; letter-spacing:-.06em; flex-shrink:0; box-shadow:0 4px 12px #0001; }
.os .brand-name { display:block; font-size:12px; letter-spacing:.025em; font-weight:750; }
.os .brand-caption { display:block; white-space:nowrap; font-size:9px; letter-spacing:.11em; text-transform:uppercase; color:#b6c7de; margin-top:1px; }
.os .report-hero .eyebrow { color:#ffb3bc; margin-bottom:7px; }
.os .report-date { margin-top:12px; display:flex; flex-wrap:wrap; align-items:center; gap:8px; color:#d3deed; font-size:12px; }
.os .report-date .date { font-weight:600; color:#fff; }
.os .private-dot { width:4px; height:4px; background:#8b9db8; border-radius:50%; }
.os .report-hero .badge { background:#ffffff0f; border:1px solid #ffffff16; color:#dce7f7; font-size:10px; padding:5px 8px; }
.os .lock { display:inline-flex; white-space:nowrap; align-items:center; justify-content:center; gap:7px; font:inherit; font-size:11px; font-weight:650; background:#ffffff0c; border:1px solid #ffffff26; border-radius:10px; padding:0 12px; color:white; cursor:pointer; min-height:44px; }
.os .lock svg { width:14px; height:14px; }
.os .lock:hover { background:#ffffff1b; }
.os .overview-heading { display:flex; align-items:end; justify-content:space-between; gap:12px; margin:0 2px 12px; }
.os .overview-heading h2 { font-size:15px; font-weight:750; letter-spacing:-.02em; }
.os .overview-heading p { font-size:11px; color:var(--muted); }
.os .cards { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); align-items:start; gap:12px; }
.os .card { --tone:#285eae; --tint:#edf4ff; background:white; border:1px solid var(--line); border-radius:17px; overflow:hidden; min-width:0; box-shadow:0 2px 3px #0b244702; }
.os .card[data-section="parts_sales"],.os .card[data-section="extra_income"],.os .card[data-section="advances"] { --tone:#14734c; --tint:#eaf6ef; }
.os .card[data-section="waiting"],.os .card[data-section="unfinished"] { --tone:#985b08; --tint:#fff5e4; }
.os .card[data-section="expenses"],.os .card[data-section="low_stock"] { --tone:#bb3044; --tint:#fff0f2; }
.os .card[data-section="staff_advances"] { --tone:#7152a3; --tint:#f3effa; }
.os .card[data-section="job_payments"] { --tone:var(--navy); --tint:#edf2f9; border-color:#cbd8e9; }
.os .card.wide { grid-column:1/-1; }
.os .card[open]:not(.wide) { grid-column:span 2; }
.os .card>summary { display:block; list-style:none; cursor:pointer; padding:18px; position:relative; -webkit-tap-highlight-color:transparent; }
.os summary::-webkit-details-marker { display:none; }
.os .metric-top { display:flex; align-items:start; gap:9px; }
.os .metric-icon { display:grid; place-items:center; flex-shrink:0; width:30px; height:30px; color:var(--tone); background:var(--tint); border-radius:9px; }
.os .metric-icon svg { width:17px; height:17px; }
.os .label { display:block; flex:1; min-width:0; font-size:12px; font-weight:650; line-height:1.4; padding-top:1px; min-height:34px; overflow-wrap:break-word; }
.os .chevron { position:absolute; right:14px; bottom:16px; width:22px; height:22px; display:grid; place-items:center; border-radius:50%; background:#f1f5f9; color:#718198; }
.os .chevron svg { width:12px; height:12px; transition:transform .18s ease; }
.os .card[open]>summary .chevron svg { transform:rotate(180deg); }
.os .value { display:flex; align-items:baseline; flex-wrap:wrap; column-gap:5px; font-size:clamp(21px,4.8vw,29px); font-weight:760; line-height:1.2; letter-spacing:-.045em; font-variant-numeric:tabular-nums; overflow-wrap:anywhere; margin:15px 0 12px; }
.os .currency { font-size:10px; color:var(--muted); letter-spacing:0; font-weight:600; }
.os .number { min-width:0; overflow-wrap:anywhere; }
.os .metric-footer { display:flex; align-items:center; min-height:22px; padding-right:24px; gap:7px; }
.os .hint { font-size:10px; color:var(--muted); }
.os .record-count { display:inline-flex; align-items:center; white-space:nowrap; font-size:9px; color:var(--tone); background:var(--tint); padding:3px 7px; border-radius:20px; font-weight:700; }
.os .card[data-section="job_payments"]>summary { padding:20px; background:linear-gradient(120deg,#f8fafd,#fff); }
.os .card[data-section="job_payments"] .label { padding-top:5px; font-size:13px; }
.os .card[data-section="job_payments"] .value { font-size:clamp(30px,6.8vw,40px); margin:16px 0; color:var(--navy); }
.os .card[data-section="job_payments"] .currency { font-size:12px; }
.os .allocation { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin:0 0 15px; }
.os .account-share { padding:11px 12px; background:#fff; border:1px solid #e1e8f1; border-radius:11px; min-width:0; }
.os .account-label { display:flex; align-items:center; gap:6px; color:var(--muted); font-size:10px; margin-bottom:4px; }
.os .account-label::before { content:''; width:5px; height:5px; flex-shrink:0; border-radius:50%; background:#315c9b; }
.os .account-share.spare_parts .account-label::before { background:#23956a; }
.os .account-share.bank .account-label::before { background:#7757a7; }
.os .account-share.washing .account-label::before { background:#c58a19; }
.os .account-share strong { display:block; font-size:clamp(13px,3.2vw,17px); line-height:1.4; font-weight:750; font-variant-numeric:tabular-nums; letter-spacing:-.025em; overflow-wrap:anywhere; }
.os .account-share strong small { font-size:9px; font-weight:500; color:var(--muted); margin-right:2px; letter-spacing:0; }
.os .account-finals { margin-top:18px; }
.os .account-finals strong { font-size:clamp(20px,4vw,28px); }
.os .account-collection-heading { display:block; margin:18px 0 10px; font-size:12px; font-weight:750; color:var(--navy); }
.os .account-collections { margin-bottom:8px; }
.os .account-collections .account-share { background:#f0f8f4; border-color:#c9e4d5; }
.os .account-collections strong { font-size:clamp(24px,5vw,34px); color:#146342; }
.os .account-collection-source { display:flex; justify-content:space-between; gap:10px; margin-top:8px; font-size:11px; color:var(--muted); }
.os .account-collection-source b { color:var(--navy); white-space:nowrap; font-variant-numeric:tabular-nums; }
.os .account-collection-note { display:block; font-size:11px; line-height:1.6; color:var(--muted); }
.os .account-collection-heading + .account-finals { margin-top:0; }
@media(max-width:600px){.os .account-collections{grid-template-columns:minmax(0,1fr)}}
.os .account-ledgers { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:20px; padding-top:20px; padding-bottom:20px; }
.os .account-ledger { min-width:0; }
.os .account-ledger h3 { margin:0 0 12px; font-size:15px; color:var(--navy); }
.os .account-ledger dl { margin:0; }
.os .account-line { display:flex; justify-content:space-between; gap:14px; border-bottom:1px solid var(--line); padding:10px 0; font-size:12px; }
.os .account-line dt { color:var(--muted); }
.os .account-line dd { margin:0; flex-shrink:0; font-variant-numeric:tabular-nums; font-weight:650; }
.os .account-total { background:#f0f7f3; font-weight:750; padding:12px 8px; border-radius:6px; }
.os .account-total dt { color:var(--navy); }
.os .account-balance-note { grid-column:1/-1; margin:0; color:var(--muted); font-size:11px; line-height:1.7; padding:12px; }
@media(max-width:600px){.os .account-ledgers{grid-template-columns:minmax(0,1fr)}.os .account-line{font-size:11px;gap:8px}.os .account-finals{grid-template-columns:minmax(0,1fr)}}
.os .detail-list { border-top:1px solid var(--line); padding:0 18px; background:#fff; }
.os .list-heading { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:5px; padding:14px 0 4px; }
.os .list-heading strong { font-size:11px; font-weight:700; }
.os .list-heading span { font-size:10px; color:var(--muted); }
.os .row { padding:13px 0; border-bottom:1px solid #edf1f6; overflow-wrap:anywhere; }
.os .row:last-child { border-bottom:0; }
.os .row-title { font-weight:650; font-size:12px; display:flex; flex-wrap:wrap; justify-content:space-between; gap:4px 12px; align-items:start; }
.os .row-title>span:first-child { flex:1; min-width:0; }
.os .row-title .amount { font-size:12px; font-weight:750; font-variant-numeric:tabular-nums; color:var(--ink); max-width:100%; overflow-wrap:anywhere; }
.os .row small { display:block; color:var(--muted); font-size:11px; margin-top:5px; line-height:1.6; }
.os .stock-level { display:inline-flex; align-items:center; gap:6px; color:#985b08; background:#fff6e7; font-size:10px; font-weight:650; border-radius:7px; padding:3px 7px; }
.os .stock-level.zero { color:#bb3044; background:#fff0f2; }
.os .empty { padding:22px 0; color:var(--muted); font-size:12px; }
.os .list-actions { display:flex; flex-wrap:wrap; gap:8px; padding:10px 0 16px; }
.os .more,.os .less { font:inherit; font-size:11px; border:1px solid #d8e2ef; background:#f2f6fc; color:var(--navy); border-radius:10px; padding:10px 12px; flex:1; font-weight:700; cursor:pointer; min-height:44px; }
.os .less { background:white; color:var(--muted); flex:0 0 auto; }
.os .more:hover { background:#e8eff9; }
.os .report-help { background:#fff; border:1px solid var(--line); border-radius:14px; margin:16px 0 0; }
.os .report-help summary { cursor:pointer; display:flex; justify-content:space-between; gap:10px; padding:15px 17px; font-size:11px; font-weight:650; list-style:none; }
.os .report-help summary>span:last-child { color:var(--muted); }
.os .report-help .help-content { padding:0 17px 16px; color:var(--muted); font-size:11px; line-height:1.7; }
.os .report-help p+p { margin-top:8px; }
.os .note { background:#edf2f9; border-radius:12px; padding:13px 16px; font-size:12px; color:#4c627e; margin:16px 0; }
.os .footer { display:flex; flex-direction:column; align-items:center; gap:7px; padding:22px 10px; text-align:center; color:var(--muted); font-size:10px; }
.os .footer a { color:var(--navy); font-size:11px; font-weight:650; text-decoration:none; padding:10px; min-height:44px; display:inline-flex; align-items:center; }
.os :is(summary,button,a,input):focus-visible { outline:3px solid #658bc3; outline-offset:3px; }
.os [hidden] { display:none!important; }
@media (hover:hover) { .os .card>summary:hover { background-color:#f9fbfe; } }
@media (min-width:900px) { .os .cards { grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; } .os .card.wide { grid-column:span 4; } .os .card[data-section="job_payments"] .allocation { grid-template-columns:repeat(var(--account-count,2),minmax(0,1fr)); } .os .card[open]:not(.wide) { grid-column:span 2; } }
@media (max-width:480px) { .os .hero { padding:20px; } .os .report-hero { padding:22px 20px; border-radius:18px; } .os .cards { gap:10px; } .os .card>summary { padding:15px 13px; } .os .metric-top { gap:7px; } .os .metric-icon { width:27px; height:27px; border-radius:8px; } .os .metric-icon svg { width:15px; height:15px; } .os .label { font-size:11px; min-height:32px; } .os .card[open] { grid-column:1/-1; } .os .card[data-section="job_payments"]>summary { padding:18px 16px; } .os .detail-list { padding:0 15px; } .os .metric-footer { gap:5px; } .os .record-count { font-size:8px; padding:3px 5px; } .os .hint { font-size:9px; } .os .overview-heading p { font-size:10px; } }
@media (max-width:350px) { .os .lock { width:40px; padding:0; } .os .lock span { display:none; } .os .private-dot { display:none; } .os .metric-top { flex-direction:column; gap:7px; } .os .card[data-section="job_payments"] .metric-top { flex-direction:row; } .os .value { font-size:20px; } .os .metric-footer { flex-wrap:wrap; gap:3px; } }
@media (prefers-reduced-motion:reduce) { .os *, .os *::before,.os *::after { scroll-behavior:auto!important; transition:none!important; } }
</style>
