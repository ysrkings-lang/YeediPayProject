<?php
declare(strict_types=1);
final class Auth {
    public static function adminOk(): bool { return !empty($_SESSION['admin_user_id']); }
    public static function requireAdmin(): void { if(!self::adminOk()) redirect('/admin/login'); }
    /** VIEWER accounts are read-only in the Admin panel: any non-GET request is refused, except changing their own password. */
    public static function enforceAdminRole(PDO $db, string $path, string $method): void {
        if (in_array(strtoupper($method), ['GET','HEAD','OPTIONS'], true)) return;
        $id = (int)($_SESSION['admin_user_id'] ?? 0);
        if ($id <= 0) return;
        try { $st = $db->prepare('SELECT role FROM admin_users WHERE id=? LIMIT 1'); $st->execute([$id]); $role = strtoupper(trim((string)$st->fetchColumn())); }
        catch (Throwable $e) { return; }
        if ($role === 'VIEWER' && !in_array($path, ['/admin/security'], true)) {
            Log::warning('auth','write refused for read-only VIEWER account',['role'=>'admin','outcome'=>'forbidden','admin_id'=>$id,'path'=>substr($path,0,80)]);
            http_response_code(403);
            exit('This account is read-only (VIEWER role). This action is not allowed.');
        }
    }
    public static function adminLogin(PDO $db, string $username, string $password): bool {
        $key='admin-login:'.hash('sha256',client_ip());
        $st=$db->prepare('SELECT * FROM auth_rate_limits WHERE rate_key=?');$st->execute([$key]);$rl=$st->fetch();
        if($rl && !empty($rl['blocked_until']) && strtotime($rl['blocked_until'])>time()) { Log::warning('auth','sign-in blocked (rate limit)',['role'=>'admin','outcome'=>'blocked']); return false; }
        $st=$db->prepare('SELECT id,password_hash,active FROM admin_users WHERE username=? LIMIT 1'); $st->execute([$username]); $u=$st->fetch();
        $ok=(bool)($u && (int)$u['active'] && password_verify($password,$u['password_hash']));
        if(!$ok){
            if(!$rl || strtotime($rl['window_started_at']) < time()-900){$q=$db->prepare('INSERT INTO auth_rate_limits(rate_key,attempts,window_started_at,blocked_until,updated_at) VALUES(?,1,UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=1,window_started_at=UTC_TIMESTAMP(),blocked_until=NULL,updated_at=UTC_TIMESTAMP()');$q->execute([$key]);}
            else{$attempts=(int)$rl['attempts']+1;$block=$attempts>=5?gmdate('Y-m-d H:i:s',time()+900):null;$q=$db->prepare('UPDATE auth_rate_limits SET attempts=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE rate_key=?');$q->execute([$attempts,$block,$key]);}
            Log::warning('auth','sign-in failed',['role'=>'admin','method'=>'password','outcome'=>'failure','username'=>substr($username,0,64),'user_known'=>(bool)$u]);
            return false;
        }
        $db->prepare('DELETE FROM auth_rate_limits WHERE rate_key=?')->execute([$key]);
        session_regenerate_id(true); $_SESSION['admin_user_id']=(int)$u['id']; $_SESSION['admin_username']=$username; Log::info('auth','sign-in success',['role'=>'admin','method'=>'password','admin_id'=>(int)$u['id'],'outcome'=>'success']); return true;
    }
    public static function adminLogout(): void { Log::info('auth','sign-out',['role'=>'admin','admin_id'=>(int)($_SESSION['admin_user_id']??0)]); unset($_SESSION['admin_user_id'],$_SESSION['admin_username']); session_regenerate_id(true); }

    public static function superAdminOk(): bool { return !empty($_SESSION['super_admin_user_id']); }
    public static function requireSuperAdmin(): void { if (!self::superAdminOk()) redirect('/super-admin/login'); }
    public static function superAdminUsername(): string { return (string)($_SESSION['super_admin_username'] ?? 'Administrator'); }

