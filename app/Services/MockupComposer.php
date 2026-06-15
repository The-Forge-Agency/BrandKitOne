<?php

namespace App\Services;

use App\Support\Color;
use Imagick;
use ImagickDraw;
use ImagickPixel;

class MockupComposer
{
    /** @var array<string, string> */
    public const SCENES = [
        'phone' => 'Écran d\'accueil mobile',
        'instagram' => 'Profil Instagram',
        'browser' => 'Navigateur desktop (carte OG)',
        'appstore' => 'Fiche App Store',
    ];

    /**
     * Compose les scènes demandées dans {dir}/mockups/.
     *
     * @param  array<string, string>  $palette
     * @param  list<string>  $scenes
     */
    public function compose(string $dir, array $palette, ?string $brandName, array $scenes): void
    {
        @mkdir("{$dir}/mockups", 0755, true);
        $name = $brandName ?: 'Brand';
        $handle = '@'.strtolower(preg_replace('/[^a-z0-9]/i', '', $name) ?: 'brand');

        foreach ($scenes as $scene) {
            match ($scene) {
                'phone' => $this->phoneHome($dir, $palette, $name),
                'instagram' => $this->instagram($dir, $palette, $name, $handle),
                'browser' => $this->browser($dir, $palette, $name),
                'appstore' => $this->appStore($dir, $palette, $name),
                default => null,
            };
        }
    }

    private function phoneHome(string $dir, array $palette, string $name): void
    {
        $w = 900;
        $h = 1800;
        $canvas = new Imagick;
        $canvas->newPseudoImage($w, $h, "gradient:{$palette['primary']}-{$palette['secondary']}");
        $canvas->setImageFormat('png');

        $this->text($canvas, '9:41', 70, 80, 36, '#ffffff', Imagick::ALIGN_LEFT);
        $this->text($canvas, '100%', $w - 70, 80, 32, '#ffffff', Imagick::ALIGN_RIGHT);

        $iconSize = 280;
        $icon = $this->appIcon($dir, $iconSize, $palette['background']);
        $ix = (int) (($w - $iconSize) / 2);
        $iy = (int) ($h * 0.32);
        $canvas->compositeImage($icon, Imagick::COMPOSITE_OVER, $ix, $iy);
        $icon->clear();

        $this->text($canvas, $name, $w / 2, $iy + $iconSize + 70, 44, '#ffffff');

        // Dock translucide
        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel('rgba(255,255,255,0.16)'));
        $dockTop = $h - 230;
        $draw->roundRectangle(60, $dockTop, $w - 60, $h - 70, 44, 44);
        $canvas->drawImage($draw);

        $small = $this->appIcon($dir, 120, $palette['background']);
        for ($i = 0; $i < 4; $i++) {
            $sx = 110 + $i * 175;
            $canvas->compositeImage($small, Imagick::COMPOSITE_OVER, $sx, $dockTop + 35);
        }
        $small->clear();

