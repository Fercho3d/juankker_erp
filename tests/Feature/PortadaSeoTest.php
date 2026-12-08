<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Lo que leen los buscadores y las redes de la portada y las páginas públicas. */
class PortadaSeoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_la_portada_trae_metadatos_y_datos_estructurados_validos(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical"', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertStringContainsString('og-portada.png', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertSame(1, substr_count($html, '<h1'));

        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));
        $tipos = array_column(json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'], '@type');
        $this->assertSame(['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage'], $tipos);
        $this->assertFileExists(public_path('og-portada.png'));
    }

    public function test_sitemap_y_robots(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
        $sitemap = simplexml_load_string($xml);
        $this->assertNotFalse($sitemap);
        $this->assertContains(route('pricing'), array_map(fn ($u) => (string) $u->loc, iterator_to_array($sitemap->url, false)));
        $this->assertStringContainsString('Sitemap: https://erp.juancker.com/sitemap.xml', file_get_contents(public_path('robots.txt')));
    }

    public function test_las_pantallas_con_sesion_no_se_indexan(): void
    {
        $this->actingAs(\App\Models\User::whereNotNull('organization_id')->firstOrFail())
            ->get('/profile')->assertSee('noindex, nofollow', false);
    }
}
