<?php
declare(strict_types=1);

final class InvoiceService {
    /** Merchant title on the receipt (header uses the customer business name). */
    public static function brandForInvoice(array $c): string {
        $name = trim((string)($c['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        return company_name();
    }

    public static function download(array $c, array $t): never {
        if (strtoupper((string)($t['status'] ?? '')) !== 'SUCCESS') {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Invoice is available only after payment success');
        }
        $ref = preg_replace('/[^A-Z0-9]/', '', (string)($t['reference'] ?? 'PAYMENT')) ?: 'PAYMENT';
        self::render($c, $t)->download($ref.'-payment-success-invoice.pdf');
    }

    public static function printPage(array $c, array $t): never {
        if (strtoupper((string)($t['status'] ?? '')) !== 'SUCCESS') {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Invoice is available only after payment success');
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo self::printHtml($c, $t, true);
        exit;
    }

    /** HTML receipt for browser print (same layout as post-SUCCESS auto-print). */
    public static function printHtml(array $c, array $t, bool $autoPrint = false): string {
        if (strtoupper((string)($t['status'] ?? '')) !== 'SUCCESS') {
            throw new InvalidArgumentException('Invoice is available only after payment success');
        }
        $brand = self::brandForInvoice($c);
        $amt = TransactionService::displayAmount($t);
        if ($amt === '') {
            $amt = '0.00';
        }
        $rows = self::detailRows($c, $t);
        $c2 = customer_support_contacts($c);
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        $html .= '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Telugu:wght@400;700&display=swap">';
        $html .= '<title>'.e($brand).' — Payment Success Invoice</title>';
        $html .= '<style>';
        $html .= '*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#121a2a;background:#fff}';
        $html .= '.inv{max-width:720px;margin:0 auto}.hdr{background:#121c38;padding:26px 32px 22px}.brand{margin:0;color:#f5c518;font-size:22px;font-weight:800;letter-spacing:.02em;line-height:1.25}';
        $html .= '.inv-title{margin:10px 0 0;color:#f5f7fa;font-size:14px;font-weight:400}.amt-band{margin:28px 32px 0;background:#edf7f0;padding:16px 20px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px}';
        $html .= '.amt-lbl{font-size:11px;font-weight:700;color:#0b6b3a;letter-spacing:.04em}.amt-val{margin-top:6px;font-size:26px;font-weight:800;color:#121c38;line-height:1.1}';
        $html .= '.amt-ok{font-size:14px;font-weight:800;color:#0b6b3a;padding-top:4px}.details{margin:8px 32px 0;padding-bottom:24px}.row{display:flex;justify-content:space-between;gap:20px;padding:14px 0;border-bottom:1px solid #e2e6ec;align-items:flex-start}';
        $html .= '.row-lbl{font-size:13px;color:#6b7280;flex:0 0 auto}.row-val{font-size:13px;font-weight:700;text-align:right;color:#121a2a;word-break:break-word;max-width:72%}.row-val.paid{color:#d01212}';
        $html .= '.gst{margin:20px 32px 32px;font-size:12px;color:#6b7280;line-height:1.5}';
        $html .= '.preview-bar{margin:0;padding:12px 16px;background:#fff4f1;border-bottom:1px solid #f3d2cb;text-align:center;font-size:14px}';
        $html .= '.preview-bar button{padding:10px 18px;border:0;border-radius:9px;font-weight:800;cursor:pointer;background:linear-gradient(90deg,#F0442E,#ff7a45);color:#fff}';
        $html .= '[lang=te]{font-family:"Noto Sans Telugu","Nirmala UI",Gautami,sans-serif}.hdr{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}.hdr img{height:38px;width:auto;background:#fff;border-radius:6px;padding:3px}';
        $html .= '.warn{margin:20px 32px 0;background:#fff7ed;border:1px solid #fed7aa;border-left:4px solid #FFA500;border-radius:8px;padding:12px 16px;font-size:12px;line-height:1.5}.warn h2{margin:0 0 6px;font-size:13px;color:#9a3412}.warn ul{margin:0;padding-left:18px}.warn li{margin:0 0 6px}.warn small{display:block;color:#7c2d12;font-size:12px}';
        $html .= '.sup{margin:20px 32px 0;font-size:12px;color:#6b7280}.sup b{display:block;color:#121a2a;font-size:13px;margin-bottom:4px}.thanks{margin:18px 32px 32px;font-weight:800;color:#121c38}';
        $html .= '@media screen and (max-width:640px){.brand{font-size:18px}.amt-band{margin:20px 16px 0;flex-wrap:wrap}.hdr,.details,.gst{padding-left:16px;padding-right:16px}.row{flex-direction:column;gap:6px}.row-val{text-align:left;max-width:100%}.amt-val{font-size:22px}}';
        $html .= '@page{size:A4;margin:14mm}@media print{body{background:#fff}.preview-bar{display:none!important}.inv{max-width:none}.hdr,.amt-band,.details,.gst{margin-left:0;margin-right:0;padding-left:0;padding-right:0}.hdr{padding:22px 0 18px}.amt-band{margin-top:20px;padding:14px 16px}.details{margin-top:4px}.gst{margin:16px 0 0}.row{flex-direction:row}.row-val{text-align:right}}';
        $html .= '</style></head><body>';
        if (!$autoPrint) {
            $html .= '<div class="preview-bar">Sample preview — same as after payment SUCCESS. <button type="button" onclick="window.print()">Open print dialog</button></div>';
        }
        $html .= '<div class="inv"><header class="hdr"><div><h1 class="brand">'.e($brand).'</h1><p class="inv-title">Payment Success Invoice</p></div><img src="'.e(brand_logo_url()).'" alt=""></header>';
        $html .= '<div class="amt-band"><div><div class="amt-lbl">AMOUNT RECEIVED</div><div class="amt-val">Rs '.e($amt).'</div></div><div class="amt-ok">SUCCESS</div></div>';
        $html .= '<div class="details">';
        foreach ($rows as [$label, $value, $paidStyle]) {
            $cls = $paidStyle ? ' row-val paid' : ' row-val';
            $html .= '<div class="row"><span class="row-lbl">'.e($label).'</span><span class="'.$cls.'">'.e($value).'</span></div>';
        }
        $html .= '</div><p class="gst">Note: The bill amount is inclusive of applicable GST.</p>';
        $html .= '<section class="warn"><h2>ATTENTION / <span lang="te">ముఖ్య గమనిక</span></h2><ul>'
            .'<li>Your payment is complete. You will get a Bill/Receipt for this payment.<small lang="te">మీ పేమెంట్ పూర్తయ్యింది. ఈ పేమెంట్‌కు మీకు బిల్/రసీదు అందుతుంది.</small></li>'
            .'<li>Do not send money to anyone in our company\'s name.<small lang="te">మా కంపెనీ పేరుతో ఎవరికీ డబ్బు పంపవద్దు.</small></li>'
            .'<li>Do not encourage loan, investment or share-market fraud.<small lang="te">లోన్, పెట్టుబడి లేదా షేర్ మార్కెట్ మోసాలను ప్రోత్సహించవద్దు.</small></li>'
            .'<li>If you did not make this payment or are in doubt, contact our helpline.<small lang="te">ఈ పేమెంట్ మీరు చేయకపోతే లేదా సందేహం ఉంటే మా హెల్ప్‌లైన్‌ను సంప్రదించండి.</small></li>'
            .'</ul></section>';
        $html .= '<div class="sup"><b>For Support</b>Phone: '.e($c2['wa_display'] !== '' ? $c2['wa_display'] : '—').'<br>Email: '.e($c2['email'] ?? '—').'</div>';
        $html .= '<p class="thanks">Thank you for your payment. <span lang="te">మీ పేమెంట్‌కు ధన్యవాదాలు.</span></p></div>';
        if ($autoPrint) {
            $html .= '<script>window.addEventListener("load",function(){window.print();});</script>';
        }
        $html .= '</body></html>';
        return $html;
    }

    public static function render(array $c, array $t): PdfDocument {
        $pdf = new PdfDocument();
        $left = $pdf->margin;
        $right = PdfDocument::PAGE_W - $pdf->margin;
        $width = $right - $left;
        $amt = TransactionService::displayAmount($t);
        if ($amt === '') {
            $amt = '0.00';
        }

        $nameLines = self::wrap($pdf, self::brandForInvoice($c), $width, 13);
        $headerH = 22 + (count($nameLines) * 18) + 28;
        $pdf->fillRect(0, 0, PdfDocument::PAGE_W, $headerH, 0.07, 0.11, 0.22);
        $nameY = 24;
        foreach ($nameLines as $line) {
            $pdf->text($left, $nameY, $line, 13, true, [0.96, 0.77, 0.09]);
            $nameY += 18;
        }
        $pdf->text($left, $nameY + 6, 'Payment Success Invoice', 12, false, [0.96, 0.97, 0.98]);
        // Logo on a white plate at the right of the header (skipped silently if the PNG cannot be embedded).
        $logo = YEEDIPAY_ROOT.'/image/yeedi.png';
        $pdf->fillRect($right - 92, 14, 92, 38, 1, 1, 1);
        $pdf->image($right - 88, 16, 84, 34, $logo);

        $pdf->y = $headerH + 26;
        $pdf->fillRect($left, $pdf->y, $width, 58, 0.93, 0.97, 0.94);
        $pdf->text($left + 14, $pdf->y + 20, 'AMOUNT RECEIVED', 8, true, [0.03, 0.45, 0.19]);
        $pdf->text($left + 14, $pdf->y + 44, 'Rs '.$amt, 20, true, [0.07, 0.11, 0.22]);
        $pdf->textRight($right - 14, $pdf->y + 32, 'SUCCESS', 12, true, [0.03, 0.45, 0.19]);
        $pdf->y += 80;

        foreach (self::detailRows($c, $t) as [$label, $value, $paidStyle]) {
            $pdf->text($left, $pdf->y, $label, 9, false, [0.4, 0.42, 0.46]);
            $valueColor = $paidStyle ? [0.82, 0.07, 0.07] : [0.12, 0.16, 0.22];
            $pdf->textRight($right, $pdf->y, $pdf->fit((string)$value, 320, 10), 10, true, $valueColor);
            $pdf->y += 6;
            $pdf->line($left, $pdf->y, $right);
            $pdf->y += 18;
        }

        $pdf->y += 4;
        $pdf->text($left, $pdf->y, 'Note: The bill amount is inclusive of applicable GST.', 8, false, [0.4, 0.42, 0.46]);
        $pdf->y += 18;

        // Attention box. English is drawn as text; Telugu lines are pre-rendered images (PdfDocument has no Telugu shaping).
        $te = YEEDIPAY_ROOT.'/image/invoice-te/';
        $teLine = static function (PdfDocument $pdf, string $file, float $x, float $maxW, float $h = 12.0) use ($te): float {
            $info = @getimagesize($te.$file);
            if (!$info) return 0.0;
            $w = $h * $info[0] / $info[1];
            if ($w > $maxW) { $h = $h * $maxW / $w; $w = $maxW; }
            return $pdf->image($x, $pdf->y, $w, $h, $te.$file) ? $h : 0.0;
        };
        $warn = [
            ['Your payment is complete. You will get a Bill/Receipt for this payment.', 'w1.png'],
            ['Do not send money to anyone in our company\'s name.', 'w2.png'],
            ['Do not encourage loan, investment or share-market fraud.', 'w3.png'],
            ['If you did not make this payment or are in doubt, contact our helpline.', 'w4.png'],
        ];
        $pdf->need(40 + count($warn) * 30 + 150);
        $boxTop = $pdf->y;
        $boxH = 36 + count($warn) * 30;
        $pdf->fillRect($left, $boxTop, $width, $boxH, 1.0, 0.969, 0.929);
        $pdf->fillRect($left, $boxTop, 3, $boxH, 1.0, 0.647, 0.0);
        $pdf->y = $boxTop + 16;
        $pdf->text($left + 14, $pdf->y, 'ATTENTION /', 10, true, [0.60, 0.24, 0.07]);
        $pdf->y -= 10;
        $teLine($pdf, 'head.png', $left + 14 + $pdf->width('ATTENTION / ', 10) + 4, 120, 12.0);
        $pdf->y += 28;
        foreach ($warn as [$en, $img]) {
            $pdf->text($left + 14, $pdf->y, $pdf->fit($en, $width - 28, 8.5), 8.5, false, [0.12, 0.16, 0.22]);
            $pdf->y += 4;
            $teLine($pdf, $img, $left + 14, $width - 28, 11.0);
            $pdf->y += 22;
        }
        $pdf->y = $boxTop + $boxH + 18;

        $c2 = customer_support_contacts($c);
        $phone = $c2['wa_display'] !== '' ? $c2['wa_display'] : '—';
        $mail = $c2['email'] !== null ? $c2['email'] : '—';
        $pdf->text($left, $pdf->y, 'For Support', 10, true);
        $pdf->y += 15;
        $pdf->text($left, $pdf->y, 'Phone: '.$phone, 9, false, [0.4, 0.42, 0.46]);
        $pdf->y += 13;
        $pdf->text($left, $pdf->y, 'Email: '.$mail, 9, false, [0.4, 0.42, 0.46]);
        $pdf->y += 26;
        $pdf->text($left, $pdf->y, 'Thank you for your payment.', 11, true, [0.07, 0.11, 0.22]);
        $pdf->y += 6;
        $teLine($pdf, 'thanks.png', $left, 200, 12.0);
        return $pdf;
    }

    /**
     * @return list{array{0:string,1:string,2:bool}}
     */
    private static function detailRows(array $c, array $t): array {
        $ref = (string)($t['reference'] ?? '');
        $when = BankSmsService::formatLocal((string)($t['updated_at'] ?? $t['created_at'] ?? ''));
        $tzName = (string)Env::get('APP_TIMEZONE', 'Asia/Kolkata');
        $paidAt = $when !== '' ? $when.' '.$tzName : '—';

        $buyer = TransactionService::displayBuyerName($t);
        if ($buyer === 'Not Available') {
            $buyer = '—';
        }

        $account = trim((string)($c['account_number'] ?? ''));
        $utr = TransactionService::displayVerifiedUtr($t);
        if ($utr === 'Not Available') {
            $utr = TransactionService::displayUtr($t);
        }

        return [
            ['Payment ID', $ref !== '' ? $ref : '—', false],
            ['Status', 'PAID', true],
            ['Paid at', $paidAt, false],
            ['Customer', $buyer, false],
            ['Customer code', trim((string)($c['code'] ?? '')) !== '' ? (string)$c['code'] : '—', false],
            ['Account', $account !== '' ? $account : '—', false],
            ['Bank', self::field($t['bank_name'] ?? ''), false],
            ['Payee', self::field($t['payee_name'] ?? ''), false],
            ['UPI ID', self::field($t['vpa'] ?? ''), false],
            ['UTR', $utr !== '' ? $utr : '—', false],
        ];
    }

    private static function field(mixed $v): string {
        $s = trim((string)$v);
        return $s !== '' ? $s : '—';
    }

    /** @return list<string> */
    private static function wrap(PdfDocument $pdf, string $text, float $maxWidth, float $size): array {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $try = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && $pdf->width($try, $size) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines !== [] ? $lines : [''];
    }
}
