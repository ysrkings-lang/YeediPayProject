<?php
// Writes a sample invoice PDF + HTML (no DB needed) into tests/e2e/test-results/. Usage: php tests/e2e/manual/make-sample-invoice.php
require dirname(__DIR__, 3).'/app/bootstrap.php';
$c = ['name' => 'Demo Customer', 'code' => 'CUST0001', 'phone' => '9876543210', 'email' => 'demo@example.com', 'account_number' => 'AC123'];
$t = ['reference' => 'YDPT20261030TEST', 'status' => 'SUCCESS', 'requested_amount' => '1250.00', 'bank_name' => 'ICICI Bank', 'vpa' => 'demo@icici', 'payee_name' => 'Demo Payee', 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_at' => gmdate('Y-m-d H:i:s')];
$out = dirname(__DIR__).'/test-results/';
file_put_contents($out.'sample-invoice.pdf', InvoiceService::render($c, $t)->bytes());
file_put_contents($out.'sample-invoice.html', InvoiceService::printHtml($c, $t, false));
echo "written\n";
