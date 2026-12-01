<?php

use App\Models\User;

it('sends guests to the login page', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/admin', '/checkin']);

it('lets each role reach only its own area', function () {
    $main = User::factory()->mainAdmin()->create();
    $event = User::factory()->eventAdmin()->create();

    $this->actingAs($main)->get('/admin')->assertOk();
    $this->actingAs($main)->get('/checkin')->assertForbidden();

    $this->actingAs($event)->get('/checkin')->assertOk();
    $this->actingAs($event)->get('/admin')->assertForbidden();
});

it('serves the public page to everyone', function () {
    $this->get('/')->assertOk();
    $this->get('/up')->assertOk();
});

it('shares only id, name and role of the user with the frontend', function () {
    $user = User::factory()->mainAdmin()->create();

    $this->actingAs($user)->get('/admin')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'role' => 'main_admin']));
});
