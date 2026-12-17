<?php
declare(strict_types=1);

/**
 * Ed25519 signature verification (RFC 8032, section 5.1.7) in plain PHP + bcmath.
 * Only used when ext-sodium is missing (XAMPP for Mac and some shared hosts ship without it).
 * Verify-only: no secret keys are handled here, so timing differences do not leak anything.
 */

function ashwa_ed25519_available(): bool
{
    return function_exists('bcmul') && function_exists('bcpowmod');
}

function ashwa_ed25519_verify(string $sig, string $msg, string $pk): bool
{
    if (strlen($sig) !== 64 || strlen($pk) !== 32 || !ashwa_ed25519_available()) {
        return false;
    }
    $scale = bcscale(0); // integer math only; restore whatever the caller had
    try {
        return ashwa_ed25519_verify_int($sig, $msg, $pk);
    } finally {
        bcscale($scale);
    }
}

function ashwa_ed25519_verify_int(string $sig, string $msg, string $pk): bool
{
    $c = ashwa_ed25519_consts();
    $A = ashwa_ed25519_decompress($pk, $c);
    $Rs = substr($sig, 0, 32);
    $R = ashwa_ed25519_decompress($Rs, $c);
    if ($A === null || $R === null) {
        return false;
    }
    $s = ashwa_ed25519_le_int(substr($sig, 32));
    if (bccomp($s, $c['q']) >= 0) {
        return false; // non-canonical S
    }
    $h = bcmod(ashwa_ed25519_le_int(hash('sha512', $Rs . $pk . $msg, true)), $c['q']);
    $sB = ashwa_ed25519_mul($s, $c['G'], $c);
    $hA = ashwa_ed25519_mul($h, $A, $c);
    return ashwa_ed25519_equal($sB, ashwa_ed25519_add($R, $hA, $c), $c);
}

/** @return array{p:string,q:string,d:string,sqrtm1:string,G:array} */
function ashwa_ed25519_consts(): array
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $p = bcsub(bcpow('2', '255'), '19');
    $c = [
        'p' => $p,
        'q' => bcadd(bcpow('2', '252'), '27742317777372353535851937790883648493'),
    ];
    $c['d'] = ashwa_ed25519_mod(bcmul('-121665', ashwa_ed25519_inv('121666', $p)), $p);
    $c['sqrtm1'] = bcpowmod('2', bcdiv(bcsub($p, '1'), '4', 0), $p);
    $gy = ashwa_ed25519_mod(bcmul('4', ashwa_ed25519_inv('5', $p)), $p);
    $gx = ashwa_ed25519_recover_x($gy, 0, $c);
    $c['G'] = [$gx, $gy, '1', ashwa_ed25519_mod(bcmul($gx, $gy), $p)];
    return $c;
}

function ashwa_ed25519_mod(string $x, string $m): string
{
    $r = bcmod($x, $m);
    return str_starts_with($r, '-') ? bcadd($r, $m) : $r;
}

function ashwa_ed25519_inv(string $x, string $p): string
{
    return bcpowmod($x, bcsub($p, '2'), $p);
}

function ashwa_ed25519_le_int(string $bytes): string
{
    $n = '0';
    for ($i = strlen($bytes) - 1; $i >= 0; $i--) {
        $n = bcadd(bcmul($n, '256'), (string)ord($bytes[$i]));
    }
    return $n;
}

function ashwa_ed25519_recover_x(string $y, int $sign, array $c): ?string
{
    $p = $c['p'];
    if (bccomp($y, $p) >= 0) {
        return null;
    }
    $yy = bcmul($y, $y);
    $x2 = ashwa_ed25519_mod(bcmul(bcsub($yy, '1'), ashwa_ed25519_inv(ashwa_ed25519_mod(bcadd(bcmul($c['d'], $yy), '1'), $p), $p)), $p);
    if ($x2 === '0') {
        return $sign ? null : '0';
    }
    $x = bcpowmod($x2, bcdiv(bcadd($p, '3'), '8', 0), $p);
    if (ashwa_ed25519_mod(bcsub(bcmul($x, $x), $x2), $p) !== '0') {
        $x = ashwa_ed25519_mod(bcmul($x, $c['sqrtm1']), $p);
    }
    if (ashwa_ed25519_mod(bcsub(bcmul($x, $x), $x2), $p) !== '0') {
        return null;
    }
    if ((int)bcmod($x, '2') !== $sign) {
        $x = bcsub($p, $x);
    }
    return $x;
}

function ashwa_ed25519_decompress(string $s, array $c): ?array
{
    $bytes = $s;
    $sign = (ord($bytes[31]) >> 7) & 1;
    $bytes[31] = chr(ord($bytes[31]) & 0x7f);
    $y = ashwa_ed25519_le_int($bytes);
    $x = ashwa_ed25519_recover_x($y, $sign, $c);
    if ($x === null) {
        return null;
    }
    return [$x, $y, '1', ashwa_ed25519_mod(bcmul($x, $y), $c['p'])];
}

/** Extended twisted Edwards point addition (add-2008-hwcd-3). */
function ashwa_ed25519_add(array $P, array $Q, array $c): array
{
    $p = $c['p'];
    $A = ashwa_ed25519_mod(bcmul(bcsub($P[1], $P[0]), bcsub($Q[1], $Q[0])), $p);
    $B = ashwa_ed25519_mod(bcmul(bcadd($P[1], $P[0]), bcadd($Q[1], $Q[0])), $p);
    $C = ashwa_ed25519_mod(bcmul(bcmul('2', $P[3]), bcmul($Q[3], $c['d'])), $p);
    $D = ashwa_ed25519_mod(bcmul(bcmul('2', $P[2]), $Q[2]), $p);
    $E = bcsub($B, $A);
    $F = bcsub($D, $C);
    $G = bcadd($D, $C);
    $H = bcadd($B, $A);
    return [
        ashwa_ed25519_mod(bcmul($E, $F), $p),
        ashwa_ed25519_mod(bcmul($G, $H), $p),
        ashwa_ed25519_mod(bcmul($F, $G), $p),
        ashwa_ed25519_mod(bcmul($E, $H), $p),
    ];
}

function ashwa_ed25519_mul(string $s, array $P, array $c): array
{
    $Q = ['0', '1', '1', '0'];
    while (bccomp($s, '0') > 0) {
        if (bcmod($s, '2') === '1') {
            $Q = ashwa_ed25519_add($Q, $P, $c);
        }
        $P = ashwa_ed25519_add($P, $P, $c);
        $s = bcdiv($s, '2', 0);
    }
    return $Q;
}

function ashwa_ed25519_equal(array $P, array $Q, array $c): bool
{
    $p = $c['p'];
    return ashwa_ed25519_mod(bcsub(bcmul($P[0], $Q[2]), bcmul($Q[0], $P[2])), $p) === '0'
        && ashwa_ed25519_mod(bcsub(bcmul($P[1], $Q[2]), bcmul($Q[1], $P[2])), $p) === '0';
}
