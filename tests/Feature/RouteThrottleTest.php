<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

$signIn = ['email' => 'nobody@example.com', 'password' => 'wrong-password'];

it('does not let page views use up the sign-ups and sign-ins allowed per minute', function () use ($signIn) {
    foreach (range(1, 12) as $_) {
        $this->postJson('/api/v1/public/analytics/events', ['events' => [['event' => 'page_view', 'path' => '/']]])->assertNoContent();
    }

    $this->postJson('/api/auth/login', $signIn)->assertUnprocessable()->assertHeader('X-RateLimit-Remaining', 9);
    $this->postJson('/api/auth/register', [])->assertUnprocessable()->assertHeader('X-RateLimit-Remaining', 9);
});

it('still stops repeated sign-in attempts', function () use ($signIn) {
    foreach (range(1, 10) as $_) {
        $this->postJson('/api/auth/login', $signIn)->assertUnprocessable();
    }

    $this->postJson('/api/auth/login', $signIn)->assertTooManyRequests();
    $this->postJson('/api/auth/register', [])->assertUnprocessable();
});

it('counts guesses at different booking codes together', function () {
    foreach (range(1, 20) as $n) {
        $this->postJson("/api/public/bookings/GUESS{$n}/verify", ['otp' => '1234']);
    }

    $this->postJson('/api/public/bookings/GUESS21/verify', ['otp' => '1234'])->assertTooManyRequests();
});
