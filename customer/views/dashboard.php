<?php
include __DIR__.'/_portal_head.php';

// ---- data (all real: passed in by the route; nothing invented) --------------------------------
$cards = $cards ?? [];
$summary = $summary ?? ['counts' => ['total' => 0, 'success' => 0, 'pending' => 0, 'failed' => 0], 'wallet' => null, 'recent' => []];
$counts = $summary['counts'];
$byKey = [];
foreach ($cards as $cd) $byKey[(string)$cd['key']] = $cd;
$amt = static fn(string $k): float => (float)($byKey[$k]['amount'] ?? 0);
$todayAmt = static fn(string $k): float => (float)($byKey[$k]['today'] ?? 0);
$wallet = $summary['wallet'];
$recent = $summary['recent'];

$customerName = trim((string)($c['name'] ?? ''));          // the logged-in / selected customer, never hardcoded
$customerCode = strtoupper((string)($c['code'] ?? ''));
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$todayLabel = date('l, j F Y');

// Links: the admin view of a customer uses /admin/accounts/CODE/..., the customer's own portal uses /c/CODE/...
$isAdmin = !empty($admin_panel);
$base = $isAdmin ? (string)($custBase ?? '/admin/accounts/'.$customerCode) : '/c/'.$customerCode;
$payUrl = $isAdmin ? url('/p/'.$customerCode) : url('/c/'.$customerCode.'/qr');
$payLabel = $isAdmin ? 'Open payment page' : 'Make a payment';
$statementUrl = url($base.'/statement');
$actions = $isAdmin
    ? [['Payments & statement', $statementUrl, 'card'], ['Billing', url($base.'/billing'), 'chart'], ['Wallet', url($base.'/wallet'), 'out'], [$payLabel, $payUrl, 'qr']]
    : [['Make a payment', $payUrl, 'qr'], ['View all payments', $statementUrl, 'card'], ['Reports', url('/c/'.$customerCode.'/reports'), 'chart'], ['Support', url('/c/'.$customerCode.'/tickets'), 'life']];

