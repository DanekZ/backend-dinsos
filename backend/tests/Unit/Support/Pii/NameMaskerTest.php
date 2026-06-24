<?php

use App\Support\Pii\NameMasker;

it('masks a two-word name', function () {
    expect(NameMasker::mask('Budi Santoso'))->toBe('B*** S***');
});

it('masks a single-word name', function () {
    expect(NameMasker::mask('Budi'))->toBe('B***');
});

it('masks a three-word name', function () {
    expect(NameMasker::mask('Siti Aminah Rahayu'))->toBe('S*** A*** R***');
});

it('returns empty string for null', function () {
    expect(NameMasker::mask(null))->toBe('');
});

it('returns empty string for empty string', function () {
    expect(NameMasker::mask(''))->toBe('');
});

it('returns empty string for whitespace-only input', function () {
    expect(NameMasker::mask('   '))->toBe('');
});

it('collapses multiple internal spaces', function () {
    expect(NameMasker::mask('Budi    Santoso'))->toBe('B*** S***');
});

it('trims leading and trailing whitespace', function () {
    expect(NameMasker::mask('  Budi Santoso  '))->toBe('B*** S***');
});