        $canvas->setImageCompressionQuality(88);
        $canvas->writeImage("{$dir}/mockups/phone-home.png");
        $canvas->clear();
    }

    private function instagram(string $dir, array $palette, string $name, string $handle): void
    {
        $w = 1080;
        $h = 1080;
        $canvas = new Imagick;
        $canvas->newImage($w, $h, new ImagickPixel('#ffffff'));
        $canvas->setImageFormat('png');

        $ink = '#1a1a2e';
        $muted = '#8e8e9a';

        $this->text($canvas, $handle, $w / 2, 70, 36, $ink);

        // Avatar circulaire
        $avatar = $this->circleAvatar($dir, 180, $palette['background']);
        $canvas->compositeImage($avatar, Imagick::COMPOSITE_OVER, 70, 120);
        $avatar->clear();

        // Stats
        $stats = [['128', 'posts'], ['8.4k', 'abonnés'], ['312', 'suivi']];
        $sx = 360;
        foreach ($stats as [$num, $label]) {
            $this->text($canvas, $num, $sx + 110, 190, 38, $ink);
            $this->text($canvas, $label, $sx + 110, 230, 26, $muted);
            $sx += 230;
        }

        $this->text($canvas, $name, 70, 360, 32, $ink, Imagick::ALIGN_LEFT);
        $this->text($canvas, 'Brand kit généré avec BrandKitOne ✦', 70, 405, 26, $muted, Imagick::ALIGN_LEFT);

        // Grille 3 colonnes
        $gridTop = 470;
        $cell = (int) (($w - 4 * 8) / 3);
        for ($row = 0; $row < 2; $row++) {
            for ($col = 0; $col < 3; $col++) {
                $tile = $this->gradientTile($dir, $cell, $cell, $palette, $row + $col);
                $tx = 8 + $col * ($cell + 8);
                $ty = $gridTop + $row * ($cell + 8);
                $canvas->compositeImage($tile, Imagick::COMPOSITE_OVER, $tx, $ty);
                $tile->clear();
            }
        }

        $canvas->setImageCompressionQuality(88);
        $canvas->writeImage("{$dir}/mockups/instagram-profile.png");
        $canvas->clear();
    }

    private function browser(string $dir, array $palette, string $name): void
    {
        $w = 1600;
        $h = 1000;
        $canvas = new Imagick;
        $canvas->newImage($w, $h, new ImagickPixel('#0f0f1a'));
        $canvas->setImageFormat('png');

        // Fenêtre
        $win = new ImagickDraw;
        $win->setFillColor(new ImagickPixel('#ffffff'));
        $win->roundRectangle(80, 70, $w - 80, $h - 70, 22, 22);
        $canvas->drawImage($win);

        // Barre de titre
        $bar = new ImagickDraw;
        $bar->setFillColor(new ImagickPixel('#f1f1f4'));
        $bar->roundRectangle(80, 70, $w - 80, 160, 22, 22);
        $bar->rectangle(80, 130, $w - 80, 160);
        $canvas->drawImage($bar);

        foreach ([['#ff5f57', 130], ['#febc2e', 170], ['#28c840', 210]] as [$c, $cx]) {
            $dot = new ImagickDraw;
            $dot->setFillColor(new ImagickPixel($c));
            $dot->circle($cx, 115, $cx, 124);
            $canvas->drawImage($dot);
        }

        // Barre d'adresse
        $addr = new ImagickDraw;
        $addr->setFillColor(new ImagickPixel('#ffffff'));
        $addr->roundRectangle(280, 95, $w - 280, 140, 22, 22);
        $canvas->drawImage($addr);

        $faviconPath = "{$dir}/favicons/favicon-32x32.png";
        $favicon = is_file($faviconPath)
            ? new Imagick($faviconPath)
            : $this->appIcon($dir, 28, $palette['background']);
        $favicon->resizeImage(26, 26, Imagick::FILTER_LANCZOS, 1, true);
        $canvas->compositeImage($favicon, Imagick::COMPOSITE_OVER, 305, 104);
        $favicon->clear();
        $this->text($canvas, strtolower($name).'.com', 350, 127, 26, '#5a5a6a', Imagick::ALIGN_LEFT);

        // Carte OG (link preview)
        $cardX = 280;
        $cardY = 240;
        $cardW = $w - 560;
        $card = $this->ogCard($dir, $palette, $name, $cardW, 520);
        $canvas->compositeImage($card, Imagick::COMPOSITE_OVER, $cardX, $cardY);
        $card->clear();

        $canvas->setImageCompressionQuality(88);
        $canvas->writeImage("{$dir}/mockups/browser-og.png");
        $canvas->clear();
    }

    private function appStore(string $dir, array $palette, string $name): void
    {
        $w = 1080;
        $h = 1080;
        $canvas = new Imagick;
        $canvas->newImage($w, $h, new ImagickPixel('#ffffff'));
        $canvas->setImageFormat('png');

        $ink = '#1a1a2e';
        $muted = '#8e8e9a';

        $icon = $this->appIcon($dir, 200, $palette['background']);
        $canvas->compositeImage($icon, Imagick::COMPOSITE_OVER, 70, 80);
        $icon->clear();

        $this->text($canvas, $name, 300, 150, 48, $ink, Imagick::ALIGN_LEFT);
        $this->text($canvas, 'Brand kit · Outils', 300, 200, 28, $muted, Imagick::ALIGN_LEFT);

        // Bouton OBTENIR
        $btn = new ImagickDraw;
        $btn->setFillColor(new ImagickPixel($palette['primary']));
        $btn->roundRectangle(300, 230, 470, 285, 27, 27);
        $canvas->drawImage($btn);
        $this->text($canvas, 'OBTENIR', 385, 268, 26, Color::contrastText($palette['primary']));

        // Note
        $this->text($canvas, '4,8  ★★★★★', 70, 380, 30, $muted, Imagick::ALIGN_LEFT);

        // Captures (mini phones)
        $shotW = 300;
        $shotH = 560;
        for ($i = 0; $i < 3; $i++) {
            $shot = $this->phoneShot($dir, $palette, $name, $shotW, $shotH, $i);
            $canvas->compositeImage($shot, Imagick::COMPOSITE_OVER, 70 + $i * 330, 440);
            $shot->clear();
        }

        $canvas->setImageCompressionQuality(88);
        $canvas->writeImage("{$dir}/mockups/appstore.png");
        $canvas->clear();
    }

    // --- Helpers ---

    private function appIcon(string $dir, int $size, string $bg): Imagick
    {
        $tile = new Imagick;
        $tile->newImage($size, $size, new ImagickPixel($bg));
        $tile->setImageFormat('png');

        $logo = new Imagick("{$dir}/working.png");
        $ls = (int) ($size * 0.64);
        $logo->resizeImage($ls, $ls, Imagick::FILTER_LANCZOS, 1, true);
        $ox = (int) (($size - $logo->getImageWidth()) / 2);
        $oy = (int) (($size - $logo->getImageHeight()) / 2);
        $tile->compositeImage($logo, Imagick::COMPOSITE_OVER, $ox, $oy);
        $logo->clear();

        $this->applyRoundedCorners($tile, (int) ($size * 0.22));

        return $tile;
    }

    private function circleAvatar(string $dir, int $size, string $bg): Imagick
    {
        $tile = new Imagick;
        $tile->newImage($size, $size, new ImagickPixel($bg));
        $tile->setImageFormat('png');

        $logo = new Imagick("{$dir}/working.png");
        $ls = (int) ($size * 0.62);
        $logo->resizeImage($ls, $ls, Imagick::FILTER_LANCZOS, 1, true);
        $tile->compositeImage($logo, Imagick::COMPOSITE_OVER, (int) (($size - $logo->getImageWidth()) / 2), (int) (($size - $logo->getImageHeight()) / 2));
        $logo->clear();

        $this->applyCircle($tile);

        return $tile;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function gradientTile(string $dir, int $w, int $h, array $palette, int $seed): Imagick
    {
        $pair = $seed % 2 === 0
            ? "{$palette['primary']}-{$palette['secondary']}"
            : "{$palette['secondary']}-{$palette['accent']}";
        $tile = new Imagick;
        $tile->newPseudoImage($w, $h, "gradient:{$pair}");
        $tile->setImageFormat('png');

        $logo = new Imagick("{$dir}/working.png");
        $ls = (int) ($w * 0.4);
        $logo->resizeImage($ls, $ls, Imagick::FILTER_LANCZOS, 1, true);
        $tile->compositeImage($logo, Imagick::COMPOSITE_OVER, (int) (($w - $logo->getImageWidth()) / 2), (int) (($h - $logo->getImageHeight()) / 2));
        $logo->clear();

        return $tile;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function ogCard(string $dir, array $palette, string $name, int $w, int $h): Imagick
    {
        $card = new Imagick;
        $card->newImage($w, $h, new ImagickPixel('#ffffff'));
        $card->setImageFormat('png');

        $imgH = (int) ($h * 0.72);
        $banner = new Imagick;
        $banner->newPseudoImage($w, $imgH, "gradient:{$palette['primary']}-{$palette['secondary']}");
        $logo = new Imagick("{$dir}/working.png");
        $ls = (int) ($imgH * 0.4);
        $logo->resizeImage($ls, $ls, Imagick::FILTER_LANCZOS, 1, true);
        $banner->compositeImage($logo, Imagick::COMPOSITE_OVER, (int) (($w - $logo->getImageWidth()) / 2), (int) (($imgH - $logo->getImageHeight()) / 2));
        $logo->clear();
        $card->compositeImage($banner, Imagick::COMPOSITE_OVER, 0, 0);
        $banner->clear();

        $this->text($card, $name, 40, $imgH + 55, 34, '#1a1a2e', Imagick::ALIGN_LEFT);
        $this->text($card, strtolower($name).'.com', 40, $imgH + 100, 26, '#8e8e9a', Imagick::ALIGN_LEFT);

        $this->applyRoundedCorners($card, 18);

        return $card;
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function phoneShot(string $dir, array $palette, string $name, int $w, int $h, int $seed): Imagick
    {
        $shot = new Imagick;
        $shot->newPseudoImage($w, $h, "gradient:{$palette['primary']}-{$palette['secondary']}");
        $shot->setImageFormat('png');

        $icon = $this->appIcon($dir, (int) ($w * 0.4), $palette['background']);
        $shot->compositeImage($icon, Imagick::COMPOSITE_OVER, (int) (($w - $icon->getImageWidth()) / 2), (int) ($h * 0.3));
        $icon->clear();
        $this->text($shot, $name, $w / 2, (int) ($h * 0.62), 30, '#ffffff');

        $this->applyRoundedCorners($shot, 36);

        return $shot;
    }

    /**
     * Applique des coins arrondis via un masque alpha (technique DST_IN, fiable en IM7).
     */
    private function applyRoundedCorners(Imagick $img, int $radius): void
    {
        $w = $img->getImageWidth();
        $h = $img->getImageHeight();

        $mask = new Imagick;
        $mask->newImage($w, $h, new ImagickPixel('transparent'));
        $mask->setImageFormat('png');
        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel('white'));
        $draw->roundRectangle(0, 0, $w - 1, $h - 1, $radius, $radius);
        $mask->drawImage($draw);

        $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
        $img->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $mask->clear();
    }

    private function applyCircle(Imagick $img): void
    {
        $w = $img->getImageWidth();
        $h = $img->getImageHeight();

        $mask = new Imagick;
        $mask->newImage($w, $h, new ImagickPixel('transparent'));
        $mask->setImageFormat('png');
        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel('white'));
        $draw->circle($w / 2, $h / 2, $w / 2, 1);
        $mask->drawImage($draw);

        $img->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
        $img->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $mask->clear();
    }

    private function text(Imagick $canvas, string $text, float $x, float $y, int $size, string $color, int $align = Imagick::ALIGN_CENTER): void
    {
        $draw = new ImagickDraw;
        $draw->setFont(resource_path('fonts/Inter-Bold.ttf'));
        $draw->setFontSize($size);
        $draw->setFillColor(new ImagickPixel($color));
        $draw->setTextAlignment($align);
        $canvas->annotateImage($draw, $x, $y, 0, $text);
    }
}
