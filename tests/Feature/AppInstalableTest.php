<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** La app instalable: manifest válido, íconos, service worker y arranque en /app. */
class AppInstalableTest extends TestCase
{
    use DatabaseTransactions;

    public function test_manifest_e_iconos(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['standalone', '/app', '/'], [$m['display'], $m['start_url'], $m['scope']]);
        $tamanos = collect($m['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $tamanos);
        $this->assertContains('512x512', $tamanos);
        $this->assertTrue(collect($m['icons'])->contains('purpose', 'maskable'));
        foreach (collect($m['icons'])->pluck('src')->push('/sw.js', '/offline.html', '/pwa/apple-touch-icon.png') as $archivo) {
            $this->assertFileExists(public_path(ltrim($archivo, '/')), $archivo);
        }
        // El service worker nunca guarda pantallas con datos: sólo estáticos y el aviso sin conexión
        $this->assertStringContainsString("req.mode === 'navigate'", file_get_contents(public_path('sw.js')));
    }

    public function test_arranca_en_el_inicio_de_cada_quien(): void
    {
        $this->get('/app')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('/manifest.json', false)->assertSee(__('Instalar la app'));

        $user = User::find(1);
        $this->actingAs($user)->get('/app')->assertRedirect($user->inicio());
        $this->get(route('profile.edit'))->assertSee('/manifest.json', false)->assertSee('data-instalar', false);
    }
}
