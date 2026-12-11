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
        $html .= '';
        $html .= '<title>'.e($brand).' — Payment Success Invoice</title>';
        $html .= '<style>';
        $html .= '*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#121a2a;background:#fff}';
        $html .= '.inv{max-width:720px;margin:0 auto}.hdr{background:#121c38;padding:26px 32px 22px}.brand{margin:0;color:#fff;font-size:22px;font-weight:800;letter-spacing:.02em;line-height:1.25}';
        $html .= '.inv-title{margin:10px 0 0;color:#f5f7fa;font-size:14px;font-weight:400}.amt-band{margin:28px 32px 0;background:#edf7f0;padding:16px 20px;display:flex;align-items:flex-start;justify-content:space-between;gap:16px}';
        $html .= '.amt-lbl{font-size:11px;font-weight:700;color:#0b6b3a;letter-spacing:.04em}.amt-val{margin-top:6px;font-size:26px;font-weight:800;color:#121c38;line-height:1.1}';
        $html .= '.amt-ok{font-size:14px;font-weight:800;color:#0b6b3a;padding-top:4px}.details{margin:8px 32px 0;padding-bottom:24px}.row{display:flex;justify-content:space-between;gap:20px;padding:14px 0;border-bottom:1px solid #e2e6ec;align-items:flex-start}';
        $html .= '.row-lbl{font-size:13px;color:#6b7280;flex:0 0 auto}.row-val{font-size:13px;font-weight:700;text-align:right;color:#121a2a;word-break:break-word;max-width:72%}.row-val.paid{color:#0b6b3a}';
        $html .= '.gst{margin:20px 32px 32px;font-size:12px;color:#6b7280;line-height:1.5}';
        $html .= '.preview-bar{margin:0;padding:12px 16px;background:#fff4f1;border-bottom:1px solid #f3d2cb;text-align:center;font-size:14px}';
        $html .= '.preview-bar button{padding:10px 18px;border:0;border-radius:9px;font-weight:800;cursor:pointer;background:linear-gradient(90deg,#F0442E,#ff7a45);color:#fff}';
        $html .= '[lang=te]{font-family:"Noto Sans Telugu","Nirmala UI",Gautami,sans-serif}.hdr{display:flex;align-items:center;gap:18px}.hdr img{height:44px;width:auto;background:#fff;border-radius:8px;padding:4px}.amt-ok{background:#16a34a;color:#fff!important;border-radius:6px;padding:6px 14px!important}';
        $html .= '.warn{margin:20px 32px 0;background:#fff1ef;border:1px solid #F0442E;border-radius:8px;padding:12px 16px;font-size:13px;line-height:1.5}.warn h2{margin:0 0 6px;font-size:14px;color:#cc2e1f}.warn ul{margin:0;padding-left:18px}.warn li{margin:0 0 5px}.warn li::marker{color:#cc2e1f}';
        $html .= '.foot{margin:22px 32px 32px;padding-top:18px;border-top:1px solid #e2e6ec;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:12px;color:#6b7280}.foot b{display:block;color:#121a2a;font-size:13px;margin-bottom:4px}.foot .r{text-align:right}.foot .r strong{display:block;color:#121c38;font-size:17px;margin:4px 0 2px}';
        $html .= '@media screen and (max-width:640px){.brand{font-size:18px}.amt-band{margin:20px 16px 0;flex-wrap:wrap}.hdr,.details,.gst{padding-left:16px;padding-right:16px}.row{flex-direction:column;gap:6px}.row-val{text-align:left;max-width:100%}.amt-val{font-size:22px}}';
        $html .= '@page{size:A4;margin:14mm}@media print{body{background:#fff}.preview-bar{display:none!important}.inv{max-width:none}.hdr,.amt-band,.details,.gst{margin-left:0;margin-right:0;padding-left:0;padding-right:0}.hdr{padding:22px 0 18px}.amt-band{margin-top:20px;padding:14px 16px}.details{margin-top:4px}.gst{margin:16px 0 0}.row{flex-direction:row}.row-val{text-align:right}}';
        $html .= '</style></head><body>';
        if (!$autoPrint) {
            $html .= '<div class="preview-bar">Sample preview — same as after payment SUCCESS. <button type="button" onclick="window.print()">Open print dialog</button></div>';
        }
        $html .= '<div class="inv"><header class="hdr"><img src="'.e(brand_logo_url()).'" alt=""><div><h1 class="brand">'.e($brand).'</h1><p class="inv-title">Payment Success Invoice</p></div></header>';
        $html .= '<div class="amt-band"><div><div class="amt-lbl">AMOUNT RECEIVED</div><div class="amt-val">Rs '.e($amt).'</div></div><div class="amt-ok">SUCCESS</div></div>';
        $html .= '<div class="details">';
        foreach ($rows as [$label, $value, $paidStyle]) {
            $cls = $paidStyle ? ' row-val paid' : ' row-val';
            $html .= '<div class="row"><span class="row-lbl">'.e($label).'</span><span class="'.$cls.'">'.e($value).'</span></div>';
        }
        $html .= '</div><p class="gst">Note: The bill amount is inclusive of applicable GST.</p>';
        $html .= '<section class="warn"><h2>ATTENTION</h2><ul>'
            .'<li>Your payment is complete. You will get a Bill/Receipt for this payment.</li>'
            .'<li>Do not send money to anyone in our company\'s name.</li>'
            .'<li>Do not encourage loan, investment or share-market fraud.</li>'
            .'<li>If you did not make this payment or are in doubt, contact our helpline.</li>'
            .'</ul></section>';
        $html .= '<div class="foot"><div><b>For Support</b>Phone: '.e($c2['wa_display'] !== '' ? $c2['wa_display'] : '—').'<br>Email: '.e($c2['email'] ?? '—').'</div><div class="r">Thank you for your payment.<strong>'.e($brand).'</strong>Safe Payments • Secure Business</div></div></div>';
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

        $brandName = self::brandForInvoice($c);
        $logoW = 74.0;
        $textX = $left + $logoW + 24;
        $nameLines = self::wrap($pdf, $brandName, $right - $textX, 15);
        $headerH = 26 + (count($nameLines) * 20) + 34;
        $pdf->fillRect(0, 0, PdfDocument::PAGE_W, $headerH, 0.07, 0.11, 0.22);
        // Logo on a white plate at the left of the header (skipped silently if the PNG cannot be embedded).
        $pdf->fillRect($left, 18, $logoW + 8, 42, 1, 1, 1);
        $pdf->image($left + 4, 20, $logoW, 38, YEEDIPAY_ROOT.'/image/yeedi.png');
        $nameY = 34;
        foreach ($nameLines as $line) {
            $pdf->text($textX, $nameY, $line, 15, true, [1, 1, 1]);
            $nameY += 20;
        }
        $pdf->text($textX, $nameY + 2, 'Payment Success Invoice', 11, false, [0.96, 0.97, 0.98]);

        // AMOUNT RECEIVED panel with a SUCCESS badge
        $pdf->y = $headerH + 24;
        $pdf->fillRect($left, $pdf->y, $width, 62, 0.93, 0.97, 0.94);
        $pdf->text($left + 14, $pdf->y + 21, 'AMOUNT RECEIVED', 8, true, [0.03, 0.45, 0.19]);
        $pdf->text($left + 14, $pdf->y + 48, 'Rs '.$amt, 22, true, [0.07, 0.11, 0.22]);
        $pdf->fillRect($right - 96, $pdf->y + 20, 82, 24, 0.09, 0.64, 0.29);
        $pdf->text($right - 96 + (82 - $pdf->width('SUCCESS', 10)) / 2, $pdf->y + 36, 'SUCCESS', 10, true, [1, 1, 1]);
        $pdf->y += 88;

        foreach (self::detailRows($c, $t) as [$label, $value, $good]) {
            $pdf->text($left, $pdf->y, $label, 9.5, false, [0.4, 0.42, 0.46]);
            $valueColor = $good ? [0.03, 0.45, 0.19] : [0.12, 0.16, 0.22];
            $pdf->textRight($right, $pdf->y, $pdf->fit((string)$value, 340, 10), 10, true, $valueColor);
            $pdf->y += 7;
            $pdf->line($left, $pdf->y, $right);
            $pdf->y += 19;
        }
        $pdf->y -= 2;

        // ATTENTION box (red-tinted, brand red border)
        $warn = [
            'Your payment is complete. You will get a Bill/Receipt for this payment.',
            'Do not send money to anyone in our company\'s name.',
            'Do not encourage loan, investment or share-market fraud.',
            'If you did not make this payment or are in doubt, contact our helpline.',
        ];
        $pdf->need(70 + count($warn) * 17 + 150);
        $boxTop = $pdf->y;
        $boxH = 40 + count($warn) * 17;
        $pdf->fillRect($left, $boxTop, $width, $boxH, 0.941, 0.267, 0.18);
        $pdf->fillRect($left + 0.8, $boxTop + 0.8, $width - 1.6, $boxH - 1.6, 1.0, 0.945, 0.937);
        $pdf->fillRect($left + 14, $boxTop + 10, 16, 16, 0.941, 0.267, 0.18);
        $pdf->text($left + 20, $boxTop + 22, '!', 11, true, [1, 1, 1]);
        $pdf->text($left + 38, $boxTop + 23, 'ATTENTION', 11, true, [0.80, 0.18, 0.12]);
        $pdf->y = $boxTop + 44;
        foreach ($warn as $line) {
            $pdf->text($left + 16, $pdf->y, '•', 9, true, [0.80, 0.18, 0.12]);
            $pdf->text($left + 28, $pdf->y, $pdf->fit($line, $width - 44, 9), 9, false, [0.12, 0.16, 0.22]);
            $pdf->y += 17;
        }
        $pdf->y = $boxTop + $boxH + 16;
        $pdf->text($left, $pdf->y, 'Note: The bill amount is inclusive of applicable GST.', 8, false, [0.4, 0.42, 0.46]);
        $pdf->y += 22;
        $pdf->need(100);
        $pdf->line($left, $pdf->y, $right);
        $pdf->y += 22;

        // Footer: support on the left, thank-you + merchant on the right
        $c2 = customer_support_contacts($c);
        $phone = $c2['wa_display'] !== '' ? $c2['wa_display'] : '—';
        $mail = $c2['email'] !== null ? $c2['email'] : '—';
        $fy = $pdf->y;
        $pdf->text($left, $fy, 'For Support', 10.5, true);
        $pdf->text($left, $fy + 17, 'Phone: '.$phone, 9, false, [0.4, 0.42, 0.46]);
        $pdf->text($left, $fy + 31, 'Email: '.$mail, 9, false, [0.4, 0.42, 0.46]);
        $pdf->textRight($right, $fy, 'Thank you for your payment.', 9, false, [0.4, 0.42, 0.46]);
        $pdf->textRight($right, $fy + 20, $pdf->fit($brandName, 300, 14), 14, true, [0.07, 0.11, 0.22]);
        $pdf->textRight($right, $fy + 34, 'Safe Payments • Secure Business', 8, false, [0.4, 0.42, 0.46]);
        $pdf->y = $fy + 40;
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

        $payee = trim((string)($t['payee_name'] ?? ''));
        $vpa = trim((string)($t['vpa'] ?? ''));
        $payeeUpi = ($payee !== '' && $vpa !== '' && strcasecmp($payee, $vpa) !== 0) ? $payee.' / '.$vpa : ($vpa !== '' ? $vpa : ($payee !== '' ? $payee : '—'));

        return [
            ['Payment ID', $ref !== '' ? $ref : '—', false],
            ['Status', 'SUCCESS', true],
            ['Paid at', $paidAt, false],
            ['Customer', $buyer, false],
            ['Customer code', trim((string)($c['code'] ?? '')) !== '' ? (string)$c['code'] : '—', false],
            ['Account', $account !== '' ? $account : '—', false],
            ['Bank', self::field($t['bank_name'] ?? ''), false],
            ['Payee / UPI ID', $payeeUpi, false],
            ['UTR / RRN', $utr !== '' ? $utr : '—', false],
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
