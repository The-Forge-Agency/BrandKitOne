<?php

use App\Livewire\KitGenerator;
use App\Models\Generation;
use App\Services\BrandKitGenerator;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

afterEach(function () {
    foreach (glob(storage_path('app/tmp/*')) ?: [] as $path) {
        if (is_dir($path)) {
            foreach (glob("{$path}/**/*") ?: [] as $f) {
                @unlink($f);
            }
            foreach (glob("{$path}/*") ?: [] as $f) {
                is_dir($f) ? @rmdir($f) : @unlink($f);
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
});

it('détecte un fond uni opaque', function () {
    $generator = app(BrandKitGenerator::class);

    $solid = new Imagick;
    $solid->newImage(128, 128, new ImagickPixel('white'));
    $solid->setImageFormat('png');
    $draw = new ImagickDraw;
    $draw->setFillColor(new ImagickPixel('#1d4ed8'));
    $draw->rectangle(40, 40, 88, 88);
    $solid->drawImage($draw);

    @mkdir(storage_path('app/tmp'), 0755, true);
    $solidPath = storage_path('app/tmp/solid.png');
    $solid->writeImage($solidPath);
    $solid->clear();

    $transparent = new Imagick;
    $transparent->newImage(128, 128, new ImagickPixel('transparent'));
    $transparent->setImageFormat('png');
    $transparentPath = storage_path('app/tmp/transparent.png');
    $transparent->writeImage($transparentPath);
    $transparent->clear();

    expect($generator->detectSolidBackground($solidPath))->toBeTrue()
        ->and($generator->detectSolidBackground($transparentPath))->toBeFalse();

    @unlink($solidPath);
    @unlink($transparentPath);
});

it('utilise la palette personnalisée fournie', function () {
    $custom = [
        'primary' => '#112233',
        'secondary' => '#445566',
        'accent' => '#778899',
        'background' => '#aabbcc',
        'text' => '#001122',
    ];

    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('colors', $custom)
        ->call('generate')
        ->assertSet('state', 'result');

    expect(Generation::firstOrFail()->palette)->toMatchArray($custom);
});

it('ne génère que les formats sélectionnés et peut omettre les favicons', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('socialFormats', ['og-image-1200x630', 'instagram-post-1080x1080'])
        ->set('includeFavicons', false)
        ->call('generate')
        ->assertSet('state', 'result');

    $dir = Generation::firstOrFail()->storageDir();
    expect(glob("{$dir}/social/*"))->toHaveCount(2)
        ->and(is_dir("{$dir}/favicons"))->toBeFalse();
});

it('génère les mockups sélectionnés', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('mockups', ['phone', 'instagram'])
        ->set('socialFormats', [])
        ->call('generate')
        ->assertSet('state', 'result')
        ->assertHasNoErrors();

    $dir = Generation::firstOrFail()->storageDir();
    expect(is_file("{$dir}/mockups/phone-home.png"))->toBeTrue()
        ->and(is_file("{$dir}/mockups/instagram-profile.png"))->toBeTrue()
        ->and(is_file("{$dir}/mockups/appstore.png"))->toBeFalse();
});

it('applique un style de fond uni aux social images', function () {
    Livewire::test(KitGenerator::class)
        ->set('logo', UploadedFile::fake()->image('logo.png', 256, 256))
        ->set('socialStyle', 'dark')
        ->set('socialFormats', ['og-image-1200x630'])
        ->call('generate')
        ->assertSet('state', 'result')
        ->assertHasNoErrors();

    $dir = Generation::firstOrFail()->storageDir();
    expect(is_file("{$dir}/social/og-image-1200x630.png"))->toBeTrue();
});
