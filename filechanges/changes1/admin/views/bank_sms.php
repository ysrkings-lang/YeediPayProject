<?php include __DIR__.'/_head.php'; ?>
<div class="card">
    <h1>Bank credit SMS</h1>
    <p class="muted">The Android relay or the Skyline/Ejoin GSM gateway sends bank UPI CREDIT SMS to this site. SUCCESS requires the registered receiving bank/account last-4, the exact amount, a valid unique bank UTR/RRN, and one unambiguous pending payment assigned to that GSM/SMS route. Ambiguous matches remain under review; no manual success route is available.</p>
    <p class="muted">Android relay endpoint: <span class="mono">https://customer.yeedipay.in/api/bank-relay/webhook_bank_sms.php</span><br>GSM gateway endpoint: <span class="mono">https://customer.yeedipay.in/api/gsm/ejoin/receive</span></p>
    <p class="muted">The app sends a bank credit only to an https address. Paste that URL, the Device ID, and the secret. Enter the actual receiving account last 4 digits for each bank. Last seen stays empty until the phone reaches this server. A message whose sender is not ICICI, IndusInd, or RBL stays on the phone and is not posted.</p>
    <p class="muted"><b>Important:</b> Your ICICI receiving profile may show as a merchant code (e.g. <span class="mono">JKMERCHANT · 4270</span>) — that <em>is</em> the ICICI account for the relay. Do not add a second ICICI row with the same last 4 on the same phone. The Android app must use the exact <span class="mono">Device ID</span> from this table (character-for-character).</p>
</div>

<?php if (!empty($newDevice)): ?>
<div class="ok">
    <b>Device ID:</b> <span class="mono"><?=e($newDevice['device_id'])?></span><br>
    <b>HMAC secret (shown once):</b> <span class="mono"><?=e($newDevice['secret'])?></span>
</div>
<?php endif; ?>

<?php if (!empty($newPhonePair)): ?>
<div class="ok">
    <b>Android Dual-SIM phone:</b> <?=e($newPhonePair['phone_name'])?><br><br>
    <b>SIM1 Device ID:</b> <span class="mono"><?=e($newPhonePair['slot1']['device_id'])?></span><br>
    <b>SIM1 HMAC secret (shown once):</b> <span class="mono"><?=e($newPhonePair['slot1']['secret'])?></span><br><br>
    <b>SIM2 Device ID:</b> <span class="mono"><?=e($newPhonePair['slot2']['device_id'])?></span><br>
    <b>SIM2 HMAC secret (shown once):</b> <span class="mono"><?=e($newPhonePair['slot2']['secret'])?></span>
</div>
<?php endif; ?>

<div class="card">
    <h2>Android Dual-SIM — Create one phone / two isolated routes</h2>
    <p class="muted">Use this for the 5-phone setup. Each physical phone gets two independent logical YEEDIPAY routes (SIM1 and SIM2). The Relay app stores both secrets encrypted and chooses the correct identity from the SIM slot that received the bank CREDIT SMS.</p>
    <form method="post" action="<?=e(url('/admin/bank-sms/android-phone-pair'))?>" class="row">
        <?=csrf_field()?>
        <input name="phone_name" required maxlength="80" placeholder="PHONE-01">
        <select name="slot1_bank" required>
            <option value="">SIM1 bank</option>
            <?php foreach ($banks as $b): ?><option value="<?=e($b['code'])?>"><?=e($b['bank_name'])?></option><?php endforeach; ?>
        </select>
        <input name="slot1_last4" required pattern="\d{4}" maxlength="4" placeholder="SIM1 A/c last 4">
        <select name="slot2_bank" required>
            <option value="">SIM2 bank</option>
            <?php foreach ($banks as $b): ?><option value="<?=e($b['code'])?>"><?=e($b['bank_name'])?></option><?php endforeach; ?>
        </select>
        <input name="slot2_last4" required pattern="\d{4}" maxlength="4" placeholder="SIM2 A/c last 4">
        <button>Create Dual-SIM Pair</button>
    </form>
</div>

