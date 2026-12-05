<?php

namespace Tests\Feature\Auth;

use App\Audit\Audit;
use App\Livewire\Admin\AuditLog as AuditLogPage;
use App\Livewire\Admin\SingleSignOn;
use App\Livewire\Admin\Users;
use App\Mail\SignInCode;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\SsoProvider;
use App\Models\User;
use App\Server\SecurityPolicy;
use App\Sso\SsoSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Passkeys and codes by email as second factors, and the audit log of sign-ins and changes.
 */
class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function withPasskey(User $user, string $credentialId = 'Y3JlZGVudGlhbC1qYW5l'): User
    {
        $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => $credentialId, 'credential' => ['publicKey' => 'x']]);

        return $user;
    }

    public function test_a_password_is_followed_by_a_passkey_of_the_same_account(): void
    {
        $jane = $this->withPasskey(User::factory()->create());
        $this->withPasskey(User::factory()->create(), 'Y3JlZGVudGlhbC1qb2hu');

        $this->post('/login', ['email' => $jane->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->get(route('two-factor.login'))->assertOk()->assertViewHas('methods', ['passkey'])->assertSee('Use a passkey or a security key')
            // A passkey alone: no separator before a form that is not there.
            ->assertDontSee('Or continue with email');

        $options = $this->getJson(route('two-factor.passkey.options'))->assertOk()->json('options');
        $this->assertSame(['Y3JlZGVudGlhbC1qYW5l'], array_column($options['allowCredentials'], 'id'));

        $this->postJson(route('two-factor.passkey'), ['credential' => ['id' => 'bm9wZQ', 'rawId' => 'bm9wZQ', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'e30', 'authenticatorData' => 'AA', 'signature' => 'AA']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credential');
        $this->assertGuest();
    }

    public function test_the_passkey_step_needs_the_password_first(): void
    {
        $this->getJson(route('two-factor.passkey.options'))->assertStatus(409);
        $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    }

    public function test_the_authenticator_app_offers_the_code_by_email_too(): void
    {
        Mail::fake();
        $jane = User::factory()->withTwoFactor()->create(['email' => 'jane@example.org', 'email_two_factor_at' => now()]);

        $this->post('/login', ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->get(route('two-factor.login'))->assertViewHas('methods', ['app', 'email'])->assertSee('Send me a code by email instead');

        $this->post(route('email-code.resend'))->assertRedirect(route('email-code.show'));
        $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->sole()->code])->assertRedirect('/projects');
        $this->assertAuthenticatedAs($jane);
    }

    public function test_codes_by_email_are_switched_on_with_a_code_and_then_asked_after_the_password(): void
    {
        Mail::fake();
        $jane = User::factory()->create(['email' => 'jane@example.org']);

        $this->actingAs($jane);
        Livewire::test('pages::settings.security')
            ->call('sendEmailCode')
            ->assertSet('emailCodePending', true)
            ->set('emailCode', '000000')
            ->call('enableEmailCodes')
            ->assertHasErrors('emailCode')
            ->set('emailCode', Mail::sent(SignInCode::class)->last()->code)
            ->call('enableEmailCodes')
            ->assertSet('emailCodesEnabled', true);
        $this->assertTrue($jane->fresh()->usesEmailCodes());
        $this->post('/logout');

        $this->post('/login', ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect(route('email-code.show'));
        $this->get(route('email-code.show'))->assertOk()->assertSee('j•••@example.org');

        $this->post(route('email-code.store'), ['code' => 'nope'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->last()->code])->assertRedirect('/projects');
        $this->assertAuthenticatedAs($jane);
        $this->assertSame(['auth.two-factor-enabled', 'auth.two-factor-failed'], AuditLog::query()->where('event', 'like', 'auth.two-factor-%')->orderBy('id')->pluck('event')->all());
    }

    public function test_any_second_factor_meets_the_required_two_factor(): void
    {
        app(SecurityPolicy::class)->setTwoFactor(SecurityPolicy::ALL);
        $jane = User::factory()->create();

        $this->actingAs($jane)->get('/projects')->assertRedirect(route('security.edit'));

        $jane->forceFill(['email_two_factor_at' => now()])->save();
        $this->get('/projects')->assertOk();

        // The last second factor stays while two-factor is required.
        Livewire::test('pages::settings.security')->call('disableEmailCodes')->assertSet('emailCodesEnabled', true);
        $this->assertTrue($jane->fresh()->usesEmailCodes());

        $this->withPasskey($jane);
        Livewire::test('pages::settings.security')->call('disableEmailCodes')->assertSet('emailCodesEnabled', false);
    }

    public function test_resetting_access_removes_every_second_factor(): void
    {
        $jane = $this->withPasskey(User::factory()->withTwoFactor()->create(['email_two_factor_at' => now()]));

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(Users::class)->call('resetPassword', $jane->uuid);

        $jane->refresh();
        $this->assertFalse($jane->hasSecondFactor());
        $this->assertSame(1, AuditLog::query()->where('event', 'users.access-reset')->count());
    }

    public function test_the_audit_log_records_sign_ins_failures_and_changes(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@example.org']);
        $jane = User::factory()->create(['email' => 'jane@example.org']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => 'jane@example.org', 'password' => 'wrong']);
        $this->post('/login', ['email' => 'jane@example.org', 'password' => 'password']);

        $failed = AuditLog::query()->where('event', 'auth.failed')->sole();
        $this->assertSame('jane@example.org', $failed->subject_label);
        $this->assertSame('203.0.113.9', $failed->ip_address);
        $this->assertSame((string) $jane->id, AuditLog::query()->where('event', 'auth.login')->sole()->actor_id);

        $this->actingAs($admin);
        Project::factory()->create(['name' => 'Client site']);
        $created = AuditLog::query()->where('event', 'projects.created')->sole();
        $this->assertSame('admin@example.org', $created->actor_label);
        $this->assertSame('Client site', $created->subject_label);

        Livewire::test(AuditLogPage::class)
            ->set('event', 'auth.failed')
            ->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1)
            ->set('event', '')
            ->set('person', (string) $jane->id)
            ->assertViewHas('entries', fn ($entries): bool => $entries->pluck('event')->contains('auth.login') && ! $entries->pluck('event')->contains('projects.created'));

        $csv = $this->get(route('admin.audit.export', ['event' => 'auth.failed']))->assertOk()->streamedContent();
        $this->assertStringContainsString('auth.failed', $csv);
        $this->assertStringNotContainsString('auth.login', $csv);
        $this->assertSame(1, AuditLog::query()->where('event', 'audit.exported')->count());
    }

    public function test_only_administrators_see_the_audit_log_and_single_sign_on(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.audit'))->assertForbidden();
        $this->get(route('admin.audit.export'))->assertForbidden();
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('admin.sso'))->assertForbidden();
    }

    public function test_entries_older_than_the_retention_are_pruned_and_addresses_can_be_shortened(): void
    {
        config(['audit.retention_days' => 30, 'audit.mask_ip' => true]);
        $jane = User::factory()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => $jane->email, 'password' => 'wrong']);
        $this->assertSame('203.0.113.0', AuditLog::query()->sole()->ip_address);

        AuditLog::query()->update(['created_at' => now()->subDays(31)]);
        Audit::access('auth.login', $jane);

        $this->artisan('model:prune', ['--model' => [AuditLog::class]])->assertSuccessful();
        $this->assertSame(['auth.login'], AuditLog::query()->pluck('event')->all());
    }

    public function test_a_deleted_account_keeps_its_history_but_not_who_it_was(): void
    {
        $jane = User::factory()->create(['email' => 'jane@example.org']);
        Audit::access('auth.login', $jane);

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(Users::class)->call('remove', $jane->uuid);

        $this->assertSame(0, AuditLog::query()->where('actor_label', 'jane@example.org')->orWhere('subject_label', 'jane@example.org')->count());
        $this->assertStringStartsWith('Deleted account #', AuditLog::query()->where('event', 'auth.login')->sole()->actor_label);
    }

    public function test_single_sign_on_is_set_up_by_an_administrator(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('admin.sso'))->assertOk()->assertSee('No provider yet');

        Livewire::test(SingleSignOn::class)
            ->call('create')
            ->assertSet('form.preset', 'checkin')
            ->assertSet('form.role_claim', 'roles')
            ->set('form.issuer', 'https://checkin.example.org')
            ->set('form.client_id', 'studio')
            ->set('form.client_secret', 'secret')
            ->set('form.create_users', true)
            ->set('form.allowed_domains', 'agency.com, @Client.com')
            ->call('addRule')
            ->set('form.role_map.0.value', 'studio-admins')
            ->set('form.role_map.0.role', 'admin')
            ->call('addRule')
            ->set('form.role_map.1.value', 'clients')
            ->set('form.role_map.1.role', 'client')
            ->set('form.default_role', 'pm')
            ->call('save')
            ->assertHasNoErrors();

        $provider = SsoProvider::query()->sole();
        $this->assertSame(['checkin', 'studio', 'secret', ['agency.com', 'client.com'], 'pm', 'roles'], [$provider->slug, $provider->client_id, $provider->secret(), $provider->allowed_domains, $provider->default_role, $provider->role_claim]);
        $this->assertSame([['value' => 'studio-admins', 'role' => 'admin'], ['value' => 'clients', 'role' => 'client']], $provider->role_map);

        $created = AuditLog::query()->where('event', 'sso_providers.created')->sole();
        $this->assertArrayNotHasKey('client_secret', $created->properties['attributes']);

        $this->get(route('admin.sso'))->assertSee('https://checkin.example.org')->assertSee('/auth/sso/checkin/callback');

        // A role that Studio does not have, or an address with placeholders, is refused.
        Livewire::test(SingleSignOn::class)
            ->call('create')
            ->set('form.client_id', 'studio')
            ->set('form.issuer', 'https://{host}')
            ->call('addRule')
            ->set('form.role_map.0.value', 'x')
            ->set('form.role_map.0.role', 'owner')
            ->call('save')
            ->assertHasErrors(['form.issuer', 'form.role_map.0.role']);
    }

    public function test_single_sign_on_only_needs_a_provider_and_ends_with_the_last_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(SingleSignOn::class)->set('ssoOnly', true)->assertSet('ssoOnly', false);
        $this->assertFalse(SsoSettings::only());

        $provider = SsoProvider::factory()->create();
        $component = Livewire::test(SingleSignOn::class)->set('ssoOnly', true)->assertSet('ssoOnly', true);
        $this->assertTrue(SsoSettings::only());

        $component->call('remove', $provider->id)->assertSet('ssoOnly', false);
        $this->assertFalse(SsoSettings::only());
        $this->assertSame(['sso.only-enabled', 'sso.only-disabled'], AuditLog::query()->where('event', 'like', 'sso.only-%')->orderBy('id')->pluck('event')->all());
    }

    public function test_a_session_from_a_provider_that_answers_for_the_second_factor_is_not_sent_to_set_one_up(): void
    {
        app(SecurityPolicy::class)->setTwoFactor(SecurityPolicy::ALL);
        $jane = User::factory()->create();

        $this->actingAs($jane)
            ->withSession(['auth.sso' => ['user_id' => $jane->id, 'provider' => 'acme', 'name' => 'Acme', 'trusted_second_factor' => true, 'id_token' => null]])
            ->get('/projects')
            ->assertOk();
    }
}
