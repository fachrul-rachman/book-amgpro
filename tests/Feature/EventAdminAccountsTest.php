<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->admin = User::factory()->mainAdmin()->create();
    $this->actingAs($this->admin);
});

/** @param  array<string, mixed>  $overrides */
function accountInput(array $overrides = []): array
{
    return ['name' => 'Siti Petugas', 'phone' => '0812-9999-0001', 'password' => 'sandi-petugas-123', 'password_confirmation' => 'sandi-petugas-123', ...$overrides];
}

describe('access', function () {
    it('is for the Main Admin only', function () {
        $target = User::factory()->eventAdmin()->create();
        auth()->logout();

        $requests = [
            ['get', '/admin/accounts'], ['get', '/admin/accounts/create'], ['post', '/admin/accounts'],
            ['get', "/admin/accounts/{$target->id}/edit"], ['put', "/admin/accounts/{$target->id}"],
            ['post', "/admin/accounts/{$target->id}/deactivate"], ['post', "/admin/accounts/{$target->id}/reactivate"],
        ];

        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }

        $this->actingAs(User::factory()->eventAdmin()->create());
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
        }
        expect($target->fresh()->is_active)->toBeTrue();
    });

    it('never lists or touches Main Admin accounts', function () {
        $other = User::factory()->mainAdmin()->create();

        $this->get('/admin/accounts')->assertInertia(fn ($page) => $page->has('accounts', 0));
        $this->get("/admin/accounts/{$other->id}/edit")->assertNotFound();
        $this->put("/admin/accounts/{$other->id}", accountInput(['phone' => '081299990002']))->assertNotFound();
        $this->post("/admin/accounts/{$other->id}/deactivate")->assertNotFound();
        expect($other->fresh()->is_active)->toBeTrue();
    });
});

describe('create', function () {
    it('makes an Event Admin with a hashed password and canonical phone, and audits it without the password', function () {
        $this->post('/admin/accounts', accountInput())->assertRedirect('/admin/accounts')->assertSessionHasNoErrors();

        $account = User::where('phone', '6281299990001')->sole();
        expect($account->role)->toBe(Role::EventAdmin)->and($account->is_active)->toBeTrue()
            ->and(Hash::check('sandi-petugas-123', $account->password))->toBeTrue()->and($account->password)->not->toBe('sandi-petugas-123');
        $log = AuditLog::where('action', 'user.created')->sole();
        expect($log->actor_id)->toBe($this->admin->id)->and(json_encode($log->changes))->not->toContain('sandi-petugas');
    });

    it('lists accounts with the phone in local form', function () {
        User::factory()->eventAdmin()->create(['name' => 'Budi', 'phone' => '6281234567890']);

        $this->get('/admin/accounts')->assertInertia(fn ($page) => $page->where('accounts.0.name', 'Budi')->where('accounts.0.phone', '081234567890')->where('accounts.0.is_active', true));
    });

    it('rejects bad input', function (array $override, string $field) {
        User::factory()->eventAdmin()->create(['phone' => '6281299990009']);

        $this->post('/admin/accounts', accountInput($override))->assertSessionHasErrors($field);

        expect(User::where('role', 'event_admin')->count())->toBe(1);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'bad phone' => [['phone' => '12345'], 'phone'],
        'phone already used (other format)' => [['phone' => '+62 812-9999-0009'], 'phone'],
        'short password' => [['password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
        'passwords differ' => [['password_confirmation' => 'beda-sekali-123'], 'password'],
        'no password' => [['password' => '', 'password_confirmation' => ''], 'password'],
    ]);
});

describe('edit', function () {
    it('changes name and phone and keeps the password when it is left blank', function () {
        $account = User::factory()->eventAdmin()->create(['phone' => '6281299990003']);
        $oldHash = $account->password;

        $this->put("/admin/accounts/{$account->id}", ['name' => 'Nama Baru', 'phone' => '081299990004', 'password' => '', 'password_confirmation' => ''])
            ->assertRedirect('/admin/accounts')->assertSessionHasNoErrors();

        $fresh = $account->fresh();
        expect($fresh->name)->toBe('Nama Baru')->and($fresh->phone)->toBe('6281299990004')->and($fresh->password)->toBe($oldHash);
        expect(AuditLog::where('action', 'user.updated')->sole()->changes)->toBe(['changed' => ['name', 'phone']]);
    });

    it('accepts keeping the same phone number', function () {
        $account = User::factory()->eventAdmin()->create(['phone' => '6281299990003']);

        $this->put("/admin/accounts/{$account->id}", ['name' => 'Sama', 'phone' => '081299990003'])->assertSessionHasNoErrors();
    });

    it('sets a new password and signs the person out everywhere', function () {
        $account = User::factory()->eventAdmin()->create(['phone' => '6281299990003']);

        $this->put("/admin/accounts/{$account->id}", ['name' => $account->name, 'phone' => '081299990003', 'password' => 'sandi-baru-1234', 'password_confirmation' => 'sandi-baru-1234'])
            ->assertSessionHasNoErrors();

        expect(Hash::check('sandi-baru-1234', $account->fresh()->password))->toBeTrue();
        expect(AuditLog::where('action', 'user.updated')->sole()->changes)->toBe(['changed' => ['password']]);

        $this->post('/logout');
        $this->post('/login', ['phone' => '081299990003', 'password' => 'sandi-baru-1234'])->assertRedirect('/checkin');
    });
});

describe('deactivate and reactivate', function () {
    it('cuts access at once, including a session that is open right now', function () {
        $account = User::factory()->eventAdmin()->create(['phone' => '6281299990005']);
        $this->post('/logout');
        $this->post('/login', ['phone' => '081299990005', 'password' => 'password-12345']);
        $this->get('/checkin')->assertOk();
        DB::table('sessions')->insert(['id' => 'sesi-lain', 'user_id' => $account->id, 'payload' => 'x', 'last_activity' => time()]);

        $this->actingAs($this->admin)->post("/admin/accounts/{$account->id}/deactivate")->assertSessionHas('status');

        expect($account->fresh()->is_active)->toBeFalse()->and(DB::table('sessions')->where('user_id', $account->id)->count())->toBe(0);
        app('auth')->forgetGuards();
        $this->post('/logout');
        $this->post('/login', ['phone' => '081299990005', 'password' => 'password-12345'])->assertSessionHasErrors('phone');
        expect(AuditLog::where('action', 'user.deactivated')->count())->toBe(1);
    });

    it('lets the account back in once reactivated', function () {
        $account = User::factory()->eventAdmin()->inactive()->create(['phone' => '6281299990006']);

        $this->post("/admin/accounts/{$account->id}/reactivate")->assertSessionHas('status');
        $this->post('/logout');

        $this->post('/login', ['phone' => '081299990006', 'password' => 'password-12345'])->assertRedirect('/checkin');
        expect(AuditLog::where('action', 'user.reactivated')->count())->toBe(1);
    });

    it('keeps the account and its history: there is no delete', function () {
        $account = User::factory()->eventAdmin()->create();

        $this->delete("/admin/accounts/{$account->id}")->assertStatus(405);
        expect(User::find($account->id))->not->toBeNull();
    });
});