<div class="card">
    <h2>Register parser device</h2>
    <form method="post" action="<?=e(url('/admin/bank-sms/devices'))?>" class="row">
        <?=csrf_field()?>
        <input name="name" required maxlength="120" placeholder="Phone name">
        <select name="bank_code" required>
            <option value="">Bank</option>
            <?php foreach ($banks as $b): ?>
            <option value="<?=e($b['code'])?>"><?=e($b['bank_name'])?> (<?=e($b['code'])?>)</option>
            <?php endforeach; ?>
        </select>
        <input name="account_last4" required pattern="\d{4}" maxlength="4" placeholder="A/c last 4">
        <select name="source_type">
            <option value="LEGACY">Legacy / other</option>
            <option value="ANDROID">Android phone route</option>
            <option value="GSM">GSM gateway route</option>
        </select>
        <button>Create device</button>
    </form>
    <?php if (!$banks): ?><p class="error">Add and enable a bank before registering a parser.</p><?php endif; ?>
    <div class="table-wrap"><table style="width:100%;border-collapse:collapse;margin-top:14px">
        <tr><th align="left">Name</th><th align="left">Device ID</th><th align="left">Source</th><th align="left">Accounts</th><th align="left">Heartbeat / Last seen</th><th align="left">Health</th><th align="left">Active</th><th></th></tr>
        <?php foreach ($devices as $d): ?>
        <tr>
            <td><?=e($d['name'])?></td>
            <td class="mono"><?=e($d['device_id'])?></td>
            <td><?=e((string)($d['source_type'] ?? 'LEGACY'))?><?=!empty($d['heartbeat_required'])?' · HB':''?></td>
            <td>
                <?php foreach (($d['accounts'] ?? []) as $account): ?>
                <?php $fam = BankSmsService::relayBankFamily($db, (string)$account['bank_code']); ?>
                <div><?=e($account['bank_code'])?> · <?=e($account['account_last4'])?><?php if ($fam !== '' && $fam !== strtoupper((string)$account['bank_code'])): ?> <span class="muted">(<?=e($fam)?> SMS)</span><?php endif; ?></div>
                <?php endforeach; ?>
                <form method="post" action="<?=e(url('/admin/bank-sms/devices/'.$d['id'].'/accounts'))?>" class="row" style="margin-top:8px">
                    <?=csrf_field()?>
                    <select name="bank_code" required>
                        <option value="">Add bank</option>
                        <?php foreach ($banks as $b): ?>
                        <option value="<?=e($b['code'])?>"><?=e($b['bank_name'])?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="account_last4" required pattern="\d{4}" maxlength="4" placeholder="Last 4">
                    <button class="btn2">Add</button>
                </form>
            </td>
            <td>
                <?php if (!empty($d['heartbeat_required'])): ?>
                    HB: <?=e(BankSmsService::formatLocal((string)($d['last_heartbeat_at'] ?? '')))?>
                <?php else: ?>
                    Seen: <?=e(BankSmsService::formatLocal((string)($d['last_seen_at'] ?? '')))?>
                <?php endif; ?>
            </td>
            <?php
                $hbOk = empty($d['heartbeat_required']) || (!empty($d['last_heartbeat_at']) && (time() - (strtotime((string)$d['last_heartbeat_at'].' UTC') ?: 0)) <= PaymentRouteService::heartbeatTimeoutSeconds());
                $healthOk = (int)$d['active'] === 1 && $hbOk;
            ?>
            <td><span class="status-<?=$healthOk?'SUCCESS':'FAILED'?>"><?=$healthOk?'READY':((int)$d['active']?'OFFLINE':'OFF')?></span></td>
            <td><?=(int)$d['active']?'Yes':'No'?></td>
            <td>
                <form method="post" action="<?=e(url('/admin/bank-sms/devices/'.$d['id'].'/toggle'))?>">
                    <?=csrf_field()?>
                    <button class="btn2"><?=(int)$d['active']?'Disable':'Enable'?></button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$devices): ?><tr><td colspan="8" class="muted">No parser devices yet.</td></tr><?php endif; ?>
    </table></div>
</div>

