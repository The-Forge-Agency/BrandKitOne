<?php

use App\Livewire\KitGenerator;
use App\Models\Generation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Livewire;

afterEach(function () {
    foreach (glob(storage_path('app/tmp/*'), GLOB_ONLYDIR) ?: [] as $dir) {
        array_map('unlink', glob("{$dir}/**/*") ?: []);
        foreach (glob("{$dir}/*") ?: [] as $f) {
            is_dir($f) ? (array_map('unlink', glob("{$f}/*") ?: []) && @rmdir($f)) : @unlink($f);
        }
        @rmdir($dir);
    }
});

function svgUpload(): UploadedFile
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256" viewBox="0 0 256 256"><rect width="256" height="256" fill="#1d4ed8"/><circle cx="128" cy="128" r="64" fill="#f59e0b"/></svg>';

    return UploadedFile::fake()->createWithContent('logo.svg', $svg);
}

it('affiche la landing', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Upload ton logo')
        ->assertSeeLivewire(KitGenerator::class);
});

it('génère un kit complet depuis un PNG', function () {
    $logo = UploadedFile::fake()->image('logo.png', 512, 512);

    Livewire::test(KitGenerator::class)
        ->set('logo', $logo)
        ->set('brandName', 'Acme')
        ->call('generate')
        ->assertSet('state', 'result')
        ->assertHasNoErrors();

    $gen = Generation::firstOrFail();
    expect($gen->brand_name)->toBe('Acme')
        ->and($gen->source_format)->toBe('png')
        ->and($gen->palette)->toHaveKeys(['primary', 'secondary', 'accent', 'background', 'text']);

    $dir = $gen->storageDir();
    expect(is_file("{$dir}/{$gen->zip_filename}"))->toBeTrue()
        ->and(is_file("{$dir}/favicons/favicon.ico"))->toBeTrue()
        ->and(glob("{$dir}/social/*"))->toHaveCount(9)
        ->and(is_file("{$dir}/config/manifest.json"))->toBeTrue()
        ->and(is_file("{$dir}/config/head-snippet.html"))->toBeTrue()
        ->and(is_file("{$dir}/config/robots.txt"))->toBeTrue();
});

it('génère un kit depuis un SVG vectoriel', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', svgUpload())
        ->call('generate')
        ->assertSet('state', 'result')
        ->assertHasNoErrors();

    expect(Generation::firstOrFail()->source_format)->toBe('svg');
});

it('ne génère que les overrides demandés', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('exports', ['css'])
        ->call('generate')
        ->assertSet('state', 'result');

    $dir = Generation::firstOrFail()->storageDir();
    expect(is_file("{$dir}/palette/palette.css"))->toBeTrue()
        ->and(is_file("{$dir}/palette/bootstrap-overrides.scss"))->toBeFalse()
        ->and(is_file("{$dir}/palette/tailwind.config.js"))->toBeFalse()
        ->and(is_file("{$dir}/palette/palette.json"))->toBeTrue();
});

it('injecte les meta SEO et PWA dans les fichiers config', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('brandName', 'Acme')
        ->set('description', 'Le meilleur outil')
        ->set('siteUrl', 'https://acme.io')
        ->set('twitterHandle', 'acmehq')
        ->call('generate')
        ->assertSet('state', 'result')
        ->assertHasNoErrors();

    $dir = Generation::firstOrFail()->storageDir();
    $head = file_get_contents("{$dir}/config/head-snippet.html");
    expect($head)->toContain('og:url')
        ->and($head)->toContain('https://acme.io')
        ->and($head)->toContain('@acmehq')
        ->and($head)->toContain('Le meilleur outil');

    $manifest = json_decode((string) file_get_contents("{$dir}/config/manifest.json"), true);
    expect($manifest['name'])->toBe('Acme')
        ->and($manifest['display'])->toBe('standalone')
        ->and(collect($manifest['icons'])->pluck('purpose'))->toContain('maskable');
});

it('rejette un fichier trop petit', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('tiny.png', 32, 32))
        ->call('generate')
        ->assertHasErrors('logo')
        ->assertSet('state', 'upload');
});

it('rejette un fichier non autorisé', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf'))
        ->call('generate')
        ->assertHasErrors('logo');
});

it('télécharge le ZIP et sert les previews', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->call('generate');

    $gen = Generation::firstOrFail();

    $this->get(route('kit.download', $gen))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');

    $this->get(route('kit.preview', ['generation' => $gen, 'category' => 'favicons', 'file' => 'favicon-32x32.png']))
        ->assertOk();

    $this->get(route('kit.preview', ['generation' => $gen, 'category' => 'social', 'file' => 'og-image-1200x630.png']))
        ->assertOk();
});

it('bloque le path traversal sur la preview', function () {
    $gen = Generation::factory()->create();

    $this->get(route('kit.preview', ['generation' => $gen, 'category' => 'config', 'file' => 'manifest.json']))
        ->assertNotFound();
});

it('nettoie les kits expirés', function () {
    $dir = storage_path('app/tmp/'.Str::uuid());
    mkdir($dir, 0755, true);
    file_put_contents("{$dir}/x.txt", 'old');
    touch($dir, now()->subHours(2)->getTimestamp());

    Generation::factory()->create(['created_at' => now()->subHours(2)]);

    $this->artisan('kit:cleanup')->assertSuccessful();

    expect(is_dir($dir))->toBeFalse()
        ->and(Generation::count())->toBe(0);
});