    public static function superAdminLogin(PDO $db, string $username, string $password): bool {
        $key = 'super-admin-login:'.hash('sha256', client_ip());
        $st = $db->prepare('SELECT * FROM auth_rate_limits WHERE rate_key=?');
        $st->execute([$key]);
        $rl = $st->fetch();
        if ($rl && !empty($rl['blocked_until']) && strtotime((string)$rl['blocked_until']) > time()) { Log::warning('auth','sign-in blocked (rate limit)',['role'=>'super-admin','outcome'=>'blocked']); return false; }
        $st = $db->prepare('SELECT * FROM admin_users WHERE username=? LIMIT 1');
        $st->execute([$username]);
        $u = $st->fetch();
        $ok = (bool)($u && (int)$u['active'] && password_verify($password, (string)$u['password_hash']));
        // Only SUPERADMIN accounts may use the Super Admin panel. MAKER / CHECKER / VIEWER accounts are for the Admin panel.
        // (A database from before the role column existed has no role: that single legacy account stays allowed.)
        if ($ok && strtoupper(trim((string)($u['role'] ?? 'SUPERADMIN'))) !== 'SUPERADMIN') {
            Log::warning('auth','sign-in refused (role is not SUPERADMIN)',['role'=>'super-admin','outcome'=>'forbidden','username'=>substr($username,0,64)]);
            $ok = false;
        }
        if (!$ok) {
            if (!$rl || strtotime((string)$rl['window_started_at']) < time() - 900) {
                $q = $db->prepare('INSERT INTO auth_rate_limits(rate_key,attempts,window_started_at,blocked_until,updated_at) VALUES(?,1,UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=1,window_started_at=UTC_TIMESTAMP(),blocked_until=NULL,updated_at=UTC_TIMESTAMP()');
                $q->execute([$key]);
            } else {
                $attempts = (int)$rl['attempts'] + 1;
                $block = $attempts >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null;
                $q = $db->prepare('UPDATE auth_rate_limits SET attempts=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE rate_key=?');
                $q->execute([$attempts, $block, $key]);
            }
            Log::warning('auth','sign-in failed',['role'=>'super-admin','method'=>'password','outcome'=>'failure','username'=>substr($username,0,64),'user_known'=>(bool)$u]);
            return false;
        }
        $db->prepare('DELETE FROM auth_rate_limits WHERE rate_key=?')->execute([$key]);
        session_regenerate_id(true);
        $_SESSION['super_admin_user_id'] = (int)$u['id'];
        $_SESSION['super_admin_username'] = $username;
        Log::info('auth','sign-in success',['role'=>'super-admin','method'=>'password','admin_id'=>(int)$u['id'],'outcome'=>'success']);
        return true;
    }

    public static function superAdminLogout(): void {
        Log::info('auth','sign-out',['role'=>'super-admin','admin_id'=>(int)($_SESSION['super_admin_user_id'] ?? 0)]);
        unset($_SESSION['super_admin_user_id'], $_SESSION['super_admin_username']);
        session_regenerate_id(true);
    }
    public static function customerLoggedIn(int $customerId): bool { return (int)($_SESSION['customer_id']??0)===$customerId; }
    public static function customerLogin(int $customerId, string $method='payment_auto'): void {
        session_regenerate_id(true); $_SESSION['customer_id']=$customerId;
        // 'password' = a real sign-in; 'payment_auto' = the session the app creates automatically after a successful payment.
        Log::info('auth', $method==='password' ? 'sign-in success' : 'customer session created automatically after payment', ['role'=>'customer','method'=>$method,'customer_id'=>$customerId,'outcome'=>'success']);
    }
    /** Customer portal: login ID / email / mobile + password (no SMS). */
    public static function portalPasswordLogin(PDO $db, string $login, string $password): ?array {
        $login = trim($login);
        if ($login === '' || $password === '') return null;
        $key = 'customer-portal-login:'.hash('sha256', strtolower($login).'|'.client_ip());
        $st = $db->prepare('SELECT * FROM auth_rate_limits WHERE rate_key=?');
        $st->execute([$key]);
        $rl = $st->fetch();
        if ($rl && !empty($rl['blocked_until']) && strtotime((string)$rl['blocked_until']) > time()) { Log::warning('auth','sign-in blocked (rate limit)',['role'=>'customer','outcome'=>'blocked']); return null; }

        $fail = static function () use ($db, $key, $rl): void {
            if (!$rl || strtotime((string)$rl['window_started_at']) < time() - 900) {
                $db->prepare('INSERT INTO auth_rate_limits(rate_key,attempts,window_started_at,blocked_until,updated_at) VALUES(?,1,UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=1,window_started_at=UTC_TIMESTAMP(),blocked_until=NULL,updated_at=UTC_TIMESTAMP()')->execute([$key]);
            } else {
                $attempts = (int)$rl['attempts'] + 1;
                $block = $attempts >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null;
                $db->prepare('UPDATE auth_rate_limits SET attempts=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE rate_key=?')->execute([$attempts, $block, $key]);
            }
        };

        $c = Portal::findCustomer($db, $login);
        $hash = (string)($c['password_hash'] ?? '');
        $ok = (bool)($c && $hash !== '' && password_verify($password, $hash));
        if (!$ok) {
            $fail();
            Log::warning('auth','sign-in failed',['role'=>'customer','method'=>'password','outcome'=>'failure','customer_id'=>$c ? (int)$c['id'] : null]);
            return null;
        }
        $db->prepare('DELETE FROM auth_rate_limits WHERE rate_key=?')->execute([$key]);
        session_regenerate_id(true);
        self::customerLogin((int)$c['id'], 'password');
        $_SESSION['customer_password_login'] = (int)$c['id']; // genuine login (not the automatic one after a payment)
        $_SESSION['customer_code'] = strtoupper((string)$c['code']);
        return $c;
    }

