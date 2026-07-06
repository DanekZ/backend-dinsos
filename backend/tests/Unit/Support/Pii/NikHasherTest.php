<?php

use App\Support\Pii\NikHasher;

beforeEach(function () {
    config(['dinsos.pii_pepper' => 'test-pepper']);
});

it('is deterministic: same input yields same hash', function () {
    $nik = '6474010101900001';

    expect(NikHasher::hash($nik))->toBe(NikHasher::hash($nik));
});

it('produces a different hash when the pepper changes', function () {
    $nik = '6474010101900001';

    config(['dinsos.pii_pepper' => 'test-pepper']);
    $a = NikHasher::hash($nik);

    config(['dinsos.pii_pepper' => 'other-pepper']);
    $b = NikHasher::hash($nik);

    expect($a)->not->toBe($b);
});

it('outputs a 64-character lowercase hex string', function () {
    $hash = NikHasher::hash('6474010101900001');

    expect($hash)->toHaveLength(64);
    expect($hash)->toMatch('/^[0-9a-f]{64}$/');
});

it('produces distinct hashes for distinct NIKs', function () {
    $a = NikHasher::hash('6474010101900001');
    $b = NikHasher::hash('6474010101900002');

    expect($a)->not->toBe($b);
});

it('matches a known HMAC-SHA256 value for a fixed pepper and nik', function () {
    config(['dinsos.pii_pepper' => 'test-pepper']);

    $expected = hash_hmac('sha256', '6474010101900001', 'test-pepper');

    expect(NikHasher::hash('6474010101900001'))->toBe($expected);
});

it('fails fast when the PII pepper is empty', function () {
    config(['dinsos.pii_pepper' => '']);

    expect(fn () => NikHasher::hash('6474010101900001'))
        ->toThrow(RuntimeException::class, 'DINSOS_PII_PEPPER tidak dikonfigurasi.');
});