$statusMeta = static function (string $s): array {
    return match (strtoupper($s)) {
        'SUCCESS' => ['Paid', 'ok'],
        'PENDING' => ['Pending', 'wait'],
        'EXPIRED' => ['Expired', 'bad'],
        default => ['Failed', 'bad'],
    };
};
$statCards = [
    ['Total payments', (int)$counts['total'], $amt('total'), $todayAmt('total'), 'total'],
    ['Successful', (int)$counts['success'], $amt('success'), $todayAmt('success'), 'success'],
    ['Pending', (int)$counts['pending'], $amt('pending'), $todayAmt('pending'), 'pending'],
];
?>
<div class="yp-dash">
    <section class="yp-dash-hero yp-rise" aria-labelledby="ypDashTitle">
        <div class="yp-dash-hero-bg" aria-hidden="true"><i class="b1"></i><i class="b2"></i><i class="b3"></i></div>
        <div class="yp-dash-hero-inner">
            <div class="yp-dash-badge" aria-hidden="true">
                <svg viewBox="0 0 48 48" width="34" height="34" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="24" cy="24" r="8.5"/>
                    <path d="M24 5v5M24 38v5M5 24h5M38 24h5M10.6 10.6l3.5 3.5M33.9 33.9l3.5 3.5M37.4 10.6l-3.5 3.5M14.1 33.9l-3.5 3.5"/>
                </svg>
            </div>
            <div class="yp-dash-copy">
                <p class="yp-dash-eyebrow"><?=e($greeting)?> <span aria-hidden="true">·</span> <?=e($todayLabel)?></p>
                <h1 id="ypDashTitle">Welcome back, <span class="yp-dash-name"><?=e($customerName !== '' ? $customerName : 'there')?></span>!</h1>
                <p class="yp-dash-sub">Your payments, your control. Everything you need is right here.</p>
                <div class="yp-dash-cta">
                    <a class="yp-dash-btn yp-dash-btn-primary" href="<?=e($payUrl)?>"><?=e($payLabel)?></a>
                    <a class="yp-dash-btn yp-dash-btn-glass" href="<?=e($statementUrl)?>">View payments</a>
                </div>
            </div>
            <div class="yp-dash-id" title="Your customer ID">
                <span>Customer ID</span>
                <b class="mono"><?=e($customerCode)?></b>
            </div>
        </div>
    </section>

    <section class="yp-dash-stats yp-rise" style="--d:.08s" aria-label="Payment summary">
        <?php foreach ($statCards as [$label, $n, $sum, $today, $key]): ?>
        <article class="yp-dash-stat yp-dash-stat-<?=e($key)?>">
            <div class="yp-dash-stat-top">
                <span class="yp-dash-dot" aria-hidden="true"></span>
                <h2><?=e($label)?></h2>
            </div>
            <p class="yp-dash-stat-n"><?=e((string)$n)?> <small><?=$n === 1 ? 'payment' : 'payments'?></small></p>
            <p class="yp-dash-stat-amt">₹<?=e(Portal::money($sum, 2))?></p>
            <p class="yp-dash-stat-foot">Today: ₹<?=e(Portal::money($today, 2))?></p>
        </article>
        <?php endforeach; ?>
        <article class="yp-dash-stat yp-dash-stat-wallet">
            <div class="yp-dash-stat-top">
                <span class="yp-dash-dot" aria-hidden="true"></span>
                <h2>Wallet balance</h2>
            </div>
            <p class="yp-dash-stat-n">Available</p>
            <p class="yp-dash-stat-amt">₹<?=e(Portal::money((float)($wallet ?? 0), 2))?></p>
            <p class="yp-dash-stat-foot"><?=$wallet === null ? 'No wallet activity yet' : 'Updated automatically'?></p>
        </article>
    </section>

    <div class="yp-dash-grid yp-rise" style="--d:.16s">
        <section class="yp-dash-card" aria-labelledby="ypRecentTitle">
            <div class="yp-dash-card-head">
                <h2 id="ypRecentTitle">Recent payments</h2>
                <?php if ($recent): ?><a href="<?=e($statementUrl)?>">View all</a><?php endif; ?>
            </div>
            <?php if ($recent): ?>
            <ul class="yp-dash-list">
                <?php foreach ($recent as $row):
                    [$sLabel, $sClass] = $statusMeta((string)$row['status']);
                    $shown = (string)($row['status'] === 'SUCCESS' && $row['confirmed_amount'] !== null ? $row['confirmed_amount'] : $row['requested_amount']);
                ?>
                <li>
                    <a class="yp-dash-row" href="<?=e(url('/p/'.$customerCode.'/result/'.$row['reference']))?>">
                        <span class="yp-dash-row-main">
                            <b>₹<?=e(Portal::money((float)$shown, 2))?></b>
                            <small class="mono"><?=e((string)$row['reference'])?></small>
                        </span>
                        <span class="yp-dash-row-side">
                            <span class="yp-dash-pill yp-dash-pill-<?=e($sClass)?>"><?=e($sLabel)?></span>
                            <small><?=e(BankSmsService::formatLocal((string)$row['created_at']))?></small>
                        </span>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <div class="yp-dash-empty">
                <div class="yp-dash-empty-art" aria-hidden="true">
                    <svg viewBox="0 0 64 64" width="56" height="56" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="8" y="14" width="48" height="36" rx="7"/><path d="M8 26h48"/><path d="M18 40h12"/><circle cx="46" cy="40" r="3.5"/>
                    </svg>
                </div>
                <h3>No payments yet</h3>
                <p>When a payment is made through your QR or payment link, it will appear here with its status and receipt.</p>
                <a class="yp-dash-btn yp-dash-btn-primary" href="<?=e($payUrl)?>"><?=e($isAdmin ? 'Open the payment page' : 'Start your first payment')?></a>
            </div>
            <?php endif; ?>
        </section>

        <aside class="yp-dash-card" aria-labelledby="ypActionsTitle">
            <div class="yp-dash-card-head"><h2 id="ypActionsTitle">Quick actions</h2></div>
            <ul class="yp-dash-actions">
                <?php foreach ($actions as [$label, $href, $icon]): ?>
                <li><a href="<?=e($href)?>"><span class="yp-dash-act-ico"><?=yp_icon($icon)?></span><span><?=e($label)?></span><svg class="yp-dash-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a></li>
                <?php endforeach; ?>
            </ul>
        </aside>
    </div>
</div>

<style>
/* Premium welcome dashboard. Scoped to .yp-dash; reuses the portal's colour tokens (--ink, --muted, --line). */
.yp-dash{--navy-1:#14141a;--navy-2:#26262e;--orange:#FFA500;--red:#F0442E;--ok:#16a34a;--wait:#d97706;--bad:#dc2626;
  display:flex;flex-direction:column;gap:22px;width:100%;min-width:0;max-width:1240px}
.yp-dash *{box-sizing:border-box}
:where(.yp-dash) :is(h1,h2,h3,p){margin:0}
.yp-dash a{color:inherit}
.yp-dash a:focus-visible{outline:3px solid rgba(240,68,46,.55);outline-offset:2px;border-radius:10px}

