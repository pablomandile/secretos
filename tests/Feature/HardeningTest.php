<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

/**
 * Endurecimiento posterior a la auditoría de seguridad (AUDITORIA-SEGURIDAD.md):
 * registro cerrable, límites de tamaño y rate limiting.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:8000');
    }

    private function cipher(int $bytes = 16): string
    {
        return 'v1.'.base64_encode(random_bytes(12)).'.'.base64_encode(random_bytes($bytes));
    }

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'nuevo@example.com',
            'kdf_type' => 1,
            'kdf_memory' => 65536,
            'kdf_iterations' => 3,
            'kdf_parallelism' => 4,
            'kdf_salt' => base64_encode(random_bytes(16)),
            'verifier' => base64_encode(random_bytes(32)),
            'protected_key' => $this->cipher(48),
        ], $overrides);
    }

    private function fakeGoogleUser(string $id, string $email, ?string $name = null, bool $emailVerified = true): void
    {
        $googleUser = (new SocialiteTwoUser)
            ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $emailVerified])
            ->map(['id' => $id, 'email' => $email, 'name' => $name ?? 'Alguien']);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    // --- Registro cerrable (REGISTRATION_ENABLED) ---

    public function test_con_registro_cerrado_no_se_crean_cuentas(): void
    {
        config(['secretos.registro_abierto' => false]);

        $this->postJson('/api/auth/register', $this->registerPayload())
            ->assertForbidden()
            ->assertJsonPath('message', 'El registro de cuentas nuevas está cerrado en esta instancia.');

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.com']);
        $this->assertGuest();
    }

    public function test_con_registro_cerrado_no_se_revela_si_un_email_existe(): void
    {
        config(['secretos.registro_abierto' => false]);
        User::factory()->create(['email' => 'existe@example.com']);

        // Misma respuesta que para un email libre: la autorización corre antes que `unique`.
        $this->postJson('/api/auth/register', $this->registerPayload(['email' => 'existe@example.com']))
            ->assertForbidden();
    }

    public function test_con_registro_cerrado_google_no_crea_cuentas_nuevas(): void
    {
        config(['secretos.registro_abierto' => false]);
        $this->fakeGoogleUser('google-1', 'desconocido@example.com');

        $this->get('/auth/google/callback')->assertRedirect('/login?error=registro-cerrado');

        $this->assertDatabaseMissing('users', ['email' => 'desconocido@example.com']);
        $this->assertGuest();
    }

    public function test_con_registro_cerrado_las_cuentas_existentes_siguen_entrando_con_google(): void
    {
        config(['secretos.registro_abierto' => false]);
        User::factory()->create(['email' => 'pablo@example.com', 'google_id' => 'google-2']);
        $this->fakeGoogleUser('google-2', 'pablo@example.com');

        $this->get('/auth/google/callback')->assertRedirect('/app');
        $this->assertAuthenticated();
    }

    public function test_el_shell_publica_si_el_registro_esta_abierto(): void
    {
        config(['secretos.registro_abierto' => false]);
        $this->get('/login')->assertSee('<meta name="registro-abierto" content="0">', false);

        config(['secretos.registro_abierto' => true]);
        $this->get('/login')->assertSee('<meta name="registro-abierto" content="1">', false);
    }

    // --- Límites de tamaño ---

    public function test_rechaza_campos_cifrados_demasiado_largos(): void
    {
        $user = User::factory()->create();

        // ~12 KB en un campo corto (tope 8 KB).
        $this->actingAs($user)->postJson('/api/entries', ['type' => 1, 'title' => $this->cipher(9000)])
            ->assertStatus(422)->assertJsonValidationErrors('title');

        // ~350 KB en las notas (tope 256 KB).
        $this->actingAs($user)->postJson('/api/entries', [
            'type' => 1,
            'title' => $this->cipher(),
            'notes' => $this->cipher(262144),
        ])->assertStatus(422)->assertJsonValidationErrors('notes');

        // Notas grandes pero dentro del tope: se aceptan.
        $this->actingAs($user)->postJson('/api/entries', [
            'type' => 1,
            'title' => $this->cipher(),
            'notes' => $this->cipher(100000),
        ])->assertCreated();
    }

    public function test_rechaza_demasiados_campos_personalizados(): void
    {
        $user = User::factory()->create();
        $campo = ['label' => $this->cipher(), 'value' => $this->cipher(), 'type' => 1];

        $this->actingAs($user)->postJson('/api/entries', [
            'type' => 1,
            'title' => $this->cipher(),
            'custom_fields' => array_fill(0, 101, $campo),
        ])->assertStatus(422)->assertJsonValidationErrors('custom_fields');
    }

    // --- Rate limiting ---

    public function test_login_limitado_por_ip(): void
    {
        $payload = ['email' => 'nadie@example.com', 'verifier' => base64_encode(random_bytes(32))];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', $payload)->assertStatus(422);
        }
        $this->postJson('/api/auth/login', $payload)->assertStatus(429);
    }

    public function test_login_limitado_por_cuenta_aunque_cambie_la_ip(): void
    {
        $payload = ['email' => 'victima@example.com', 'verifier' => base64_encode(random_bytes(32))];

        for ($i = 0; $i < 50; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/auth/login', $payload)->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/auth/login', $payload)->assertStatus(429);

        // Otra cuenta desde una IP nueva no queda afectada.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])
            ->postJson('/api/auth/login', ['email' => 'otra@example.com', 'verifier' => $payload['verifier']])
            ->assertStatus(422);
    }

    public function test_la_api_autenticada_tiene_rate_limit(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/vault')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '600');
    }

    // --- Sesión abierta con Google: sin acceso a la bóveda hasta presentar el verifier ---

    private function cuentaConBoveda(string $verifier): User
    {
        return User::factory()->create([
            'email' => 'pablo@example.com',
            'google_id' => 'google-7',
            'password' => \Illuminate\Support\Facades\Hash::make($verifier),
        ]);
    }

    public function test_google_rechaza_emails_no_verificados(): void
    {
        $this->fakeGoogleUser('google-3', 'sinverificar@example.com', null, false);

        $this->get('/auth/google/callback')->assertRedirect('/login?error=google-email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'sinverificar@example.com']);
    }

    public function test_sesion_de_google_no_recibe_protected_key_ni_toca_la_boveda(): void
    {
        $verifier = base64_encode(random_bytes(32));
        $user = $this->cuentaConBoveda($verifier);
        $entry = $user->entries()->create(['type' => 1, 'title' => $this->cipher()]);
        $this->fakeGoogleUser('google-7', 'pablo@example.com');

        $this->get('/auth/google/callback')->assertRedirect('/app');
        $this->assertAuthenticatedAs($user);

        $this->getJson('/api/auth/session')
            ->assertOk()
            ->assertJsonPath('verificacion_requerida', true)
            ->assertJsonPath('protected_key', null)
            ->assertJsonPath('kdf.kdf_salt', $user->kdf_salt); // necesario para derivar el verifier

        $this->getJson('/api/vault')->assertForbidden()->assertJsonPath('verificacion_requerida', true);
        $this->getJson('/api/trash')->assertForbidden();
        $this->getJson("/api/entries/{$entry->id}/versions")->assertForbidden();
        $this->deleteJson("/api/entries/{$entry->id}/force")->assertForbidden();
        $this->postJson('/api/entries/bulk-delete', ['ids' => [$entry->id]])->assertForbidden();
        $this->assertDatabaseHas('entries', ['id' => $entry->id, 'deleted_at' => null]);
    }

    public function test_verifier_incorrecto_no_libera_la_boveda(): void
    {
        $this->cuentaConBoveda(base64_encode(random_bytes(32)));
        $this->fakeGoogleUser('google-7', 'pablo@example.com');
        $this->get('/auth/google/callback');

        $this->postJson('/api/auth/verify', ['verifier' => base64_encode(random_bytes(32))])
            ->assertStatus(422)->assertJsonValidationErrors('verifier');

        $this->getJson('/api/vault')->assertForbidden();
    }

    public function test_verifier_correcto_libera_la_boveda(): void
    {
        $verifier = base64_encode(random_bytes(32));
        $user = $this->cuentaConBoveda($verifier);
        $this->fakeGoogleUser('google-7', 'pablo@example.com');
        $this->get('/auth/google/callback');

        $this->postJson('/api/auth/verify', ['verifier' => $verifier])
            ->assertOk()
            ->assertJsonPath('verificacion_requerida', false)
            ->assertJsonPath('protected_key', $user->protected_key);

        $this->getJson('/api/vault')->assertOk();
        $this->getJson('/api/auth/session')->assertJsonPath('protected_key', $user->protected_key);
    }

    public function test_cuenta_de_google_sin_boveda_puede_configurarla_sin_verifier(): void
    {
        $this->fakeGoogleUser('google-8', 'nueva@example.com');
        $this->get('/auth/google/callback')->assertRedirect('/app');

        $this->getJson('/api/auth/session')->assertJsonPath('verificacion_requerida', false);
        $this->getJson('/api/vault')->assertOk(); // bóveda vacía: no hay nada que proteger
    }

    public function test_login_con_contrasena_limpia_la_marca_de_google(): void
    {
        $verifier = base64_encode(random_bytes(32));
        $this->cuentaConBoveda($verifier);
        $this->fakeGoogleUser('google-7', 'pablo@example.com');
        $this->get('/auth/google/callback');

        $this->postJson('/api/auth/login', ['email' => 'pablo@example.com', 'verifier' => $verifier])->assertOk();
        $this->getJson('/api/vault')->assertOk();
    }

    // --- Cabeceras de seguridad ---

    public function test_cabeceras_de_seguridad_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->get('/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
            ->assertHeader('Permissions-Policy')
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_sin_hsts_ni_csp_fuera_de_produccion(): void
    {
        $this->get('/login')
            ->assertHeaderMissing('Strict-Transport-Security')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeader('Permissions-Policy');
    }

    // --- Enumeración de cuentas ---

    public function test_prelogin_de_cuenta_google_sin_clave_no_se_distingue_de_una_inexistente(): void
    {
        User::factory()->create(['email' => 'solo-google@example.com', 'kdf_salt' => null, 'protected_key' => null, 'password' => null]);

        $real = $this->postJson('/api/auth/prelogin', ['email' => 'solo-google@example.com'])->assertOk()->json();
        $nadie = $this->postJson('/api/auth/prelogin', ['email' => 'nadie@example.com'])->assertOk()->json();

        $this->assertIsString($real['kdf_salt']);
        $this->assertSame(24, strlen($real['kdf_salt']));
        $this->assertSame(array_keys($nadie), array_keys($real));
        // Determinístico por email, como para un email inexistente.
        $this->assertSame($real, $this->postJson('/api/auth/prelogin', ['email' => 'solo-google@example.com'])->json());
    }

    public function test_login_de_cuenta_sin_clave_maestra_falla_como_credencial_invalida(): void
    {
        User::factory()->create(['email' => 'solo-google@example.com', 'password' => null]);

        $this->postJson('/api/auth/login', ['email' => 'solo-google@example.com', 'verifier' => base64_encode(random_bytes(32))])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/auth/login', ['email' => 'nadie@example.com', 'verifier' => base64_encode(random_bytes(32))])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertGuest();
    }
}
