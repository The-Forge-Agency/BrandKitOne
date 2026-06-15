<?php

namespace App\Services;

use App\Support\Color;
use Illuminate\Support\Str;
use Imagick;
use ImagickDraw;
use ImagickPixel;
use RuntimeException;
use ZipArchive;

class BrandKitGenerator
{
    /** @var array<int, string> */
    public const FAVICON_SIZES = [
        16 => 'favicon-16x16.png',
        32 => 'favicon-32x32.png',
        48 => 'favicon-48x48.png',
        180 => 'apple-touch-icon-180x180.png',
        192 => 'android-chrome-192x192.png',
        512 => 'android-chrome-512x512.png',
    ];

    /**
     * Formats sociaux couvrant tous les supports et ratios courants :
     * lien (1.91:1), bannières, carré (1:1), portrait (9:16), paysage (16:9).
     *
     * @var array<string, array{w: int, h: int, label: string, ratio: string}>
     */
    public const SOCIAL_FORMATS = [
        'og-image-1200x630' => ['w' => 1200, 'h' => 630, 'label' => 'OG / Lien (Facebook, X, Slack)', 'ratio' => '1.91:1'],
        'x-header-1500x500' => ['w' => 1500, 'h' => 500, 'label' => 'X / Twitter — Header', 'ratio' => '3:1'],
        'linkedin-banner-1584x396' => ['w' => 1584, 'h' => 396, 'label' => 'LinkedIn — Bannière', 'ratio' => '4:1'],
        'linkedin-post-1200x627' => ['w' => 1200, 'h' => 627, 'label' => 'LinkedIn — Post', 'ratio' => '1.91:1'],
        'facebook-cover-1640x856' => ['w' => 1640, 'h' => 856, 'label' => 'Facebook — Couverture', 'ratio' => '1.91:1'],
        'instagram-post-1080x1080' => ['w' => 1080, 'h' => 1080, 'label' => 'Instagram — Post (1:1)', 'ratio' => '1:1'],
        'instagram-story-1080x1920' => ['w' => 1080, 'h' => 1920, 'label' => 'Story / Reels / TikTok / Shorts (9:16)', 'ratio' => '9:16'],
        'youtube-banner-2560x1440' => ['w' => 2560, 'h' => 1440, 'label' => 'YouTube — Bannière (16:9)', 'ratio' => '16:9'],
        'youtube-thumbnail-1280x720' => ['w' => 1280, 'h' => 720, 'label' => 'YouTube / X — Thumbnail (16:9)', 'ratio' => '16:9'],
    ];

    /** @var list<string> */
    public const EXPORTS = ['css', 'tailwind', 'bootstrap', 'html'];

    /**
     * Lance le pipeline complet sur un dossier contenant original.{ext}.
     *
     * @param  array{name?: ?string, description?: ?string, url?: ?string, twitter?: ?string}  $meta
     * @param  list<string>  $exports  Overrides framework à générer (voir self::EXPORTS).
     * @param  array{palette?: ?array<string, string>, socialStyle?: string, logoScale?: float, socialFormats?: ?list<string>, mockups?: list<string>, includeFavicons?: bool, showText?: bool, textColor?: string, textPosition?: string}  $options
     * @return array{palette: array<string, string>, zip_filename: string, zip_size: int}
     */
    public function run(string $dir, string $ext, array $meta = [], array $exports = self::EXPORTS, array $options = []): array
    {
        $brandName = $meta['name'] ?? null;

        $this->normalize($dir, $ext);

        $palette = $this->validPalette($options['palette'] ?? null)
            ?? $this->extractPalette("{$dir}/working.png");

        if (($options['includeFavicons'] ?? true)) {
            $this->generateFavicons($dir);
        }

        $this->generateSocialImages($dir, $palette, $brandName, $options);
        $this->generateConfigFiles($dir, $palette, $meta);
        $this->generatePaletteFiles($dir, $palette, $brandName, $exports);

        if (! empty($options['mockups'])) {
            app(MockupComposer::class)->compose($dir, $palette, $brandName, $options['mockups']);
        }

        $zipFilename = $this->buildZip($dir, $ext, $brandName);

        return [
            'palette' => $palette,
            'zip_filename' => $zipFilename,
            'zip_size' => (int) filesize("{$dir}/{$zipFilename}"),
        ];
    }