    public static function customerPasswordLogin(PDO $db, int $customerId, string $loginId, string $password): bool {
        $key='customer-login:'.$customerId.':'.hash('sha256',client_ip());
        $st=$db->prepare('SELECT * FROM auth_rate_limits WHERE rate_key=?');
        $st->execute([$key]);
        $rl=$st->fetch();
        if($rl && !empty($rl['blocked_until']) && strtotime((string)$rl['blocked_until'])>time()) { Log::warning('auth','sign-in blocked (rate limit)',['role'=>'customer','customer_id'=>$customerId,'outcome'=>'blocked']); return false; }
        $st=$db->prepare('SELECT id,password_hash,active FROM customers WHERE id=? AND login_id=? LIMIT 1');
        $st->execute([$customerId,trim($loginId)]);
        $customer=$st->fetch();
        $ok=(bool)($customer && (int)$customer['active'] && !empty($customer['password_hash']) && password_verify($password,(string)$customer['password_hash']));
        if(!$ok){
            if(!$rl || strtotime((string)$rl['window_started_at'])<time()-900){
                $db->prepare('INSERT INTO auth_rate_limits(rate_key,attempts,window_started_at,blocked_until,updated_at) VALUES(?,1,UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=1,window_started_at=UTC_TIMESTAMP(),blocked_until=NULL,updated_at=UTC_TIMESTAMP()')->execute([$key]);
            }else{
                $attempts=(int)$rl['attempts']+1;
                $blocked=$attempts>=5?gmdate('Y-m-d H:i:s',time()+900):null;
                $db->prepare('UPDATE auth_rate_limits SET attempts=?,blocked_until=?,updated_at=UTC_TIMESTAMP() WHERE rate_key=?')->execute([$attempts,$blocked,$key]);
            }
            Log::warning('auth','sign-in failed',['role'=>'customer','method'=>'password','outcome'=>'failure','customer_id'=>$customerId]);
            return false;
        }
        $db->prepare('DELETE FROM auth_rate_limits WHERE rate_key=?')->execute([$key]);
        self::customerLogin($customerId, 'password');
        $_SESSION['customer_password_login'] = $customerId;
        return true;
    }
    public static function customerLogout(): void {
        Log::info('auth','sign-out',['role'=>'customer','customer_id'=>(int)($_SESSION['customer_id'] ?? 0)]);
        unset($_SESSION['customer_id'], $_SESSION['customer_password_login'], $_SESSION['customer_code'], $_SESSION['portal_otp_for'], $_SESSION['portal_otp_login']);
        session_regenerate_id(true);
    }
}
