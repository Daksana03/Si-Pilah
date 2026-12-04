<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('warga can log in with email and password', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    $this->post('/login', [
        'email' => $warga->email,
        'password' => 'password',
    ])->assertRedirect('/warga/dashboard');

    $this->assertAuthenticatedAs($warga);
});

test('login attempts are rate limited to five per minute', function () {
    $warga = User::factory()->create(['role' => 'warga']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', [
            'email' => $warga->email,
            'password' => 'kata-sandi-salah',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/login', [
        'email' => $warga->email,
        'password' => 'kata-sandi-salah',
    ])->assertStatus(429);

    $this->assertGuest();
});