    /**
     * Analyse un logo (sans générer le kit complet) : palette + détection de fond uni.
     * Utilisé pour la preview live côté formulaire (le fond détecté ne sert qu'à
     * afficher un avertissement + lien vers un outil de détourage).
     *
     * @return array{palette: array<string, string>, hasSolidBg: bool}
     */
    public function previewAnalysis(string $sourcePath, string $ext): array
    {
        $tmp = sys_get_temp_dir().'/bko_'.bin2hex(random_bytes(6));
        @mkdir($tmp, 0755, true);
        copy($sourcePath, "{$tmp}/original.{$ext}");

        try {
            $this->normalize($tmp, $ext);
            $hasSolidBg = $this->detectSolidBackground("{$tmp}/working.png");
            $palette = $this->extractPalette("{$tmp}/working.png");

            return ['palette' => $palette, 'hasSolidBg' => $hasSolidBg];
        } finally {
            foreach (glob("{$tmp}/*") ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
    }

    /**
     * Retourne la palette fournie si les 5 rôles sont des hex valides, sinon null.
     *
     * @param  array<string, string>|null  $palette
     * @return array<string, string>|null
     */
    private function validPalette(?array $palette): ?array
    {
        if (! $palette) {
            return null;
        }

        $roles = ['primary', 'secondary', 'accent', 'background', 'text'];
        $clean = [];
        foreach ($roles as $role) {
            if (! isset($palette[$role]) || ! Color::isValidHex($palette[$role])) {
                return null;
            }
            $clean[$role] = '#'.ltrim(strtolower($palette[$role]), '#');
        }

        return $clean;
    }

    /**
     * Détecte si le logo est posé sur un fond uni opaque (coins opaques et proches).
     * Sert uniquement à afficher un avertissement côté formulaire.
     */
    public function detectSolidBackground(string $workingPath): bool
    {
        $img = new Imagick($workingPath);
        $w = $img->getImageWidth();
        $h = $img->getImageHeight();

        $hexes = [];
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) {
            $px = $img->getImagePixelColor($x, $y);
            if ($px->getColorValue(Imagick::COLOR_ALPHA) < 0.9) {
                $img->clear();

                return false; // déjà transparent → rien à enlever
            }
            $c = $px->getColor();
            $hexes[] = Color::rgbToHex($c['r'], $c['g'], $c['b']);
        }

        $img->clear();

        foreach ($hexes as $a) {
            foreach ($hexes as $b) {
                if (Color::distance($a, $b) > 40) {
                    return false; // coins non uniformes → fond complexe
                }
            }
        }

        return true;
    }

    /**
     * Étape 1 — Normalise n'importe quel format d'entrée en working.png.
     */
    private function normalize(string $dir, string $ext): void
    {
        $original = "{$dir}/original.{$ext}";
        $working = "{$dir}/working.png";

        if ($ext === 'svg') {
            $this->normalizeSvg($original, $working);

            return;
        }

        $img = new Imagick($original);
        $img->setImageFormat('png');

        if ($img->getImageWidth() > 2048 || $img->getImageHeight() > 2048) {
            $img->resizeImage(2048, 2048, Imagick::FILTER_LANCZOS, 1, true);
        }

        $img->writeImage($working);
        $img->clear();
    }

    /**
     * Rasterise un SVG en PNG. Tente le rendu vectoriel Imagick (librsvg/MSVG) ;
     * si l'SVG est trop complexe pour le renderer (ex. image raster embarquée),
     * extrait l'image embarquée en data URI comme fallback sans dépendance.
     */
    private function normalizeSvg(string $original, string $working): void
    {
        try {
            $img = new Imagick;
            $img->setBackgroundColor(new ImagickPixel('transparent'));
            $img->setResolution(300, 300);
            $img->readImage($original);
            $img->setImageFormat('png');
            $img->resizeImage(1024, 1024, Imagick::FILTER_LANCZOS, 1, true);
            $img->writeImage($working);
            $img->clear();

            return;
        } catch (\ImagickException) {
            // On bascule sur l'extraction de l'image raster embarquée.
        }

        $svg = (string) file_get_contents($original);
        if (preg_match('/data:image\/(png|jpe?g|webp);base64,([A-Za-z0-9+\/=\s]+)/', $svg, $m)) {
            $binary = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
            if ($binary !== false) {
                $img = new Imagick;
                $img->readImageBlob($binary);
                $img->setImageFormat('png');
                if ($img->getImageWidth() > 2048 || $img->getImageHeight() > 2048) {
                    $img->resizeImage(2048, 2048, Imagick::FILTER_LANCZOS, 1, true);
                }
                $img->writeImage($working);
                $img->clear();

                return;
            }
        }

        throw new RuntimeException("Ce SVG n'a pas pu être converti. Essaie un export PNG ou WEBP de ton logo.");
    }

    /**
     * Étape 2 — Extrait 5 rôles de couleurs depuis le logo.
     *
     * @return array<string, string>
     */
    public function extractPalette(string $workingPath): array
    {
        $img = new Imagick($workingPath);

        // Aplatir la transparence sur un fond blanc neutre pour ne pas polluer le quantize.
        $flat = new Imagick;
        $flat->newImage($img->getImageWidth(), $img->getImageHeight(), new ImagickPixel('white'));
        $flat->compositeImage($img, Imagick::COMPOSITE_OVER, 0, 0);
        $flat->setImageFormat('png');
        $flat->quantizeImage(12, Imagick::COLORSPACE_SRGB, 0, false, false);

        $histogram = $flat->getImageHistogram();
        usort($histogram, fn ($a, $b) => $b->getColorCount() <=> $a->getColorCount());

        $colors = [];
        foreach ($histogram as $pixel) {
            $c = $pixel->getColor();
            $hex = Color::rgbToHex($c['r'], $c['g'], $c['b']);

            if (Color::isNearWhite($hex) || Color::isNearBlack($hex)) {
                continue;
            }

            // Fusionne les couleurs trop proches d'une déjà retenue.
            foreach ($colors as $kept) {
                if (Color::distance($hex, $kept) < 32) {
                    continue 2;
                }
            }

            $colors[] = $hex;
        }

        $img->clear();
        $flat->clear();

        return $this->assignRoles($colors);
    }

    /**
     * Attribue les rôles primary/secondary/accent/background/text avec fallbacks.
     *
     * @param  list<string>  $colors
     * @return array<string, string>
     */
    private function assignRoles(array $colors): array
    {
        // Logo entièrement blanc/noir : on retombe sur l'accent de la marque.
        $primary = $colors[0] ?? '#a3e635';
        $secondary = $colors[1] ?? Color::darken($primary, 25);
        $accent = $colors[2] ?? Color::lighten($primary, 30);

        return [
            'primary' => $primary,
            'secondary' => $secondary,
            'accent' => $accent,
            'background' => Color::lighten($primary, 90),
            'text' => Color::darken($primary, 82),
        ];
    }

    /**
     * Étape 3 — Génère les 6 favicons PNG + le favicon.ico multi-tailles.
     */
    private function generateFavicons(string $dir): void
    {
        @mkdir("{$dir}/favicons", 0755, true);

        foreach (self::FAVICON_SIZES as $size => $filename) {
            $logo = new Imagick("{$dir}/working.png");
            $logo->resizeImage($size, $size, Imagick::FILTER_LANCZOS, 1, true);

            $canvas = new Imagick;
            $canvas->newImage($size, $size, new ImagickPixel('transparent'));
            $canvas->setImageFormat('png');

            $offsetX = (int) (($size - $logo->getImageWidth()) / 2);
            $offsetY = (int) (($size - $logo->getImageHeight()) / 2);
            $canvas->compositeImage($logo, Imagick::COMPOSITE_OVER, $offsetX, $offsetY);
            $canvas->writeImage("{$dir}/favicons/{$filename}");

            $logo->clear();
            $canvas->clear();
        }

        $this->writeIco([
            "{$dir}/favicons/favicon-16x16.png",
            "{$dir}/favicons/favicon-32x32.png",
            "{$dir}/favicons/favicon-48x48.png",
        ], "{$dir}/favicons/favicon.ico");
    }

    /**
     * Compile un .ico en embarquant directement les PNG (supporté par tous les navigateurs).
     * Indépendant du delegate ICO d'Imagick.
     *
     * @param  list<string>  $pngPaths
     */
    private function writeIco(array $pngPaths, string $out): void
    {
        $images = [];
        foreach ($pngPaths as $path) {
            $data = (string) file_get_contents($path);
            $info = getimagesizefromstring($data);
            if ($info === false) {
                continue;
            }
            $images[] = [
                'width' => $info[0] >= 256 ? 0 : $info[0],
                'height' => $info[1] >= 256 ? 0 : $info[1],
                'data' => $data,
            ];
        }

        $count = count($images);
        $header = pack('vvv', 0, 1, $count);
        $directory = '';
        $offset = 6 + $count * 16;
        $body = '';

        foreach ($images as $image) {
            $len = strlen($image['data']);
            $directory .= pack(
                'CCCCvvVV',
                $image['width'],
                $image['height'],
                0, // palette
                0, // reserved
                1, // color planes
                32, // bits per pixel
                $len,
                $offset,
            );
            $body .= $image['data'];
            $offset += $len;
        }

        file_put_contents($out, $header.$directory.$body);
    }

    /**
     * Étape 4 — Compose les images réseaux sociaux selon les options de style/texte.
     *
     * @param  array<string, string>  $palette
     * @param  array{socialStyle?: string, logoScale?: float, socialFormats?: ?list<string>, showText?: bool, textColor?: string, textPosition?: string}  $options
     */
    private function generateSocialImages(string $dir, array $palette, ?string $brandName, array $options = []): void
    {
        @mkdir("{$dir}/social", 0755, true);

        $style = $options['socialStyle'] ?? 'gradient';
        $logoScale = $options['logoScale'] ?? 0.30;
        $selected = $options['socialFormats'] ?? null;
        $showText = ($options['showText'] ?? true) && $brandName;
        $textPosition = $options['textPosition'] ?? 'below';

        [$bgColor, $autoText] = $this->resolveSocialBackground($style, $palette);

        $textColor = match ($options['textColor'] ?? 'auto') {
            'light' => '#ffffff',
            'dark' => '#1a1a2e',
            default => $autoText,
        };

        foreach (self::SOCIAL_FORMATS as $name => $format) {
            if ($selected !== null && ! in_array($name, $selected, true)) {
                continue;
            }

            $width = $format['w'];
            $height = $format['h'];

            $canvas = new Imagick;
            if ($style === 'gradient') {
                $canvas->newPseudoImage($width, $height, "gradient:{$palette['primary']}-{$palette['secondary']}");
            } else {
                $canvas->newImage($width, $height, new ImagickPixel($bgColor));
            }
            $canvas->setImageFormat('png');

            $logo = new Imagick("{$dir}/working.png");
            $logoHeight = $height * $logoScale;
            $ratio = $logoHeight / $logo->getImageHeight();
            $logoWidth = $logo->getImageWidth() * $ratio;

            if ($logoWidth > $width * 0.6) {
                $logoWidth = $width * 0.6;
                $ratio = $logoWidth / $logo->getImageWidth();
                $logoHeight = $logo->getImageHeight() * $ratio;
            }

            if ($ratio > 2) {
                $logoWidth = $logo->getImageWidth() * 2;
                $logoHeight = $logo->getImageHeight() * 2;
            }

            $logo->resizeImage((int) $logoWidth, (int) $logoHeight, Imagick::FILTER_LANCZOS, 1, true);

            $x = (int) (($width - $logo->getImageWidth()) / 2);
            $y = (int) (($height - $logo->getImageHeight()) / 2);
            if ($showText && $textPosition === 'below') {
                $y -= (int) ($height * 0.05);
            }

            $canvas->compositeImage($logo, Imagick::COMPOSITE_OVER, $x, $y);

            if ($showText) {
                $draw = new ImagickDraw;
                $draw->setFont(resource_path('fonts/Inter-Bold.ttf'));
                $draw->setFontSize($height * 0.06);
                $draw->setFillColor(new ImagickPixel($textColor));
                $draw->setTextAlignment(Imagick::ALIGN_CENTER);

                $textY = $textPosition === 'bottom'
                    ? $height - ($height * 0.08)
                    : $y + $logo->getImageHeight() + ($height * 0.10);

                $canvas->annotateImage($draw, $width / 2, $textY, 0, $brandName);
            }

            $canvas->setImageCompressionQuality(85);
            $canvas->writeImage("{$dir}/social/{$name}.png");

            $logo->clear();
            $canvas->clear();
        }
    }

    /**
     * Couleur de fond + couleur de texte auto selon le style choisi.
     *
     * @param  array<string, string>  $palette
     * @return array{0: string, 1: string}
     */
    private function resolveSocialBackground(string $style, array $palette): array
    {
        return match ($style) {
            'solid' => [$palette['primary'], Color::contrastText($palette['primary'])],
            'light' => [$palette['background'], Color::contrastText($palette['background'])],
            'dark' => ['#0f0f1a', '#ffffff'],
            'transparent' => ['transparent', Color::contrastText($palette['primary'])],
            default => [$palette['primary'], Color::contrastText($palette['primary'])],
        };
    }

    /**
     * Étape 5 — Fichiers config : manifest PWA, browserconfig, head-snippet SEO complet, robots.txt.
     *
     * @param  array<string, string>  $palette
     * @param  array{name?: ?string, description?: ?string, url?: ?string, twitter?: ?string}  $meta
     */
    private function generateConfigFiles(string $dir, array $palette, array $meta): void
    {
        @mkdir("{$dir}/config", 0755, true);

        $name = $meta['name'] ?? null ?: 'My Brand';
        $short = $meta['name'] ?? null ?: 'Brand';
        $description = trim((string) ($meta['description'] ?? ''));
        $url = rtrim(trim((string) ($meta['url'] ?? '')), '/');
        $twitter = $this->normalizeHandle($meta['twitter'] ?? null);
        $assetBase = $url !== '' ? $url : '';

        $this->writeManifest($dir, $palette, $name, $short, $description, $url);
        $this->writeBrowserConfig($dir, $palette);
        $this->writeHeadSnippet($dir, $palette, $name, $description, $url, $twitter, $assetBase);
        $this->writeRobots($dir, $url);
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function writeManifest(string $dir, array $palette, string $name, string $short, string $description, string $url): void
    {
        $manifest = array_filter([
            'name' => $name,
            'short_name' => $short,
            'description' => $description !== '' ? $description : null,
            'lang' => 'fr',
            'dir' => 'ltr',
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'theme_color' => $palette['primary'],
            'background_color' => $palette['background'],
            'icons' => [
                ['src' => '/android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], fn ($v) => $v !== null);

        file_put_contents(
            "{$dir}/config/manifest.json",
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function writeBrowserConfig(string $dir, array $palette): void
    {
        $xml = <<<XML
        <?xml version="1.0" encoding="utf-8"?>
        <browserconfig>
          <msapplication>
            <tile>
              <square150x150logo src="/android-chrome-192x192.png"/>
              <TileColor>{$palette['primary']}</TileColor>
            </tile>
          </msapplication>
        </browserconfig>
        XML;

        file_put_contents("{$dir}/config/browserconfig.xml", $xml);
    }

    /**
     * Head-snippet copier-coller : favicons + SEO + Open Graph + Twitter Card + PWA.
     *
     * @param  array<string, string>  $palette
     */
    private function writeHeadSnippet(string $dir, array $palette, string $name, string $description, string $url, string $twitter, string $assetBase): void
    {
        $e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $ogImage = ($assetBase !== '' ? $assetBase : '').'/og-image-1200x630.png';

        $lines = [
            '<!-- Primary Meta Tags -->',
            '<title>'.$e($name).'</title>',
            '<meta name="title" content="'.$e($name).'">',
        ];

        if ($description !== '') {
            $lines[] = '<meta name="description" content="'.$e($description).'">';
        }
        if ($url !== '') {
            $lines[] = '<link rel="canonical" href="'.$e($url).'">';
        }

        $lines = array_merge($lines, [
            '<meta name="theme-color" content="'.$palette['primary'].'">',
            '',
            '<!-- Favicons & PWA -->',
            '<link rel="icon" type="image/x-icon" href="/favicon.ico">',
            '<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">',
            '<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">',
            '<link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">',
            '<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon-180x180.png">',
            '<link rel="manifest" href="/manifest.json">',
            '',
            '<!-- Open Graph / Facebook -->',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.$e($name).'">',
            '<meta property="og:title" content="'.$e($name).'">',
        ]);

        if ($description !== '') {
            $lines[] = '<meta property="og:description" content="'.$e($description).'">';
        }
        if ($url !== '') {
            $lines[] = '<meta property="og:url" content="'.$e($url).'">';
        }

        $lines = array_merge($lines, [
            '<meta property="og:image" content="'.$e($ogImage).'">',
            '<meta property="og:image:width" content="1200">',
            '<meta property="og:image:height" content="630">',
            '',
            '<!-- Twitter / X -->',
            '<meta name="twitter:card" content="summary_large_image">',
            '<meta name="twitter:title" content="'.$e($name).'">',
        ]);

        if ($description !== '') {
            $lines[] = '<meta name="twitter:description" content="'.$e($description).'">';
        }
        if ($twitter !== '') {
            $lines[] = '<meta name="twitter:site" content="'.$e($twitter).'">';
            $lines[] = '<meta name="twitter:creator" content="'.$e($twitter).'">';
        }

        $lines[] = '<meta name="twitter:image" content="'.$e($ogImage).'">';

        file_put_contents("{$dir}/config/head-snippet.html", implode("\n", $lines)."\n");
    }

    private function writeRobots(string $dir, string $url): void
    {
        $lines = ['User-agent: *', 'Allow: /'];
        if ($url !== '') {
            $lines[] = '';
            $lines[] = "Sitemap: {$url}/sitemap.xml";
        }

        file_put_contents("{$dir}/config/robots.txt", implode("\n", $lines)."\n");
    }

    private function normalizeHandle(?string $handle): string
    {
        $handle = trim((string) $handle);
        if ($handle === '') {
            return '';
        }

        return '@'.ltrim($handle, '@');
    }

    /**
     * Étape 6 — Fichiers palette : palette.json toujours, puis les overrides
     * framework demandés (CSS, Tailwind, Bootstrap, HTML).
     *
     * @param  array<string, string>  $palette
     * @param  list<string>  $exports
     */
    private function generatePaletteFiles(string $dir, array $palette, ?string $brandName, array $exports): void
    {
        @mkdir("{$dir}/palette", 0755, true);

        $json = [
            'primary' => ['hex' => $palette['primary'], 'name' => 'Primary'],
            'secondary' => ['hex' => $palette['secondary'], 'name' => 'Secondary'],
            'accent' => ['hex' => $palette['accent'], 'name' => 'Accent'],
            'background' => ['hex' => $palette['background'], 'name' => 'Background'],
            'text' => ['hex' => $palette['text'], 'name' => 'Text'],
        ];

        file_put_contents(
            "{$dir}/palette/palette.json",
            json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        if (in_array('css', $exports, true)) {
            file_put_contents("{$dir}/palette/palette.css", $this->cssOverride($palette));
        }

        if (in_array('tailwind', $exports, true)) {
            file_put_contents("{$dir}/palette/tailwind-colors.js", $this->tailwindColors($palette));
            file_put_contents("{$dir}/palette/tailwind.config.js", $this->tailwindConfig($palette));
        }

        if (in_array('bootstrap', $exports, true)) {
            file_put_contents("{$dir}/palette/bootstrap-overrides.scss", $this->bootstrapScss($palette));
            file_put_contents("{$dir}/palette/bootstrap-overrides.css", $this->bootstrapCss($palette));
        }

        if (in_array('html', $exports, true)) {
            file_put_contents("{$dir}/palette/preview.html", $this->htmlPreview($palette, $brandName));
        }
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function cssOverride(array $palette): string
    {
        return <<<CSS
        :root {
          --color-primary: {$palette['primary']};
          --color-secondary: {$palette['secondary']};
          --color-accent: {$palette['accent']};
          --color-background: {$palette['background']};
          --color-text: {$palette['text']};
        }

        .bg-primary { background-color: var(--color-primary); }
        .bg-secondary { background-color: var(--color-secondary); }
        .bg-accent { background-color: var(--color-accent); }
        .text-primary { color: var(--color-primary); }
        .text-accent { color: var(--color-accent); }
        .btn-primary {
          background-color: var(--color-primary);
          color: var(--color-background);
          border: none;
        }
        CSS;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function tailwindColors(array $palette): string
    {
        return <<<JS
        // Coller dans tailwind.config.js → theme.extend.colors
        module.exports = {
          primary: '{$palette['primary']}',
          secondary: '{$palette['secondary']}',
          accent: '{$palette['accent']}',
          background: '{$palette['background']}',
          text: '{$palette['text']}',
        }
        JS;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function tailwindConfig(array $palette): string
    {
        return <<<JS
        /** @type {import('tailwindcss').Config} */
        module.exports = {
          content: ['./**/*.{html,js,jsx,ts,tsx,vue,blade.php}'],
          theme: {
            extend: {
              colors: {
                primary: '{$palette['primary']}',
                secondary: '{$palette['secondary']}',
                accent: '{$palette['accent']}',
                background: '{$palette['background']}',
                text: '{$palette['text']}',
              },
            },
          },
          plugins: [],
        }
        JS;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function bootstrapScss(array $palette): string
    {
        return <<<SCSS
        // bootstrap-overrides.scss — à importer AVANT bootstrap :
        //   @import "bootstrap-overrides";
        //   @import "bootstrap/scss/bootstrap";
        \$primary:    {$palette['primary']};
        \$secondary:  {$palette['secondary']};
        \$info:       {$palette['accent']};
        \$body-bg:    {$palette['background']};
        \$body-color: {$palette['text']};

        \$theme-colors: (
          "primary":   \$primary,
          "secondary": \$secondary,
          "info":      \$info,
        );
        SCSS;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function bootstrapCss(array $palette): string
    {
        $primary = implode(', ', Color::hexToRgb($palette['primary']));
        $secondary = implode(', ', Color::hexToRgb($palette['secondary']));

        return <<<CSS
        /* bootstrap-overrides.css — surcharge les variables CSS de Bootstrap 5.
           À charger APRÈS bootstrap.css. */
        :root {
          --bs-primary: {$palette['primary']};
          --bs-primary-rgb: {$primary};
          --bs-secondary: {$palette['secondary']};
          --bs-secondary-rgb: {$secondary};
          --bs-body-bg: {$palette['background']};
          --bs-body-color: {$palette['text']};
        }
        .btn-primary {
          --bs-btn-bg: {$palette['primary']};
          --bs-btn-border-color: {$palette['primary']};
          --bs-btn-hover-bg: {$palette['secondary']};
          --bs-btn-hover-border-color: {$palette['secondary']};
        }
        CSS;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function htmlPreview(array $palette, ?string $brandName): string
    {
        $name = htmlspecialchars($brandName ?: 'Brand', ENT_QUOTES);
        $text = Color::contrastText($palette['primary']);

        return <<<HTML
        <!DOCTYPE html>
        <html lang="fr">
        <head>
          <meta charset="UTF-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title>{$name} — Brand Preview</title>
          <style>
            :root {
              --color-primary: {$palette['primary']};
              --color-secondary: {$palette['secondary']};
              --color-accent: {$palette['accent']};
              --color-background: {$palette['background']};
              --color-text: {$palette['text']};
            }
            * { box-sizing: border-box; margin: 0; }
            body { background: var(--color-background); color: var(--color-text); font-family: system-ui, sans-serif; padding: 48px 24px; }
            .wrap { max-width: 720px; margin: 0 auto; }
            h1 { color: var(--color-primary); font-size: 40px; margin-bottom: 8px; }
            p.lead { color: var(--color-secondary); margin-bottom: 32px; }
            .btn { display: inline-block; padding: 12px 24px; border-radius: 10px; background: var(--color-primary); color: {$text}; text-decoration: none; font-weight: 600; }
            .btn.accent { background: var(--color-accent); }
            .swatches { display: flex; gap: 12px; margin-top: 40px; flex-wrap: wrap; }
            .swatch { flex: 1; min-width: 110px; border-radius: 12px; overflow: hidden; border: 1px solid rgba(0,0,0,.1); }
            .swatch .color { height: 72px; }
            .swatch .label { padding: 8px 10px; font-size: 13px; font-family: monospace; }
          </style>
        </head>
        <body>
          <div class="wrap">
            <h1>{$name}</h1>
            <p class="lead">Aperçu de ta palette générée par BrandKitOne.</p>
            <a class="btn" href="#">Bouton primaire</a>
            <a class="btn accent" href="#">Bouton accent</a>
            <div class="swatches">
              <div class="swatch"><div class="color" style="background:{$palette['primary']}"></div><div class="label">{$palette['primary']}</div></div>
              <div class="swatch"><div class="color" style="background:{$palette['secondary']}"></div><div class="label">{$palette['secondary']}</div></div>
              <div class="swatch"><div class="color" style="background:{$palette['accent']}"></div><div class="label">{$palette['accent']}</div></div>
              <div class="swatch"><div class="color" style="background:{$palette['text']}"></div><div class="label">{$palette['text']}</div></div>
            </div>
          </div>
        </body>
        </html>
        HTML;
    }

    /**
     * Étape 7 — Compile le ZIP final avec une arborescence propre + README.
     */
    private function buildZip(string $dir, string $ext, ?string $brandName): string
    {
        $slug = Str::slug($brandName ?: 'brandkit') ?: 'brandkit';
        $zipFilename = "brandkit-{$slug}.zip";
        $zipPath = "{$dir}/{$zipFilename}";
        $root = "brandkit-{$slug}";

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le ZIP.');
        }

        foreach (['favicons', 'social', 'config', 'palette', 'mockups'] as $folder) {
            foreach (glob("{$dir}/{$folder}/*") ?: [] as $file) {
                $zip->addFile($file, "{$root}/{$folder}/".basename($file));
            }
        }

        $zip->addFile("{$dir}/original.{$ext}", "{$root}/logo-original.{$ext}");
        $zip->addFromString("{$root}/README.md", $this->readme($brandName));

        $zip->close();

        return $zipFilename;
    }

    private function readme(?string $brandName): string
    {
        $name = $brandName ?: 'ta marque';

        return <<<MD
        # Brand Kit — {$name}

        Généré par **BrandKitOne** · Upload ton logo, repars avec ton kit complet.

        ## Contenu

        - `favicons/` — 6 PNG (16 → 512px) + `favicon.ico` multi-tailles
        - `social/` — OG image, Twitter header, LinkedIn banner, YouTube banner
        - `config/` — `manifest.json`, `browserconfig.xml`, `head-snippet.html`
        - `palette/` — `palette.css`, `tailwind-colors.js`, `palette.json`
        - `logo-original.*` — ton logo d'origine

        ## Installation rapide

        1. Copie le contenu de `favicons/` et `config/` à la racine de ton site.
        2. Colle le contenu de `config/head-snippet.html` dans le `<head>` de tes pages.
        3. Utilise les fichiers de `palette/` pour brancher tes couleurs.

        Gratuit, sans compte, sans limite — BrandKitOne #06/52.
        MD;
    }
}
