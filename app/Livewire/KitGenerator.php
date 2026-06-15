<?php

namespace App\Livewire;

use App\Models\Generation;
use App\Services\BrandKitGenerator;
use App\Services\MockupComposer;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class KitGenerator extends Component
{
    use WithFileUploads;

    #[Validate('required|file|max:5120|mimes:png,svg,webp')]
    public $logo = null;

    #[Validate('nullable|string|max:40')]
    public string $brandName = '';

    #[Validate('nullable|string|max:160')]
    public string $description = '';

    #[Validate('nullable|url|max:120')]
    public string $siteUrl = '';

    #[Validate('nullable|string|max:30')]
    public string $twitterHandle = '';

    /** @var list<string> */
    public array $exports = ['css', 'tailwind', 'bootstrap', 'html'];

    // --- Customisation ---

    /** @var array<string, string> Palette éditable (remplie à l'upload, modifiable). */
    public array $colors = [];

    public bool $bgDetected = false;

    public string $socialStyle = 'gradient';

    public string $logoSize = 'medium';

    /** @var list<string> */
    public array $socialFormats = [];

    /** @var list<string> */
    public array $mockups = [];

    public bool $includeFavicons = true;

    public bool $showText = true;

    public string $textColor = 'auto';

    public string $textPosition = 'below';

    public string $state = 'upload';

    public ?Generation $generation = null;

    public function mount(): void
    {
        $this->socialFormats = array_keys(BrandKitGenerator::SOCIAL_FORMATS);
        $this->mockups = array_keys(MockupComposer::SCENES);
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo');
        $this->analyze();
    }

    /**
     * Analyse le logo uploadé : palette extraite (preview) + détection de fond uni
     * (uniquement pour afficher un avertissement + lien vers un outil de détourage).
     */
    private function analyze(): void
    {
        $upload = $this->resolveUpload(throwOnInvalid: false);
        if ($upload === null) {
            return;
        }

        try {
            $analysis = app(BrandKitGenerator::class)->previewAnalysis($upload['path'], $upload['ext']);
            $this->colors = $analysis['palette'];
            $this->bgDetected = $analysis['hasSolidBg'];
        } catch (\Throwable) {
            $this->colors = [];
            $this->bgDetected = false;
        }
    }

    public function generate(BrandKitGenerator $generator): void
    {
        $this->validate();

        $upload = $this->resolveUpload(throwOnInvalid: true);
        /** @var array{path: string, ext: string, mime: string, logo: TemporaryUploadedFile} $upload */
        $uuid = (string) Str::uuid();
        $dir = storage_path("app/tmp/{$uuid}");
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $original = "{$dir}/original.{$upload['ext']}";
        copy($upload['path'], $original);

        if ($upload['ext'] === 'svg') {
            $this->sanitizeSvg($original);
        }

        $brandName = trim($this->brandName) ?: null;
        $meta = [
            'name' => $brandName,
            'description' => trim($this->description) ?: null,
            'url' => trim($this->siteUrl) ?: null,
            'twitter' => trim($this->twitterHandle) ?: null,
        ];

        $options = [
            'palette' => $this->colors ?: null,
            'socialStyle' => $this->socialStyle,
            'logoScale' => match ($this->logoSize) {
                'small' => 0.22,
                'large' => 0.40,
                default => 0.30,
            },
            'socialFormats' => $this->socialFormats ?: [],
            'mockups' => $this->mockups ?: [],
            'includeFavicons' => $this->includeFavicons,
            'showText' => $this->showText,
            'textColor' => $this->textColor,
            'textPosition' => $this->textPosition,
        ];

        try {
            $result = $generator->run($dir, $upload['ext'], $meta, $this->exports, $options);
        } catch (\Throwable $e) {
            $this->cleanup($dir);
            throw ValidationException::withMessages([
                'logo' => $e->getMessage() ?: 'La génération a échoué. Réessaie avec un autre fichier.',
            ]);
        }

        $this->generation = Generation::create([
            'uuid' => $uuid,
            'brand_name' => $brandName,
            'original_filename' => $upload['logo']->getClientOriginalName(),
            'original_mime' => $upload['mime'],
            'source_format' => $upload['ext'],
            'palette' => $result['palette'],
            'zip_filename' => $result['zip_filename'],
            'zip_size' => $result['zip_size'],
        ]);

        $this->reset('logo');
        $this->state = 'result';
    }

    /**
     * Valide le MIME réel + dimensions et résout extension/chemin du fichier uploadé.
     *
     * @return array{path: string, ext: string, mime: string, logo: TemporaryUploadedFile}|null
     */
    private function resolveUpload(bool $throwOnInvalid): ?array
    {
        $logo = $this->logo;
        if (! $logo instanceof TemporaryUploadedFile) {
            return null;
        }

        $path = $logo->getRealPath();
        if (! $path || ! is_file($path)) {
            return null;
        }

        $mime = (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $path);
        $allowed = ['image/png', 'image/svg+xml', 'image/svg', 'image/webp'];
        if (! in_array($mime, $allowed, true)) {
            if ($throwOnInvalid) {
                throw ValidationException::withMessages(['logo' => 'Format réel invalide. PNG, SVG ou WEBP uniquement.']);
            }

            return null;
        }

        $ext = $mime === 'image/webp' ? 'webp' : (str_contains($mime, 'svg') ? 'svg' : 'png');

        if ($ext !== 'svg') {
            $size = getimagesize($path);
            if ($size === false || $size[0] < 64 || $size[1] < 64) {
                if ($throwOnInvalid) {
                    throw ValidationException::withMessages(['logo' => 'Le logo doit faire au moins 64×64 px.']);
                }

                return null;
            }
        }

        return ['path' => $path, 'ext' => $ext, 'mime' => $mime, 'logo' => $logo];
    }

    #[Computed]
    public function headSnippet(): string
    {
        if (! $this->generation) {
            return '';
        }

        $file = $this->generation->storageDir().'/config/head-snippet.html';

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * Favicons réellement générés (pour la grille résultat).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function faviconAssets(): array
    {
        if (! $this->generation) {
            return [];
        }

        $out = [];
        foreach (BrandKitGenerator::FAVICON_SIZES as $size => $file) {
            if (is_file($this->generation->storageDir()."/favicons/{$file}")) {
                $out[$size] = $file;
            }
        }

        return $out;
    }

    /**
     * Social images réellement générées (pour la grille résultat).
     *
     * @return array<string, array{w: int, h: int, label: string, ratio: string}>
     */
    #[Computed]
    public function socialAssets(): array
    {
        if (! $this->generation) {
            return [];
        }

        $out = [];
        foreach (BrandKitGenerator::SOCIAL_FORMATS as $name => $fmt) {
            if (is_file($this->generation->storageDir()."/social/{$name}.png")) {
                $out[$name] = $fmt;
            }
        }

        return $out;
    }

    /**
     * Mockups réellement générés (pour la grille résultat).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function mockupAssets(): array
    {
        if (! $this->generation) {
            return [];
        }

        $files = [
            'phone-home.png' => 'Écran d\'accueil',
            'instagram-profile.png' => 'Profil Instagram',
            'browser-og.png' => 'Navigateur · carte OG',
            'appstore.png' => 'Fiche App Store',
        ];

        $out = [];
        foreach ($files as $file => $label) {
            if (is_file($this->generation->storageDir()."/mockups/{$file}")) {
                $out[$file] = $label;
            }
        }

        return $out;
    }

    /**
     * Fichiers livrés dans le ZIP, regroupés pour la grille de chips.
     *
     * @return list<string>
     */
    #[Computed]
    public function bonusFiles(): array
    {
        if (! $this->generation) {
            return [];
        }

        $files = [];
        foreach (['config', 'palette'] as $folder) {
            foreach (glob($this->generation->storageDir()."/{$folder}/*") ?: [] as $file) {
                $files[] = basename($file);
            }
        }

        return $files;
    }

    public function restart(): void
    {
        $this->reset('logo', 'brandName', 'description', 'siteUrl', 'twitterHandle', 'generation', 'colors');
        $this->exports = ['css', 'tailwind', 'bootstrap', 'html'];
        $this->bgDetected = false;
        $this->socialStyle = 'gradient';
        $this->logoSize = 'medium';
        $this->socialFormats = array_keys(BrandKitGenerator::SOCIAL_FORMATS);
        $this->mockups = array_keys(MockupComposer::SCENES);
        $this->includeFavicons = true;
        $this->showText = true;
        $this->textColor = 'auto';
        $this->textPosition = 'below';
        $this->state = 'upload';
    }

    /**
     * Strip <script> et attributs on* du SVG stocké (anti-XSS).
     */
    private function sanitizeSvg(string $svgPath): void
    {
        $svg = (string) file_get_contents($svgPath);
        $svg = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $svg) ?? $svg;
        $svg = preg_replace('/\bon\w+\s*=\s*"[^"]*"/i', '', $svg) ?? $svg;
        $svg = preg_replace("/\bon\w+\s*=\s*'[^']*'/i", '', $svg) ?? $svg;
        $svg = preg_replace('/(href|xlink:href)\s*=\s*([\'"])\s*javascript:[^\'"]*\2/i', '', $svg) ?? $svg;
        file_put_contents($svgPath, $svg);
    }

    private function cleanup(string $dir): void
    {
        foreach (glob("{$dir}/*") ?: [] as $file) {
            is_dir($file) ? array_map('unlink', glob("{$file}/*") ?: []) : @unlink($file);
            if (is_dir($file)) {
                @rmdir($file);
            }
        }
        @rmdir($dir);
    }

    public function render()
    {
        return view('livewire.kit-generator')
            ->layout('components.layouts.app');
    }
}
