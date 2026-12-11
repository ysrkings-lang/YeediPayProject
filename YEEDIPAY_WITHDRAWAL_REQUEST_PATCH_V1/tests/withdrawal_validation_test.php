<?php
require __DIR__.'/../PATCH_FILES/app/WithdrawalRequestValidator.php';
use App\WithdrawalRequestValidator;

function ok(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

ok(WithdrawalRequestValidator::validIfsc('ICIC0001234'), 'valid IFSC');
ok(!WithdrawalRequestValidator::validIfsc('ICIC123'), 'reject short IFSC');
ok(WithdrawalRequestValidator::validAccountNumber('123456789012'), 'valid account');
ok(!WithdrawalRequestValidator::validAccountNumber('12AB'), 'reject alpha account');
ok(WithdrawalRequestValidator::validAmount(100.00, 100.00), 'allow full available balance');
ok(!WithdrawalRequestValidator::validAmount(100.01, 100.00), 'reject over available balance');
ok(!WithdrawalRequestValidator::validAmount(0, 100.00), 'reject zero');
ok(WithdrawalRequestValidator::maskAccount('123456789012') === '********9012', 'mask account');

echo "PASS\n";
