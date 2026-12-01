<?php

use App\Domain\SitioWeb\CatalogoPaginas;

beforeEach(function () {
    config(['app.url' => 'https://app.mozistock.test', 'mozistock.dominio_sitio' => 'mozistock.test']);
    $this->paginaSitio = collect(CatalogoPaginas::todas())->first(fn ($p) => $p->clave !== 'inicio')->ruta;
});

test('the main domain shows the public site and sends system pages to the subdomain', function () {
    $this->get('https://mozistock.test/')->assertOk();
    $this->get('https://mozistock.test/'.ltrim($this->paginaSitio, '/'))->assertOk();
    $this->get('https://mozistock.test/pedidos?estado=pendiente')->assertRedirect('https://app.mozistock.test/pedidos?estado=pendiente');
    $this->get('https://mozistock.test/login')->assertRedirect('https://app.mozistock.test/login');
    $this->get('https://mozistock.test/registro')->assertRedirect('https://app.mozistock.test/registro');
});

test('the subdomain opens the panel at its root and sends site pages back to the main domain', function () {
    $this->get('https://app.mozistock.test/')->assertRedirect('https://app.mozistock.test/dashboard');
    $this->get('https://app.mozistock.test/'.ltrim($this->paginaSitio, '/'))->assertRedirect('https://mozistock.test/'.ltrim($this->paginaSitio, '/'));
    $this->get('https://app.mozistock.test/login')->assertOk();
    $this->get('https://app.mozistock.test/robots.txt')->assertOk();
});

test('canonical, og:url, structured data and sitemap point to the main domain, not the app subdomain', function () {
    $html = $this->get('https://mozistock.test/')->assertOk()->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="https://mozistock.test/">')
        ->toContain('<meta property="og:url" content="https://mozistock.test/">')
        ->toContain('<meta property="og:image" content="https://mozistock.test/')
        ->not->toContain('content="https://app.mozistock.test');

    // Los recursos compilados del sistema pueden servirse desde el subdominio; el JSON-LD no.
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $bloques);
    $jsonLd = collect($bloques[1])->map(fn (string $json) => json_encode(json_decode($json, true), JSON_UNESCAPED_SLASHES))->implode("\n");
    expect($jsonLd)->toContain('"url":"https://mozistock.test/"')->not->toContain('app.mozistock.test');

    $pagina = 'https://mozistock.test/'.ltrim($this->paginaSitio, '/');
    expect($this->get($pagina)->getContent())->toContain('<link rel="canonical" href="'.$pagina.'">');

    expect($this->get('https://mozistock.test/sitemap.xml')->assertOk()->getContent())
        ->toContain('<loc>https://mozistock.test/</loc>')
        ->not->toContain('app.mozistock.test');

    $this->get('https://mozistock.test/robots.txt')->assertOk()->assertSee('Sitemap: https://mozistock.test/sitemap.xml');
});

test('without a site domain (localhost) site and system share the same host as before', function () {
    config(['mozistock.dominio_sitio' => null, 'app.url' => 'http://localhost']);

    $this->get('http://localhost/')->assertOk();
    $this->get('http://localhost/login')->assertOk();
});
