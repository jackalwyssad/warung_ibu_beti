<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengguna_dapat_login_dengan_kredensial_valid_dan_mendapatkan_bearer_token(): void
    {
        $user = User::factory()->create([
            'email' => 'kasir@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'kasir',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@warungbeti.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.email', 'kasir@warungbeti.com')
            ->assertJsonPath('data.user.role', 'kasir')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'token',
                    'token_type',
                    'user' => ['id', 'name', 'email', 'role'],
                ],
            ]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_gagal_jika_password_salah_dan_mengembalikan_401(): void
    {
        User::factory()->create([
            'email' => 'admin@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@warungbeti.com',
            'password' => 'passwordsalah',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('title', 'Autentikasi Gagal')
            ->assertJsonPath('status', 401);
    }

    public function test_endpoint_profil_mengembalikan_data_pengguna_yang_sedang_login(): void
    {
        $user = $this->actingAsKasir();

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.role', 'kasir');
    }

    public function test_logout_mencabut_token_bearer(): void
    {
        $user = User::factory()->create(['role' => 'kasir']);
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // Pastikan token sudah terhapus dari personal_access_tokens
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }
}
