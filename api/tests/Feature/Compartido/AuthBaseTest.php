<?php

namespace Tests\Feature\Compartido;

use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Models\PerfilCliente;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_salud_responde_ok(): void
    {
        $this->getJson('/salud')
            ->assertOk()
            ->assertExactJson(['estado' => 'ok']);
    }

    public function test_login_y_yo_con_token_sanctum(): void
    {
        $usuario = Usuario::create([
            'nombre' => 'Admin Test',
            'correo' => 'admin.test@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6641112233',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'correo' => 'ADMIN.TEST@EXAMPLE.COM',
            'contrasena' => 'demo12345',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['access_token', 'token_type']);

        $token = $login->json('access_token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/yo')
            ->assertOk()
            ->assertJson([
                'id' => $usuario->id,
                'correo' => 'admin.test@example.com',
                'tipo_cuenta' => 'administrador',
            ]);
    }

    public function test_yo_sin_token_devuelve_401_detail(): void
    {
        $this->getJson('/api/v1/auth/yo')
            ->assertStatus(401)
            ->assertExactJson(['detail' => 'Falta el token']);
    }

    public function test_perfil_bloqueado_devuelve_403(): void
    {
        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::Persona,
            'bloqueado' => true,
        ]);

        Usuario::create([
            'nombre' => 'Cliente Bloqueado',
            'correo' => 'bloqueado@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6641112233',
            'tipo_cuenta' => TipoCuenta::Cliente,
            'perfil_cliente_id' => $perfil->id,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'correo' => 'bloqueado@example.com',
            'contrasena' => 'demo12345',
        ])->assertStatus(403)
            ->assertExactJson(['detail' => 'El perfil está bloqueado. Contacta a Nexora']);
    }
}
