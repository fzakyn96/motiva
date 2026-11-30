<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DigioSsoAndIframeTest extends TestCase
{
    use RefreshDatabase;

    public function test_standalone_mode_sets_sameorigin_and_allows_local_login_page(): void
    {
        config([
            'motiva.auth.driver' => 'local',
            'motiva.iframe.enabled' => false,
        ]);

        $response = $this->get('/admin/login');
        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_iframe_mode_sets_frame_ancestors_csp_and_removes_x_frame_options(): void
    {
        config([
            'motiva.auth.driver' => 'local',
            'motiva.iframe.enabled' => true,
            'motiva.iframe.allowed_origins' => 'https://digio.pgn.co.id',
        ]);

        $response = $this->get('/admin/login');
        $response->assertStatus(200);
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self' https://digio.pgn.co.id;");
        $this->assertFalse($response->headers->has('X-Frame-Options'));
    }

    public function test_digio_mode_with_valid_redis_string_session_authenticates_user_by_username(): void
    {
        Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        $user = User::factory()->create([
            'username' => 'heru.widodo',
            'email' => 'heru@pgn.co.id',
        ]);
        $user->assignRole('Staff');

        config([
            'motiva.auth.driver' => 'digio',
            'motiva.iframe.enabled' => true,
            'motiva.iframe.allowed_origins' => 'https://digio.pgn.co.id',
            'motiva.digio.session.cookie' => 'digio_sessionID',
            'motiva.digio.session.prefix' => 'digio:sessions',
        ]);

        $redisMock = Mockery::mock();
        $redisMock->shouldReceive('exists')->with('digio:sessions:abc-123')->once()->andReturn(1);
        $redisMock->shouldReceive('type')->with('digio:sessions:abc-123')->once()->andReturn('string');
        $redisMock->shouldReceive('get')->with('digio:sessions:abc-123')->once()->andReturn(json_encode([
            'username' => 'heru.widodo',
            'name' => 'Heru Widodo',
        ]));

        Redis::shouldReceive('connection')->with('digio')->once()->andReturn($redisMock);

        $response = $this->withUnencryptedCookies(['digio_sessionID' => 'abc-123'])
            ->get('/admin');

        $response->assertStatus(200);
        $this->assertAuthenticatedAs($user);
    }

    public function test_digio_mode_with_valid_redis_hash_session_authenticates_user(): void
    {
        Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        $user = User::factory()->create([
            'username' => 'rina.operator',
        ]);
        $user->assignRole('Staff');

        config([
            'motiva.auth.driver' => 'digio',
            'motiva.digio.session.cookie' => 'digio_sessionID',
            'motiva.digio.session.prefix' => 'digio:sessions',
        ]);

        $redisMock = Mockery::mock();
        $redisMock->shouldReceive('exists')->with('digio:sessions:hash-999')->once()->andReturn(1);
        $redisMock->shouldReceive('type')->with('digio:sessions:hash-999')->once()->andReturn('hash');
        $redisMock->shouldReceive('hGetAll')->with('digio:sessions:hash-999')->once()->andReturn([
            'username' => 'rina.operator',
        ]);

        Redis::shouldReceive('connection')->with('digio')->once()->andReturn($redisMock);

        $response = $this->withUnencryptedCookies(['digio_sessionID' => 'hash-999'])
            ->get('/admin');

        $response->assertStatus(200);
        $this->assertAuthenticatedAs($user);
    }

    public function test_digio_user_not_registered_in_motiva_is_rejected_with_superadmin_notice(): void
    {
        config([
            'motiva.auth.driver' => 'digio',
            'motiva.digio.session.cookie' => 'digio_sessionID',
            'motiva.digio.session.prefix' => 'digio:sessions',
        ]);

        $redisMock = Mockery::mock();
        $redisMock->shouldReceive('exists')->with('digio:sessions:unknown-1')->once()->andReturn(1);
        $redisMock->shouldReceive('type')->with('digio:sessions:unknown-1')->once()->andReturn('string');
        $redisMock->shouldReceive('get')->with('digio:sessions:unknown-1')->once()->andReturn(json_encode([
            'username' => 'belum.terdaftar',
        ]));

        Redis::shouldReceive('connection')->with('digio')->once()->andReturn($redisMock);

        $response = $this->withUnencryptedCookies(['digio_sessionID' => 'unknown-1'])
            ->get('/admin');

        $response->assertRedirect(route('digio.status', [
            'reason' => 'unregistered',
            'username' => 'belum.terdaftar',
        ]));

        $this->get(route('digio.status', ['reason' => 'unregistered', 'username' => 'belum.terdaftar']))
            ->assertStatus(401)
            ->assertSee('Superadmin MOTIVA')
            ->assertSee('belum.terdaftar');
    }

    public function test_digio_mode_without_cookie_redirects_to_info_page_unless_fallback_enabled(): void
    {
        config([
            'motiva.auth.driver' => 'digio',
            'motiva.auth.digio_fallback_login' => false,
            'motiva.digio.portal_url' => 'https://digio.pgn.co.id',
        ]);

        $response = $this->get('/admin');
        $response->assertRedirect(route('digio.status', ['reason' => 'no-session']));

        $this->get(route('digio.status', ['reason' => 'no-session']))
            ->assertStatus(401)
            ->assertSee('Buka Portal DIGIO')
            ->assertSee('https://digio.pgn.co.id');

        config(['motiva.auth.digio_fallback_login' => true]);
        $this->get('/admin/login')->assertStatus(200);
    }
}
