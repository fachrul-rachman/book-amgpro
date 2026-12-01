<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => RateLimiter::clear('login-ip|127.0.0.1'));

it('logs in each role and sends it to its own home', function (string $state, string $home) {
    $user = User::factory()->$state()->create(['phone' => '6281234567890']);

    $this->post('/login', ['phone' => '0812-3456-7890', 'password' => 'password-12345'])
        ->assertRedirect($home);

    $this->assertAuthenticatedAs($user);
})->with([
    'main admin' => ['mainAdmin', '/admin'],
    'event admin' => ['eventAdmin', '/checkin'],
]);

it('regenerates the session id on login', function () {
    User::factory()->create(['phone' => '6281234567890']);
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['phone' => '081234567890', 'password' => 'password-12345']);

    expect(session()->getId())->not->toBe($before);
});

it('gives the same generic error for wrong password, unknown phone and inactive account', function (array $attempt) {
    User::factory()->create(['phone' => '6281234567890']);
    User::factory()->inactive()->create(['phone' => '6289999999999']);

    $this->from('/login')->post('/login', $attempt)
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['phone' => 'Nomor telepon atau kata sandi salah.']);

    $this->assertGuest();
})->with([
    'wrong password' => [['phone' => '081234567890', 'password' => 'salah-salah-1']],
    'unknown phone' => [['phone' => '081111111111', 'password' => 'password-12345']],
    'inactive account' => [['phone' => '089999999999', 'password' => 'password-12345']],
    'not a phone number' => [['phone' => 'abc', 'password' => 'password-12345']],
]);

it('throttles repeated failures per phone and then blocks even the right password', function () {
    User::factory()->create(['phone' => '6281234567890']);

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['phone' => '081234567890', 'password' => 'salah-salah-1']);
    }

    $this->post('/login', ['phone' => '081234567890', 'password' => 'password-12345'])
        ->assertSessionHasErrors('phone');

    $this->assertGuest();
    expect(session('errors')->first('phone'))->toStartWith('Terlalu banyak percobaan');
});

it('logs out', function () {
    $this->actingAs(User::factory()->mainAdmin()->create())
        ->post('/logout')
        ->assertRedirect('/login');

    $this->assertGuest();
});

it('cuts off an existing session as soon as the account is deactivated', function () {
    $user = User::factory()->mainAdmin()->create();
    $this->actingAs($user)->get('/admin')->assertOk();

    User::whereKey($user->id)->update(['is_active' => false]);
    app('auth')->forgetGuards(); // a real next request would load the user afresh

    $this->get('/admin')->assertRedirect('/login');
    $this->assertGuest();
});

it('signs out other sessions when the password changes', function () {
    $user = User::factory()->mainAdmin()->create(['phone' => '6281234567890']);
    $this->post('/login', ['phone' => '081234567890', 'password' => 'password-12345']);
    $this->get('/admin')->assertOk();

    User::whereKey($user->id)->first()->update(['password' => 'password-baru-12345']);
    app('auth')->forgetGuards();

    $this->get('/admin')->assertRedirect('/login');
});

it('keeps logged-in users away from the login page', function () {
    $this->actingAs(User::factory()->eventAdmin()->create())
        ->get('/login')
        ->assertRedirect('/checkin');
});