/* hero */
.yp-dash-hero{position:relative;overflow:hidden;border-radius:24px;color:#fff;border:1px solid rgba(255,255,255,.08);
  background:linear-gradient(135deg,var(--navy-1) 0%,var(--navy-2) 58%,#3a2a28 100%);
  box-shadow:0 22px 48px -18px rgba(20,20,26,.55),0 2px 0 rgba(255,255,255,.04) inset}
.yp-dash-hero-bg{position:absolute;inset:0;pointer-events:none}
.yp-dash-hero-bg i{position:absolute;border-radius:50%;filter:blur(2px)}
.yp-dash-hero-bg .b1{width:420px;height:420px;right:-120px;top:-190px;background:radial-gradient(circle at 35% 35%,rgba(255,165,0,.55),rgba(240,68,46,.28) 55%,transparent 72%)}
.yp-dash-hero-bg .b2{width:300px;height:300px;right:150px;bottom:-190px;background:radial-gradient(circle,rgba(240,68,46,.32),transparent 68%)}
.yp-dash-hero-bg .b3{width:220px;height:220px;left:-90px;bottom:-110px;border:1px solid rgba(255,255,255,.10);background:radial-gradient(circle,rgba(255,255,255,.06),transparent 70%)}
.yp-dash-hero-inner{position:relative;display:flex;align-items:center;gap:22px;padding:34px 36px}
.yp-dash-badge{flex:0 0 68px;width:68px;height:68px;border-radius:20px;display:grid;place-items:center;
  background:linear-gradient(135deg,var(--red),var(--orange));box-shadow:0 12px 26px -8px rgba(240,68,46,.65),0 0 0 6px rgba(255,255,255,.06)}
.yp-dash-badge svg{animation:ypSpin 24s linear infinite}
.yp-dash-copy{min-width:0;flex:1}
.yp-dash-eyebrow{font-size:.82rem;letter-spacing:.06em;text-transform:uppercase;color:rgba(255,255,255,.72);font-weight:650}
.yp-dash-hero h1{margin-top:6px;font-size:clamp(1.55rem,2.6vw,2.35rem);line-height:1.15;letter-spacing:-.025em;font-weight:800;overflow-wrap:anywhere}
.yp-dash-name{background:linear-gradient(90deg,#ffd9a0,var(--orange) 55%,#ff8a70);-webkit-background-clip:text;background-clip:text;color:transparent}
.yp-dash-sub{margin-top:8px;color:rgba(255,255,255,.80);font-size:clamp(.95rem,1.3vw,1.08rem);max-width:60ch}
.yp-dash-cta{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
.yp-dash-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;font-weight:700;font-size:.95rem;text-decoration:none;
  transition:transform .15s ease,box-shadow .15s ease,background .15s ease,filter .15s ease;border:1px solid transparent}
.yp-dash-btn-primary{color:#fff!important;background:linear-gradient(90deg,var(--red),var(--orange));box-shadow:0 10px 22px -8px rgba(240,68,46,.7)}
.yp-dash-btn-primary:hover{transform:translateY(-1px);filter:brightness(1.05);box-shadow:0 14px 26px -8px rgba(240,68,46,.75)}
.yp-dash-btn-glass{color:#fff!important;background:rgba(255,255,255,.10);border-color:rgba(255,255,255,.22);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.yp-dash-btn-glass:hover{background:rgba(255,255,255,.18);transform:translateY(-1px)}
.yp-dash-id{align-self:flex-start;display:flex;flex-direction:column;gap:2px;padding:10px 14px;border-radius:14px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.yp-dash-id span{font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.65)}
.yp-dash-id b{font-size:.95rem;color:#fff}

/* summary cards */
.yp-dash-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
.yp-dash-stat{position:relative;overflow:hidden;background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px 18px 16px;box-shadow:var(--shadow);
  transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
.yp-dash-stat::before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--accent,var(--red))}
.yp-dash-stat:hover{transform:translateY(-3px);box-shadow:0 18px 34px -14px rgba(23,23,25,.22);border-color:#e0e0e6}
.yp-dash-stat-total{--accent:linear-gradient(180deg,var(--red),var(--orange))}
.yp-dash-stat-success{--accent:var(--ok)}
.yp-dash-stat-pending{--accent:var(--orange)}
.yp-dash-stat-wallet{--accent:var(--navy-2)}
.yp-dash-stat-top{display:flex;align-items:center;gap:8px}
.yp-dash-dot{width:9px;height:9px;border-radius:50%;background:var(--accent,var(--red))}
.yp-dash-stat h2{font-size:.9rem;font-weight:650;color:var(--muted)}
.yp-dash-stat-n{margin-top:10px;font-size:1.55rem;font-weight:800;letter-spacing:-.02em}
.yp-dash-stat-n small{font-size:.8rem;font-weight:600;color:var(--muted);letter-spacing:0}
.yp-dash-stat-amt{margin-top:2px;font-size:1.05rem;font-weight:700;color:var(--ink);overflow-wrap:anywhere}
.yp-dash-stat-foot{margin-top:10px;padding-top:10px;border-top:1px dashed var(--line);font-size:.82rem;color:var(--muted)}

/* lower grid */
.yp-dash-grid{display:grid;grid-template-columns:minmax(0,1.9fr) minmax(0,1fr);gap:16px;align-items:start}
.yp-dash-card{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow);padding:20px;min-width:0}
.yp-dash-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}
.yp-dash-card-head h2{font-size:1.05rem;font-weight:750;letter-spacing:-.01em}
.yp-dash-card-head a{font-size:.88rem;font-weight:650;color:var(--red);text-decoration:none}
.yp-dash-card-head a:hover{text-decoration:underline}
.yp-dash-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
.yp-dash-list li+li{border-top:1px solid var(--line)}
.yp-dash-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px 8px;margin:0 -8px;border-radius:12px;text-decoration:none;transition:background .15s ease}
.yp-dash-row:hover{background:#faf7f6}
.yp-dash-row-main,.yp-dash-row-side{display:flex;flex-direction:column;gap:3px;min-width:0}
.yp-dash-row-side{align-items:flex-end;flex:0 0 auto}
.yp-dash-row-main b{font-size:1.02rem}
.yp-dash-row small{font-size:.78rem;color:var(--muted);overflow-wrap:anywhere}
.yp-dash-pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.74rem;font-weight:750}
.yp-dash-pill-ok{background:#e8f8ee;color:#15803d}
.yp-dash-pill-wait{background:#fff4dc;color:#a15c07}
.yp-dash-pill-bad{background:#fdecec;color:#b91c1c}
.yp-dash-empty{display:flex;flex-direction:column;align-items:center;text-align:center;padding:26px 10px 14px;gap:8px}
.yp-dash-empty-art{width:92px;height:92px;border-radius:26px;display:grid;place-items:center;color:var(--red);background:linear-gradient(135deg,#fff1ec,#fff7e8);border:1px solid #ffe1d6}
.yp-dash-empty h3{font-size:1.1rem;margin-top:6px}
.yp-dash-empty p{color:var(--muted);max-width:44ch;line-height:1.5;margin-bottom:8px}
.yp-dash-actions{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.yp-dash-actions a{display:flex;align-items:center;gap:12px;padding:11px 12px;border:1px solid var(--line);border-radius:14px;text-decoration:none;font-weight:650;color:var(--ink);background:#fff;
  transition:border-color .15s ease,background .15s ease,transform .15s ease}
.yp-dash-actions a:hover{border-color:#f3b5a9;background:#fffaf8;transform:translateX(2px)}
.yp-dash-act-ico{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:linear-gradient(135deg,#fff1ec,#fff7e8);color:var(--red);flex:0 0 36px}
.yp-dash-act-ico .yp-ico{width:19px;height:19px;flex:0 0 19px}
.yp-dash-actions a>span:nth-child(2){flex:1;min-width:0}
.yp-dash-chev{width:16px;height:16px;fill:none;stroke:var(--muted);stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;flex:0 0 16px}

/* entrance + motion */
.yp-rise{animation:ypRise .6s cubic-bezier(.2,.7,.2,1) both;animation-delay:var(--d,0s)}
@keyframes ypRise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
@keyframes ypSpin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){
  .yp-rise,.yp-dash-badge svg{animation:none!important}
  .yp-dash *{transition:none!important}
}

/* responsive */
@media (max-width:1100px){.yp-dash-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:900px){.yp-dash-grid{grid-template-columns:1fr}}
@media (max-width:640px){
  .yp-dash{gap:16px}
  .yp-dash-hero{border-radius:20px}
  .yp-dash-hero-inner{flex-direction:column;align-items:flex-start;gap:16px;padding:24px 20px}
  .yp-dash-id{align-self:stretch;flex-direction:row;align-items:center;justify-content:space-between}
  .yp-dash-cta{width:100%}
  .yp-dash-cta .yp-dash-btn{flex:1 1 0;padding:0 12px}
  .yp-dash-stats{gap:12px}
  .yp-dash-stat{padding:14px 14px 12px}
  .yp-dash-stat-n{font-size:1.3rem}
  .yp-dash-card{padding:16px}
}
@media (max-width:380px){.yp-dash-stats{grid-template-columns:1fr}}
</style>
<?php include __DIR__.'/_portal_foot.php'; ?>
