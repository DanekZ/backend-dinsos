<?php

use App\Enums\UserRole;

it('exposes a penerima case with value penerima', function () {
    expect(UserRole::penerima->value)->toBe('penerima');
});

it('can be resolved from the string penerima', function () {
    expect(UserRole::from('penerima'))->toBe(UserRole::penerima);
});

it('still exposes the existing staff cases', function () {
    expect(UserRole::admin->value)->toBe('admin')
        ->and(UserRole::operator->value)->toBe('operator')
        ->and(UserRole::viewer->value)->toBe('viewer');
});

it('reports penerima as a non-staff role', function () {
    expect(UserRole::penerima->isStaff())->toBeFalse()
        ->and(UserRole::operator->isStaff())->toBeTrue();
});