<div class="card">
    <h2>Skyline / Ejoin GSM Port Mapping</h2>
    <p class="muted">For the 16-channel GSM box, map the receive port/slot reported by the gateway (examples: <span class="mono">1.01</span>, <span class="mono">2.01</span>, <span class="mono">1A</span>) to the logical SMS device above. The gateway can then push incoming bank CREDIT SMS directly to YEEDIPAY over HTTP POST.</p>
    <p class="muted">Direct receiver: <span class="mono">https://customer.yeedipay.in/api/gsm/ejoin/receive</span></p>
    <form method="post" action="<?=e(url('/admin/bank-sms/gsm-port'))?>" class="row">
        <?=csrf_field()?>
        <input name="gateway_port" required maxlength="32" placeholder="Gateway port e.g. 1.01">
        <select name="device_row_id" required>
            <option value="">Select SMS device</option>
            <?php foreach ($devices as $d): ?>
            <option value="<?=e((string)$d['id'])?>"><?=e($d['name'])?> · <?=e($d['device_id'])?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn2">Map Port</button>
    </form>
    <?php if (!empty($gsmMappings)): ?>
    <div class="table-wrap"><table style="width:100%;border-collapse:collapse;margin-top:12px">
        <tr><th align="left">Gateway Port</th><th align="left">SMS Device</th><th align="left">Bank</th><th align="left">Last 4</th><th align="left">Last Seen</th></tr>
        <?php foreach ($gsmMappings as $gm): ?>
        <tr><td class="mono"><?=e($gm['port_key'])?></td><td><?=e($gm['name'])?></td><td><?=e($gm['bank_code'])?></td><td><?=e($gm['account_last4'])?></td><td><?=e(BankSmsService::formatLocal((string)($gm['last_seen_at']??'')))?></td></tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Payment QR → GSM/SMS Route Mapping</h2>
    <p class="muted">Priority-1 routing keeps the customer amount unchanged. Bind every receiving QR/bank profile to the exact GSM/SMS device and receiving account last-4. When the same amount is already pending on one route, YEEDIPAY selects another enabled route automatically.</p>
    <p class="muted"><b>Enable live routing only after every route below is mapped correctly.</b> OTP messages are not used for payment success; only verified bank CREDIT SMS is processed.</p>
    <div class="table-wrap"><table style="width:100%;border-collapse:collapse">
        <tr><th align="left">QR / Bank</th><th align="left">UPI ID</th><th align="left">SMS Device</th><th align="left">A/c last 4</th><th align="left">Route</th><th></th></tr>
        <?php foreach (($routes ?? []) as $r): ?>
        <tr>
            <td><b><?=e($r['bank_name'])?></b><div class="mono"><?=e($r['code'])?></div></td>
            <td class="mono"><?=e($r['vpa'])?></td>
            <td colspan="4">
                <form method="post" action="<?=e(url('/admin/bank-sms/routes/'.$r['id']))?>" class="row">
                    <?=csrf_field()?>
                    <select name="sms_device_row_id">
                        <option value="">Select GSM/SMS device</option>
                        <?php foreach ($devices as $d): ?>
                        <option value="<?=e((string)$d['id'])?>" <?=((int)($r['sms_device_row_id']??0)===(int)$d['id'])?'selected':''?>><?=e($d['name'])?> · <?=e($d['device_id'])?><?=$d['active']?'':' (OFF)'?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="route_account_last4" pattern="\d{4}" maxlength="4" placeholder="Last 4" value="<?=e((string)($r['route_account_last4']??''))?>">
                    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="route_enabled" value="1" <?=!empty($r['route_enabled'])?'checked':''?>> Enabled</label>
                    <button class="btn2">Save Route</button>
                    <?php $routeReady = !empty($r['route_enabled']) && !empty($r['sms_device_active']) && !empty($r['sms_device_health_ok']); ?>
                    <span class="status-<?=$routeReady?'SUCCESS':'PENDING'?>"><?=$routeReady?'READY':'NOT READY / OFFLINE'?></span>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
</div>

<div class="card">
    <h2>SMS results</h2>
    <p class="muted">Rows here come from the authenticated Android relay or mapped Skyline/Ejoin GSM gateway ports. CREDIT SMS is matched automatically and this list updates.</p>
    <div class="table-wrap"><table style="width:100%;border-collapse:collapse">
        <tr><th align="left">Time (IST)</th><th align="left">Customer</th><th align="left">Bank</th><th align="left">Amount</th><th align="left">UTR</th><th align="left">Last 4</th><th align="left">Sender</th><th align="left">Result</th><th align="left">Payment</th><th></th></tr>
        <?php foreach ($events as $ev): ?>
        <?php
            $evCustomer = trim((string)($ev['customer_code'] ?? ''));
            if ($evCustomer === '') {
                $evCustomer = trim((string)($ev['candidate_customers'] ?? ''));
            }
        ?>
        <tr>
            <td><?=e(BankSmsService::formatLocal((string)$ev['sms_time']))?></td>
            <td class="mono"><?=e($evCustomer !== '' ? $evCustomer : '—')?></td>
            <td><?=e($ev['bank_code'])?></td>
            <td>₹<?=e(number_format((float)$ev['amount'], 2, '.', ''))?></td>
            <td class="mono"><?=e($ev['utr'])?></td>
            <td><?=e($ev['account_last4'])?></td>
            <td><?=e((string)($ev['sender_id'] ?? ''))?></td>
            <td><span class="status-<?=e($ev['match_status']==='SUCCESS'?'SUCCESS':($ev['match_status']==='REVIEW_REQUIRED'?'PENDING':'FAILED'))?>"><?=e($ev['match_status']==='SUCCESS'?'CREDITED':$ev['match_status'])?></span></td>
            <td class="mono"><?=e((string)($ev['reference'] ?: $ev['candidate_refs']))?></td>
            <td>
                <?php if ($ev['match_status'] === 'REVIEW_REQUIRED'): ?>
                    <span class="muted">Same-amount ambiguity — no automatic success</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$events): ?><tr><td colspan="10" class="muted">No bank SMS received yet.</td></tr><?php endif; ?>
    </table></div>
</div>
<?php include __DIR__.'/_foot.php'; ?>
