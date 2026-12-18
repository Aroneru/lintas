<?php

use App\Models\User;

// Accounts are created by a super admin, so nobody can sign up.

it('has no registration page', function () {
    $this->get('/register')->assertNotFound();
});

it('does not create an account from a registration request', function () {
    $this->post('/register', [
        'name' => 'Tamu',
        'email' => 'tamu@example.test',
        'password' => 'kata-sandi-panjang',
        'password_confirmation' => 'kata-sandi-panjang',
    ])->assertNotFound();

    expect(User::count())->toBe(0);
});
