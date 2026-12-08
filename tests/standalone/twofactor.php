<?php

/**
 * BoholwebCMS — two-factor authentication: TOTP codes (RFC 6238 test vectors), replay protection, recovery codes,
 * required roles (no Laravel needed).
 * php tests/standalone/twofactor.php
 */

$base = dirname(__DIR__, 2);
eval('namespace App\Sdk; final class Hook { public static array $mods = []; public static array $events = []; public static function process($n, $v, ...$a) { foreach (self::$mods[$n] ?? [] as $cb) { $v = $cb($v, ...$a); } return $v; } public static function modify($n, $cb) { self::$mods[$n][] = $cb; } public static function trigger($n, ...$a) { self::$events[] = $n; } }');
eval('namespace App\Sdk; final class Setting { public static array $v = []; public static function get($k, $d = null) { return array_key_exists($k, self::$v) ? self::$v[$k] : $d; } }');
// A stand-in for the Eloquent model.
eval('namespace App\Models; class User { public $role = "editor"; public $two_factor_secret = null; public $two_factor_recovery_codes = null; public $two_factor_confirmed_at = null; public $two_factor_last_step = null; public int $saves = 0; public function forceFill(array $a) { foreach ($a as $k => $v) { $this->$k = $v; } return $this; } public function save() { $this->saves++; return true; } }');
function now() { return new DateTimeImmutable(); }
function config($k) { return 'BoholwebCMS'; }
require $base.'/app/Cms/Auth/Totp.php';
require $base.'/app/Cms/Auth/TwoFactor.php';

use App\Cms\Auth\Totp;
use App\Cms\Auth\TwoFactor;
use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;

$pass = $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++;
    echo "  ✗ {$label}\n    expected: ".var_export($expected, true)."\n    actual:   ".var_export($actual, true)."\n";
}

echo "TOTP\n";
$rfc = Totp::base32Encode('12345678901234567890');
check('base32 of the RFC 6238 key', $rfc, 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
check('base32 round trip (spaces, lower case and padding ignored)', Totp::base32Decode(strtolower(trim(chunk_split($rfc, 4, ' '))).'===='), '12345678901234567890');
check('RFC 6238 test vectors (6 digits)', array_map(fn ($t) => Totp::code($rfc, $t), [59, 1111111109, 1234567890, 2000000000]), ['287082', '081804', '005924', '279037']);
check('a new secret is 32 base32 characters', (bool) preg_match('/^[A-Z2-7]{32}$/', Totp::secret()), true);
$t = 1234567890;
check('verify: this step, one step of clock drift each way, not two', [Totp::verify($rfc, '005924', null, 1, $t), Totp::verify($rfc, Totp::code($rfc, $t - 30), null, 1, $t), Totp::verify($rfc, Totp::code($rfc, $t + 30), null, 1, $t), Totp::verify($rfc, Totp::code($rfc, $t - 60), null, 1, $t)],
    [41152263, 41152262, 41152264, null]);
check('verify: spaces allowed; wrong length or letters refused', [Totp::verify($rfc, '005 924', null, 1, $t), Totp::verify($rfc, '05924', null, 1, $t), Totp::verify($rfc, 'abcdef', null, 1, $t)], [41152263, null, null]);
check('verify: a code from the last used step (or earlier) is refused', [Totp::verify($rfc, '005924', 41152263, 1, $t), Totp::verify($rfc, '005924', 41152262, 1, $t)], [null, 41152263]);
check('otpauth address for the QR code', Totp::uri('ABC', 'me@x.com', 'Bohol: Dive'), 'otpauth://totp/Bohol%20Dive:me%40x.com?secret=ABC&issuer=Bohol%20Dive&algorithm=SHA1&digits=6&period=30');

echo "\nTwo-factor accounts\n";
$u = new User();
check('off until confirmed', TwoFactor::enabled($u), false);
$secret = Totp::secret();
$codes = TwoFactor::enable($u, $secret, Totp::step() - 1);
check('enable: 8 recovery codes like abcde-12345, stored only as hashes', [count($codes), (bool) preg_match('/^[a-z2-9]{5}-[a-z2-9]{5}$/', $codes[0]), in_array($codes[0], $u->two_factor_recovery_codes, true), $u->two_factor_recovery_codes[0] === TwoFactor::hash($codes[0])], [8, true, false, true]);
check('on', TwoFactor::enabled($u), true);
$now = Totp::code($secret);
check('the app code works once', [TwoFactor::verify($u, $now), TwoFactor::verify($u, $now)], ['app', null]);
check('wrong codes fail', [TwoFactor::verify($u, '000000') === null || TwoFactor::verify($u, '000000') === 'app', TwoFactor::verify($u, 'nope')], [true, null]);
check('a recovery code works once, typed in capitals without the dash', [TwoFactor::verify($u, strtoupper(str_replace('-', '', $codes[2]))), TwoFactor::verify($u, $codes[2]), TwoFactor::recoveryCodesLeft($u)], ['recovery', null, 7]);
$new = TwoFactor::regenerateRecoveryCodes($u);
check('new recovery codes replace the old ones', [TwoFactor::verify($u, $codes[0]), TwoFactor::verify($u, $new[0]), TwoFactor::recoveryCodesLeft($u)], [null, 'recovery', 7]);
TwoFactor::disable($u);
check('disable clears everything', [TwoFactor::enabled($u), $u->two_factor_secret, $u->two_factor_recovery_codes, TwoFactor::verify($u, Totp::code($secret))], [false, null, null, null]);
check('events', array_values(array_unique(Hook::$events)), ['auth:two_factor_enabled', 'auth:two_factor_recovery_used', 'auth:two_factor_disabled']);

echo "\nRequired roles\n";
Setting::$v['two_factor_roles'] = ['administrator', 'editor'];
$admin = new User(); $admin->role = 'administrator';
$sub = new User(); $sub->role = 'subscriber';
check('required for ticked roles only', [TwoFactor::required($admin), TwoFactor::required($sub), TwoFactor::required(null)], [true, false, false]);
check('must set up until it is on', [TwoFactor::mustSetUp($admin), TwoFactor::enable($admin, Totp::secret(), 0) !== [] && ! TwoFactor::mustSetUp($admin)], [true, true]);
Hook::modify('auth:two_factor_required', fn ($req, $user) => $req || $user->role === 'subscriber');
check('extensions can require it too', TwoFactor::required($sub), true);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
