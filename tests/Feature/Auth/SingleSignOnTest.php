<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Mail\SignInCode;
use App\Models\AuditLog;
use App\Models\SsoIdentity;
use App\Models\SsoProvider;
use App\Models\User;
use App\Sso\SsoSettings;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\FakeIdentityProvider;
use Tests\TestCase;

/**
 * Sign-in through an OpenID Connect provider, against a fake one that enforces PKCE and signs its
 * ID tokens with a real key.
 */
class SingleSignOnTest extends TestCase
{
    use RefreshDatabase;

    private FakeIdentityProvider $idp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->idp = FakeIdentityProvider::start();
    }

    private function provider(array $attributes = []): SsoProvider
    {
        return SsoProvider::factory()->create(['slug' => 'acme', 'name' => 'Acme ID', ...$attributes]);
    }

    /**
     * Goes to the provider and comes back, as the browser would.
     */
    private function signInThrough(SsoProvider $provider): TestResponse
    {
        $redirect = $this->get("/auth/sso/{$provider->slug}")->assertRedirectContains(FakeIdentityProvider::ISSUER.'/authorize');
        $this->idp->receive((string) $redirect->headers->get('Location'));

        return $this->get("/auth/sso/{$provider->slug}/callback?".http_build_query(['code' => 'code-1', 'state' => $this->idp->state()]));
    }

    private function assertRefused(TestResponse $response, string $reason, ?string $target = null): void
    {
        $response->assertRedirect($target ?? route('login'))->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertLoggedFailure($reason);
    }

    private function assertLoggedFailure(string $reason): void
    {
        $this->assertTrue(
            AuditLog::query()->where('event', 'auth.sso-failed')->get()->contains(fn (AuditLog $entry): bool => ($entry->properties['reason'] ?? null) === $reason),
            "No audit entry for the refused sign-in ({$reason}).",
        );
    }

    public function test_the_sign_in_page_offers_the_enabled_providers(): void
    {
        $this->provider();
        SsoProvider::factory()->disabled()->create(['slug' => 'old', 'name' => 'Old directory']);

        $this->get('/login')->assertOk()
            ->assertViewHas('providers', fn ($providers): bool => $providers->pluck('slug')->all() === ['acme'])
            ->assertViewHas('ssoOnly', false)
            ->assertViewHas('passwordSignIn', true)
            ->assertSee('Continue with Acme ID');

        $this->get('/auth/sso/old')->assertNotFound();
        $this->get('/auth/sso/unknown')->assertNotFound();
    }

    public function test_the_browser_is_sent_to_the_provider_with_pkce_state_and_nonce(): void
    {
        $provider = $this->provider(['scopes' => 'openid email groups']);

        $redirect = $this->get('/auth/sso/acme');
        $query = $this->idp->receive((string) $redirect->headers->get('Location'));

        $this->assertStringStartsWith(FakeIdentityProvider::ISSUER.'/authorize?', (string) $redirect->headers->get('Location'));
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('studio', $query['client_id']);
        $this->assertSame($provider->callbackUrl(), $query['redirect_uri']);
        $this->assertStringEndsWith('/auth/sso/acme/callback', $query['redirect_uri']);
        $this->assertSame('openid email groups', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(43, strlen($query['code_challenge']));
        $this->assertGreaterThanOrEqual(32, strlen($query['state']));
        $this->assertGreaterThanOrEqual(32, strlen($query['nonce']));
        $this->assertNotSame($query['state'], $query['nonce']);
    }

    public function test_a_person_with_an_account_signs_in_and_is_tied_to_the_provider_by_verified_email(): void
    {
        $user = User::factory()->create(['email' => 'Ada@Example.com']);
        $provider = $this->provider();

        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);

        $identity = SsoIdentity::query()->sole();
        $this->assertSame([$user->id, 'acme', 'subject-ada', 'ada@example.com'], [$identity->user_id, $identity->provider, $identity->subject, $identity->email]);

        // The code was traded with the PKCE verifier and the client's secret, sent in the form.
        $this->assertCount(1, $this->idp->tokenRequests);
        $this->assertSame('authorization_code', $this->idp->tokenRequests[0]['grant_type']);
        $this->assertSame('code-1', $this->idp->tokenRequests[0]['code']);
        $this->assertSame('provider-secret', $this->idp->tokenRequests[0]['client_secret']);
        $this->assertSame($provider->callbackUrl(), $this->idp->tokenRequests[0]['redirect_uri']);

        $this->assertSame(1, AuditLog::query()->where('event', 'auth.sso-linked')->where('subject_id', (string) $user->id)->count());
        $login = AuditLog::query()->where('event', 'auth.sso-login')->sole();
        $this->assertSame('acme', $login->properties['provider']);
        $this->assertSame((string) $user->id, $login->actor_id);
    }

    public function test_later_sign_ins_follow_the_subject_not_the_email(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $other = User::factory()->create(['email' => 'grace@example.com']);
        $provider = $this->provider();

        $this->signInThrough($provider);
        $this->post('/logout');

        // The provider now reports the address of another account for the same person.
        $this->idp->person['email'] = 'grace@example.com';
        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, SsoIdentity::query()->count());
        $this->assertSame(0, SsoIdentity::query()->where('user_id', $other->id)->count());
    }

    public function test_an_email_the_provider_does_not_vouch_for_finds_no_account(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->idp->person['email_verified'] = false;

        $this->assertRefused($this->signInThrough($this->provider()), 'no-verified-email');
        $this->assertSame(0, SsoIdentity::query()->count());
    }

    public function test_a_provider_trusted_for_its_addresses_does_not_need_the_verified_flag(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        unset($this->idp->person['email_verified']);

        $this->signInThrough($this->provider(['trust_email' => true]))->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
    }

    public function test_someone_without_an_account_is_refused_unless_the_provider_creates_accounts(): void
    {
        $this->assertRefused($this->signInThrough($this->provider()), 'no-account');
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_account_is_created_at_first_sign_in_as_a_base_user_by_default(): void
    {
        $this->signInThrough($this->provider(['create_users' => true]))->assertRedirect('/projects');

        $user = User::query()->where('email', 'ada@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_only_the_allowed_domains_get_in(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $provider = $this->provider(['create_users' => true, 'allowed_domains' => ['acme.test', 'Acme.org']]);

        $this->assertRefused($this->signInThrough($provider), 'domain-not-allowed');

        $this->idp->person = ['sub' => 'subject-grace', 'email' => 'Grace@ACME.org', 'email_verified' => true, 'name' => 'Grace'];
        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertSame('grace@acme.org', auth()->user()->email);
    }

    public function test_the_provider_creates_developers_unless_set_up_otherwise(): void
    {
        $this->signInThrough($this->provider(['create_users' => true]))->assertRedirect('/projects');
        $this->assertSame(UserRole::Dev, auth()->user()->role);
        $this->post('/logout');

        $this->idp->person = ['sub' => 'subject-grace', 'email' => 'grace@example.com', 'email_verified' => true, 'name' => 'Grace'];
        $this->signInThrough($this->provider(['slug' => 'clients', 'create_users' => true, 'default_role' => 'client']))->assertRedirect('/projects');
        $this->assertSame(UserRole::Client, auth()->user()->role);
    }

    public function test_the_roles_claim_chooses_the_role_and_the_first_rule_that_matches_wins(): void
    {
        // Checkin sends the roles of the person in this application in `roles`.
        $this->idp->person['roles'] = ['studio-pm', 'studio-admins'];
        $provider = $this->provider([
            'create_users' => true,
            'role_claim' => 'roles',
            'role_map' => [['value' => 'studio-admins', 'role' => 'admin'], ['value' => 'studio-pm', 'role' => 'pm']],
        ]);

        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertTrue(auth()->user()->isAdmin());
        $this->assertSame(1, AuditLog::query()->where('event', 'users.created-by-sso')->count());
    }

    public function test_nested_claims_are_read_with_dots(): void
    {
        $this->idp->person['realm_access'] = ['roles' => ['project-managers']];
        $provider = $this->provider([
            'create_users' => true,
            'role_claim' => 'realm_access.roles',
            'role_map' => [['value' => 'project-managers', 'role' => 'pm']],
        ]);

        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertSame(UserRole::Pm, auth()->user()->role);
    }

    public function test_roles_follow_the_provider_when_set_up_to_but_the_last_administrator_stays(): void
    {
        $ada = User::factory()->admin()->create(['email' => 'ada@example.com']);
        $provider = $this->provider(['sync_roles' => true, 'role_claim' => 'groups', 'role_map' => [['value' => 'developers', 'role' => 'dev']]]);
        $this->idp->person['groups'] = ['developers'];

        $this->signInThrough($provider)->assertRedirect('/projects');
        $this->assertTrue($ada->fresh()->isAdmin());
        $this->post('/logout');

        User::factory()->admin()->create();
        $this->signInThrough($provider);
        $this->assertSame(UserRole::Dev, $ada->fresh()->role);
        $this->assertSame(1, AuditLog::query()->where('event', 'users.role-changed')->count());

        // No rule matches: the role stays, it does not fall back to the default.
        $this->post('/logout');
        $this->idp->person['groups'] = ['everyone'];
        $this->signInThrough($provider);
        $this->assertSame(UserRole::Dev, $ada->fresh()->role);
    }

    public function test_without_sync_the_role_given_in_studio_stays(): void
    {
        $ada = User::factory()->pm()->create(['email' => 'ada@example.com']);
        $this->idp->person['roles'] = ['studio-admins'];

        $this->signInThrough($this->provider(['role_claim' => 'roles', 'role_map' => [['value' => 'studio-admins', 'role' => 'admin']]]))->assertRedirect('/projects');

        $this->assertSame(UserRole::Pm, $ada->fresh()->role);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function forgedTokens(): array
    {
        return [
            'made for another sign-in (nonce)' => ['nonce', 'id-token:nonce'],
            'made for another application (audience)' => ['audience', 'id-token:audience'],
            'several audiences without naming us as authorised party' => ['audiences', 'id-token:audience'],
            'authorised party is another application' => ['azp', 'id-token:audience'],
            'issued by somebody else' => ['issuer', 'id-token:issuer'],
            'expired' => ['expired', 'id-token:signature-or-time'],
            'no expiry at all' => ['no-expiry', 'id-token:no-expiry'],
            'signed with a key the provider does not publish' => ['other-key', 'id-token:unknown-key'],
            'signed with another key under the published key id' => ['wrong-signature', 'id-token:signature-or-time'],
            'not signed (alg none)' => ['none', 'id-token:algorithm'],
            'HMAC with the public key as the secret' => ['hmac', 'id-token:algorithm'],
            'no subject' => ['no-subject', 'id-token:subject'],
            'not a token' => ['garbage', 'id-token:malformed'],
        ];
    }

    #[DataProvider('forgedTokens')]
    public function test_a_token_that_does_not_check_out_signs_nobody_in(string $forgery, string $reason): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $provider = $this->provider();

        $redirect = $this->get('/auth/sso/acme');
        $this->idp->receive((string) $redirect->headers->get('Location'));

        $encode = fn (array $part): string => JWT::urlsafeB64Encode((string) json_encode($part));

        match ($forgery) {
            'nonce' => $this->idp->tamper = ['nonce' => 'another-nonce'],
            'audience' => $this->idp->tamper = ['aud' => 'another-application'],
            'audiences' => $this->idp->tamper = ['aud' => ['studio', 'another-application']],
            'azp' => $this->idp->tamper = ['azp' => 'another-application'],
            'issuer' => $this->idp->tamper = ['iss' => 'https://evil.example.test'],
            'expired' => $this->idp->tamper = ['iat' => time() - 7200, 'exp' => time() - 3600],
            'no-expiry' => $this->idp->tamper = ['exp' => null],
            'other-key' => $this->idp->signWithKeyId = 'key-unknown',
            'wrong-signature' => $this->idp->forgedIdToken = (function () use ($encode): string {
                $this->idp->signWithKeyId = 'key-of-the-attacker';
                [, $payload, $signature] = explode('.', $this->idp->idToken());

                return $encode(['typ' => 'JWT', 'alg' => 'RS256', 'kid' => 'key-1']).".{$payload}.{$signature}";
            })(),
            'none' => $this->idp->forgedIdToken = $encode(['alg' => 'none', 'typ' => 'JWT']).'.'.$encode($this->idp->claims()).'.',
            'hmac' => $this->idp->forgedIdToken = JWT::encode($this->idp->claims(), $this->idp->publicKeyPem(), 'HS256', 'key-1'),
            'no-subject' => $this->idp->tamper = ['sub' => null],
            'garbage' => $this->idp->forgedIdToken = 'not-a-token',
        };

        $response = $this->get('/auth/sso/acme/callback?'.http_build_query(['code' => 'code-1', 'state' => $this->idp->state()]));

        $this->assertRefused($response, $reason);
        $this->assertSame(0, SsoIdentity::query()->count());
        $this->assertNotNull($provider->fresh());
    }

    public function test_a_valid_token_with_several_audiences_is_accepted_when_we_are_the_authorised_party(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $this->idp->tamper = ['aud' => ['studio', 'another-application'], 'azp' => 'studio'];

        $this->signInThrough($this->provider())->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
    }

    public function test_coming_back_with_a_wrong_missing_or_reused_state_is_refused(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->provider();

        // Nothing was started in this browser.
        $this->assertRefused($this->get('/auth/sso/acme/callback?code=code-1&state=made-up'), 'state');

        $this->get('/auth/sso/acme');
        $this->assertRefused($this->get('/auth/sso/acme/callback?code=code-1&state=made-up'), 'state');

        // A failed attempt cannot be retried with the right state: the attempt is spent.
        $redirect = $this->get('/auth/sso/acme');
        $this->idp->receive((string) $redirect->headers->get('Location'));
        $state = $this->idp->state();
        $this->get('/auth/sso/acme/callback?code=code-1&state=wrong');
        $this->assertRefused($this->get('/auth/sso/acme/callback?'.http_build_query(['code' => 'code-1', 'state' => $state])), 'state');

        $this->assertSame([], $this->idp->tokenRequests);
    }

    public function test_an_attempt_expires_after_ten_minutes(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->provider();

        $redirect = $this->get('/auth/sso/acme');
        $this->idp->receive((string) $redirect->headers->get('Location'));

        $this->travel(11)->minutes();

        $this->assertRefused($this->get('/auth/sso/acme/callback?'.http_build_query(['code' => 'code-1', 'state' => $this->idp->state()])), 'state');
    }

    public function test_an_error_from_the_provider_or_a_rejected_code_is_reported(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->provider();

        $redirect = $this->get('/auth/sso/acme');
        $this->idp->receive((string) $redirect->headers->get('Location'));
        $this->assertRefused($this->get('/auth/sso/acme/callback?'.http_build_query(['error' => 'access_denied', 'state' => $this->idp->state()])), 'provider-error:access_denied');

        // A code traded with a verifier that does not match the challenge: the provider says no.
        $redirect = $this->get('/auth/sso/acme');
        $this->idp->receive((string) $redirect->headers->get('Location'));
        $state = $this->idp->state();
        $this->idp->receive(FakeIdentityProvider::ISSUER.'/authorize?code_challenge=somebody-elses-challenge');
        $this->assertRefused($this->get('/auth/sso/acme/callback?'.http_build_query(['code' => 'code-1', 'state' => $state])), 'token-rejected:invalid_grant');
    }

    public function test_the_email_is_read_from_userinfo_when_the_token_has_none(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        unset($this->idp->person['email'], $this->idp->person['email_verified']);
        $this->idp->userInfo = ['sub' => 'subject-ada', 'email' => 'ada@example.com', 'email_verified' => true];

        $this->signInThrough($this->provider())->assertRedirect('/projects');
        $this->assertAuthenticatedAs($user);
    }

    public function test_userinfo_about_somebody_else_is_ignored(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        unset($this->idp->person['email'], $this->idp->person['email_verified']);
        $this->idp->userInfo = ['sub' => 'another-subject', 'email' => 'ada@example.com', 'email_verified' => true];

        $this->assertRefused($this->signInThrough($this->provider()), 'no-verified-email');
    }

    public function test_keys_are_fetched_again_when_the_provider_changes_them(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $provider = $this->provider();

        $this->signInThrough($provider)->assertRedirect('/projects');
        $this->post('/logout');
        $this->assertSame(1, $this->idp->jwksRequests);

        $this->idp->keyId = 'key-2';
        $this->signInThrough($provider)->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, $this->idp->jwksRequests);
    }

    public function test_a_provider_that_describes_another_issuer_or_is_not_on_https_is_refused(): void
    {
        $this->provider();
        $this->idp->discovery['issuer'] = 'https://somewhere-else.example.test';

        $this->get('/auth/sso/acme')->assertRedirect(route('login'))->assertSessionHasErrors('sso');
        $this->assertLoggedFailure('issuer-mismatch');

        SsoProvider::factory()->create(['slug' => 'plain', 'issuer' => 'http://idp.example.test']);
        $this->get('/auth/sso/plain')->assertRedirect(route('login'))->assertSessionHasErrors('sso');
        $this->assertLoggedFailure('insecure-url');

        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'http://'));
    }

    public function test_our_authenticator_code_is_asked_when_the_provider_is_set_up_for_it(): void
    {
        $secret = (new Google2FA)->generateSecretKey();
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $user->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()])->save();

        $this->signInThrough($this->provider(['requires_second_factor' => true]))->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->get('/projects')->assertRedirect(route('login'));

        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_provider_that_asks_for_the_second_factor_hands_over_to_the_code_by_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $user->forceFill(['email_two_factor_at' => now()])->save();

        $this->signInThrough($this->provider(['requires_second_factor' => true]))->assertRedirect(route('email-code.show'));
        $this->assertGuest();

        $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->sole()->code])->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
    }

    public function test_with_single_sign_on_only_the_password_stays_for_the_administrators(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => 'Secret-Passw0rd!']);
        $admin = User::factory()->admin()->create(['email' => 'grace@example.com', 'password' => 'Secret-Passw0rd!']);
        $this->provider();
        SsoSettings::setOnly(true);

        $this->get('/login')->assertViewHas('ssoOnly', true)->assertViewHas('passwordSignIn', false)->assertDontSee('name="password"', false)->assertSee('Administrator? Sign in with a password');
        $this->get('/login?local=1')->assertViewHas('ssoOnly', true)->assertViewHas('passwordSignIn', true)->assertSee('name="password"', false);

        // A member is sent to the provider, even with the right password.
        $this->post('/login', ['email' => 'ada@example.com', 'password' => 'Secret-Passw0rd!'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame('single-sign-on-only', AuditLog::query()->where('event', 'auth.failed')->sole()->properties['reason']);

        // The password stays for the administrators: the way back in when the provider is down.
        $this->post('/login', ['email' => 'grace@example.com', 'password' => 'Secret-Passw0rd!'])->assertRedirect('/projects');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_provider_answers_for_the_second_factor_by_default(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->signInThrough($this->provider())->assertRedirect('/projects');

        $this->assertAuthenticatedAs($user);
    }

    public function test_single_sign_on_only_does_not_lock_everybody_out_when_no_provider_is_left(): void
    {
        $member = User::factory()->create(['email' => 'ada@example.com', 'password' => 'Secret-Passw0rd!']);
        SsoSettings::setOnly(true);

        $this->get('/login')->assertViewHas('ssoOnly', false)->assertViewHas('passwordSignIn', true);
        $this->post('/login', ['email' => 'ada@example.com', 'password' => 'Secret-Passw0rd!'])->assertRedirect('/projects');
        $this->assertAuthenticatedAs($member);
    }

    public function test_signing_out_ends_the_session_at_the_provider_when_asked(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->signInThrough($this->provider(['logout_at_provider' => true]));

        $response = $this->post('/logout');

        // The sign-out form stays on Studio (content security policy): a page leads on to the provider.
        $this->assertGuest();
        $response->assertOk()->assertViewIs('pages::auth.signing-out');
        $location = (string) $response->viewData('url');
        $this->assertStringStartsWith(FakeIdentityProvider::ISSUER.'/logout?', $location);
        $response->assertSee('http-equiv="refresh"', false);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('studio', $query['client_id']);
        $this->assertSame(route('login'), $query['post_logout_redirect_uri']);
        $this->assertCount(3, explode('.', $query['id_token_hint']));
    }

    public function test_signing_out_stays_here_for_other_providers_and_for_password_sessions(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $this->signInThrough($this->provider());
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
    }

    public function test_coming_back_as_somebody_else_does_not_switch_account(): void
    {
        $user = User::factory()->create(['email' => 'grace@example.com']);
        User::factory()->create(['email' => 'ada@example.com']);

        $response = $this->actingAs($user)->signInThrough($this->provider());

        $response->assertRedirect()->assertSessionHasErrors('sso');
        $this->assertAuthenticatedAs($user);
        $this->assertLoggedFailure('other-account');
    }

    public function test_a_provider_described_in_the_environment_works_without_being_saved(): void
    {
        config(['sso.provider' => [
            'slug' => 'company',
            'name' => 'Company login',
            'issuer' => FakeIdentityProvider::ISSUER,
            'client_id' => 'studio',
            'client_secret' => 'environment-secret',
            'create_users' => true,
            'allowed_domains' => 'example.com, example.org',
            'default_role' => 'pm',
            'role_claim' => 'roles',
            'role_map' => 'studio-admins=admin,clients=client',
        ]]);

        $this->get('/login')->assertSee('Continue with Company login');

        $this->signInThrough(SsoProvider::fromEnvironment())->assertRedirect('/projects');

        $this->assertSame(UserRole::Pm, auth()->user()->role);
        $this->assertSame('environment-secret', $this->idp->tokenRequests[0]['client_secret']);
        $this->assertSame('company', SsoIdentity::query()->sole()->provider);
        $this->assertSame(0, SsoProvider::query()->count());
    }

    public function test_a_client_without_a_secret_relies_on_pkce_alone(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->signInThrough($this->provider(['client_secret' => null]))->assertRedirect('/projects');

        $this->assertArrayNotHasKey('client_secret', $this->idp->tokenRequests[0]);
        $this->assertSame('studio', $this->idp->tokenRequests[0]['client_id']);
        $this->assertNull($this->idp->tokenRequests[0]['authorization']);
    }

    public function test_the_secret_goes_in_the_authorization_header_for_providers_that_only_take_it_there(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $this->idp->discovery['token_endpoint_auth_methods_supported'] = ['client_secret_basic'];

        $this->signInThrough($this->provider(['client_secret' => 'p@ss:word/+']))->assertRedirect('/projects');

        $this->assertArrayNotHasKey('client_secret', $this->idp->tokenRequests[0]);
        $this->assertSame('Basic '.base64_encode('studio:'.rawurlencode('p@ss:word/+')), $this->idp->tokenRequests[0]['authorization']);
    }

    public function test_a_person_unties_their_account_from_a_provider(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com']);
        $other = User::factory()->create();
        $this->signInThrough($this->provider());
        $foreign = SsoIdentity::query()->create(['user_id' => $other->id, 'provider' => 'acme', 'subject' => Str::random(8)]);

        Livewire::test('pages::settings.security')
            ->assertSet('identities', fn (array $identities): bool => count($identities) === 1
                && $identities[0]['provider'] === 'Acme ID'
                && $identities[0]['email'] === 'ada@example.com')
            ->call('removeIdentity', $foreign->id)
            ->assertNotFound();

        Livewire::test('pages::settings.security')
            ->call('removeIdentity', SsoIdentity::query()->where('user_id', $user->id)->sole()->id)
            ->assertSet('identities', []);

        $this->assertSame([$other->id], SsoIdentity::query()->pluck('user_id')->all());
    }
}
