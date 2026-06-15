@php
    use App\Services\BrandKitGenerator;
    $exportLabels = [
        'css' => ['icon' => '🎨', 'name' => 'CSS variables', 'desc' => 'palette.css + classes utilitaires'],
        'tailwind' => ['icon' => '🌬️', 'name' => 'Tailwind', 'desc' => 'tailwind.config.js + colors'],
        'bootstrap' => ['icon' => '🅱️', 'name' => 'Bootstrap', 'desc' => 'override SCSS + CSS variables'],
        'html' => ['icon' => '📄', 'name' => 'HTML preview', 'desc' => 'page démo prête à ouvrir'],
    ];
    $allSocialFormats = BrandKitGenerator::SOCIAL_FORMATS;
    $allScenes = \App\Services\MockupComposer::SCENES;
    $roleLabels = ['primary' => 'Primary', 'secondary' => 'Secondary', 'accent' => 'Accent', 'background' => 'Background', 'text' => 'Text'];
@endphp

<div class="relative">

    {{-- ============ ÉCRAN 1 + 2 : UPLOAD / GÉNÉRATION ============ --}}
    @if ($state === 'upload')
        <section class="text-center px-6 pt-12 pb-6 max-w-[720px] mx-auto">
            <h1 class="text-[34px] sm:text-[52px] font-bold leading-[1.1] mb-4">
                Upload ton logo,<br>repars avec ton <span class="text-accent">kit complet</span>.
            </h1>
            <p class="text-base sm:text-lg text-ink-alt leading-relaxed max-w-[520px] mx-auto">
                Favicons, OG image, headers réseaux sociaux, palette CSS, manifest PWA, meta SEO — tout dans un ZIP en 5 secondes.
            </p>
        </section>

        <form wire:submit="generate" class="max-w-[580px] mx-auto w-full px-5 sm:px-6"
              x-data="{ dragging: false }">

            {{-- Dropzone : on capture le drop en JS et on pousse le fichier via $wire.upload() --}}
            <div
                x-on:dragover.prevent="dragging = true"
                x-on:dragenter.prevent="dragging = true"
                x-on:dragleave.prevent="dragging = false"
                x-on:drop.prevent="dragging = false; if ($event.dataTransfer.files.length) $wire.upload('logo', $event.dataTransfer.files[0])"
                x-on:click="$refs.fileInput.click()"
                :class="dragging ? 'border-accent bg-bg-alt' : 'border-accent/30 bg-bg-alt/50'"
                class="relative block border-2 border-dashed rounded-[20px] px-6 py-12 sm:py-14 text-center cursor-pointer transition-all hover:border-accent hover:bg-bg-alt/80">
                <input x-ref="fileInput" type="file" wire:model="logo" accept="image/png,image/svg+xml,image/webp" class="hidden">

                <div wire:loading.remove wire:target="logo" class="pointer-events-none">
                    @if ($logo)
                        @if ($logo->isPreviewable())
                            <div class="w-24 h-24 mx-auto mb-3 rounded-[14px] bg-bg-alt border border-ink-alt/10 flex items-center justify-center p-2 overflow-hidden">
                                <img src="{{ $logo->temporaryUrl() }}" alt="Aperçu du logo" class="max-w-full max-h-full object-contain">
                            </div>
                        @else
                            <div class="text-4xl mb-4">✅</div>
                        @endif
                        <h3 class="font-title text-xl font-semibold mb-1">Logo prêt</h3>
                        <p class="text-ink-alt text-sm break-all">{{ $logo->getClientOriginalName() }}</p>
                        <p class="text-accent text-xs mt-2">Clique sur « Générer » ou dépose un autre fichier</p>
                    @else
                        <div class="text-5xl mb-4">📁</div>
                        <h3 class="font-title text-xl font-semibold mb-2">Glisse ton logo ici</h3>
                        <p class="text-ink-alt text-sm">ou clique pour choisir — PNG, SVG ou WEBP · max 5 MB</p>
                    @endif
                </div>

                <div wire:loading.flex wire:target="logo" class="flex-col items-center justify-center pointer-events-none">
                    <div class="text-4xl mb-3 animate-float">⏳</div>
                    <p class="text-ink-alt text-sm">Lecture du fichier…</p>
                </div>
            </div>

            @error('logo')
                <p class="mt-3 text-sm text-error">{{ $message }}</p>
            @enderror

            {{-- Nom de marque --}}
            <div class="mt-5">
                <label class="block text-sm text-ink-alt mb-2">Nom de ta marque (optionnel)</label>
                <input type="text" wire:model="brandName" placeholder="Ex: MonProjet, Acme, etc."
                       class="field w-full px-4 py-3.5 text-[15px]">
                @error('brandName') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
            </div>

            {{-- Options avancées : SEO / PWA --}}
            <div class="mt-4" x-data="{ open: false }">
                <button type="button" x-on:click="open = !open"
                        class="flex items-center gap-2 text-sm text-ink-alt hover:text-ink transition-colors">
                    <span x-text="open ? '▾' : '▸'"></span>
                    Options SEO &amp; PWA (optionnel)
                </button>

                <div x-show="open" x-cloak x-transition class="mt-3 space-y-4 bg-bg-alt/40 border border-border rounded-[14px] p-4">
                    <div>
                        <label class="block text-sm text-ink-alt mb-2">Description / tagline</label>
                        <input type="text" wire:model="description" maxlength="160"
                               placeholder="Une phrase qui décrit ta marque (meta description, OG, manifest)"
                               class="field w-full px-4 py-3 text-sm">
                        @error('description') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-ink-alt mb-2">URL du site</label>
                        <input type="url" wire:model="siteUrl" placeholder="https://monsite.com"
                               class="field w-full px-4 py-3 text-sm">
                        <p class="mt-1.5 text-xs text-ink-alt/70">Active canonical, og:url, sitemap et URLs absolues des images.</p>
                        @error('siteUrl') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm text-ink-alt mb-2">Handle X / Twitter</label>
                        <input type="text" wire:model="twitterHandle" placeholder="@montwitter"
                               class="field w-full px-4 py-3 text-sm">
                        @error('twitterHandle') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            @if ($logo)
                {{-- Avertissement fond détecté --}}
                @if ($bgDetected)
                    <div class="mt-4 bg-accent/[0.06] border border-accent/25 rounded-[14px] p-4">
                        <p class="text-sm text-ink mb-1">⚠️ Ton logo semble avoir un <strong>fond</strong>.</p>
                        <p class="text-xs text-ink-alt leading-relaxed">Pour des favicons et visuels nickel, détoure-le d'abord (PNG transparent) puis ré-upload-le.</p>
                        <a href="https://www.remove.bg/upload" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1.5 mt-2.5 text-xs font-medium text-accent hover:underline">
                            🔗 Détourer mon logo sur remove.bg →
                        </a>
                    </div>
                @endif

                {{-- Éditeur de palette --}}
                @if ($colors)
                    <div class="mt-4">
                        <label class="block text-sm text-ink-alt mb-2">Palette extraite — clique pour ajuster</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($roleLabels as $role => $label)
                                <div class="flex-1 min-w-[calc(33%-6px)] sm:min-w-0 text-center">
                                    <label class="block rounded-[10px] h-12 border border-ink-alt/10 cursor-pointer overflow-hidden relative"
                                           style="background: {{ $colors[$role] ?? '#000' }}">
                                        <input type="color" wire:model.live="colors.{{ $role }}"
                                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                    </label>
                                    <input type="text" wire:model.live.debounce.400ms="colors.{{ $role }}"
                                           class="field w-full mt-1 px-1.5 py-1 text-[11px] font-mono text-center uppercase">
                                    <span class="block text-[10px] text-ink-alt mt-0.5">{{ $label }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Personnalisation des visuels --}}
                <div class="mt-4" x-data="{ open: false }">
                    <button type="button" x-on:click="open = !open"
                            class="flex items-center gap-2 text-sm text-ink-alt hover:text-ink transition-colors">
                        <span x-text="open ? '▾' : '▸'"></span>
                        Personnaliser les visuels &amp; formats
                    </button>

                    <div x-show="open" x-cloak x-transition class="mt-3 space-y-5 bg-bg-alt/40 border border-border rounded-[14px] p-4">
                        {{-- Style social --}}
                        <div>
                            <span class="block text-sm text-ink-alt mb-2">Fond des social images</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['gradient' => 'Dégradé', 'solid' => 'Couleur unie', 'light' => 'Clair', 'dark' => 'Sombre', 'transparent' => 'Transparent'] as $val => $lbl)
                                    <label class="text-xs px-3 py-1.5 rounded-full border cursor-pointer transition-colors {{ $socialStyle === $val ? 'border-accent text-accent bg-accent/10' : 'border-border text-ink-alt' }}">
                                        <input type="radio" wire:model.live="socialStyle" value="{{ $val }}" class="hidden">
                                        {{ $lbl }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Taille du logo --}}
                        <div>
                            <span class="block text-sm text-ink-alt mb-2">Taille du logo sur les visuels</span>
                            <div class="flex gap-2">
                                @foreach (['small' => 'Petit', 'medium' => 'Moyen', 'large' => 'Grand'] as $val => $lbl)
                                    <label class="flex-1 text-center text-xs px-3 py-1.5 rounded-[10px] border cursor-pointer transition-colors {{ $logoSize === $val ? 'border-accent text-accent bg-accent/10' : 'border-border text-ink-alt' }}">
                                        <input type="radio" wire:model="logoSize" value="{{ $val }}" class="hidden">
                                        {{ $lbl }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Texte sur les visuels --}}
                        <div>
                            <label class="flex items-center gap-2.5 cursor-pointer mb-2">
                                <input type="checkbox" wire:model.live="showText" class="accent-accent w-4 h-4">
                                <span class="text-sm text-ink">Afficher le nom de marque sur les visuels</span>
                            </label>
                            <div class="flex flex-wrap gap-2 pl-6 {{ $showText ? '' : 'opacity-40 pointer-events-none' }}">
                                @foreach (['auto' => 'Couleur auto', 'light' => 'Texte clair', 'dark' => 'Texte foncé'] as $val => $lbl)
                                    <label class="text-xs px-3 py-1.5 rounded-full border cursor-pointer {{ $textColor === $val ? 'border-accent text-accent bg-accent/10' : 'border-border text-ink-alt' }}">
                                        <input type="radio" wire:model="textColor" value="{{ $val }}" class="hidden">{{ $lbl }}
                                    </label>
                                @endforeach
                                @foreach (['below' => 'Sous le logo', 'bottom' => 'En bas'] as $val => $lbl)
                                    <label class="text-xs px-3 py-1.5 rounded-full border cursor-pointer {{ $textPosition === $val ? 'border-accent text-accent bg-accent/10' : 'border-border text-ink-alt' }}">
                                        <input type="radio" wire:model="textPosition" value="{{ $val }}" class="hidden">{{ $lbl }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Favicons --}}
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input type="checkbox" wire:model="includeFavicons" class="accent-accent w-4 h-4">
                            <span class="text-sm text-ink">Inclure les favicons (7 fichiers + .ico)</span>
                        </label>

                        {{-- Sélection des formats sociaux --}}
                        <div>
                            <span class="block text-sm text-ink-alt mb-2">Formats sociaux à générer</span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach ($allSocialFormats as $key => $fmt)
                                    <label class="flex items-center gap-2 text-xs text-ink-alt cursor-pointer">
                                        <input type="checkbox" wire:model="socialFormats" value="{{ $key }}" class="accent-accent w-3.5 h-3.5 shrink-0">
                                        <span class="truncate">{{ $fmt['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Sélection des mockups --}}
                        <div>
                            <span class="block text-sm text-ink-alt mb-2">Mockups à générer</span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                @foreach ($allScenes as $key => $label)
                                    <label class="flex items-center gap-2 text-xs text-ink-alt cursor-pointer">
                                        <input type="checkbox" wire:model="mockups" value="{{ $key }}" class="accent-accent w-3.5 h-3.5 shrink-0">
                                        <span class="truncate">{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Overrides framework à la demande --}}
            <div class="mt-5">
                <label class="block text-sm text-ink-alt mb-2">Overrides à inclure</label>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($exportLabels as $key => $meta)
                        <label class="flex items-start gap-2.5 bg-bg-alt/60 border border-border rounded-[12px] px-3.5 py-3 cursor-pointer hover:border-accent/40 transition-colors has-[:checked]:border-accent/60">
                            <input type="checkbox" wire:model="exports" value="{{ $key }}"
                                   class="mt-0.5 accent-accent w-4 h-4 shrink-0">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-ink">{{ $meta['icon'] }} {{ $meta['name'] }}</span>
                                <span class="block text-xs text-ink-alt leading-tight">{{ $meta['desc'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <button type="submit" wire:loading.attr="disabled" wire:target="generate,logo"
                    @disabled(! $logo)
                    class="btn-accent block w-full mt-5 py-4 text-[17px]">
                ⚡ Générer mon kit
            </button>
        </form>

        {{-- Features grid --}}
        <section class="max-w-[900px] mx-auto mt-16 px-6">
            <h2 class="font-title text-base font-medium text-ink-alt text-center uppercase tracking-[2px] mb-8">
                Ce que tu récupères
            </h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                @foreach ([
                    ['🎯', '7 Favicons', '16px → 512px + favicon.ico multi-size'],
                    ['🖼️', '9 Social images', 'OG, X, LinkedIn, Insta 1:1, Story 9:16, YouTube 16:9…'],
                    ['🎨', 'Palette complète', 'CSS, Tailwind, Bootstrap, JSON'],
                    ['📲', 'Manifest PWA', 'manifest.json prêt, icône maskable'],
                    ['🧩', 'Meta SEO', 'head-snippet : OG, Twitter card, canonical'],
                    ['📦', '1 ZIP propre', 'Arborescence rangée + README'],
                ] as [$icon, $title, $desc])
                    <div class="bg-bg-alt border border-ink-alt/10 rounded-[16px] p-6 text-center hover:border-accent/20 transition-colors">
                        <div class="text-3xl mb-3">{{ $icon }}</div>
                        <h3 class="font-title text-[15px] font-semibold mb-1.5">{{ $title }}</h3>
                        <p class="text-[13px] text-ink-alt leading-snug">{{ $desc }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Overlay génération (cosmétique) --}}
        <div wire:loading.flex wire:target="generate" x-data="kitProgress()" x-cloak
             class="fixed inset-0 z-50 bg-bg/95 backdrop-blur-sm flex-col items-center justify-center px-6">
            <div class="w-20 h-20 rounded-[20px] bg-bg-alt border border-ink-alt/10 flex items-center justify-center mb-8 animate-float">
                <span class="text-4xl">🎨</span>
            </div>
            <h2 class="font-title text-2xl font-semibold mb-8 text-center">Génération en cours…</h2>

            <div class="w-full max-w-[480px] mb-8">
                <div class="w-full h-2 bg-bg-alt rounded-full overflow-hidden">
                    <div class="h-full bg-accent rounded-full transition-all duration-500" :style="`width: ${pct}%`"></div>
                </div>
                <div class="text-right text-[13px] text-ink-alt mt-2 tabular-nums" x-text="`${pct}%`"></div>
            </div>

            <div class="w-full max-w-[480px] flex flex-col gap-3">
                <template x-for="(step, i) in steps" :key="i">
                    <div class="flex items-center gap-3.5 px-4 py-3 rounded-[12px] transition-all"
                         :class="i < current ? 'bg-accent/[0.06]' : (i === current ? 'bg-bg-alt' : '')">
                        <div class="w-7 h-7 rounded-full flex items-center justify-center text-sm shrink-0"
                             :class="i < current ? 'bg-accent text-bg' : (i === current ? 'border-2 border-accent' : 'border-2 border-ink-alt/20')">
                            <span x-show="i < current">✓</span>
                            <span x-show="i === current" class="w-2 h-2 rounded-full bg-accent" style="animation: pulse-dot 1.2s ease-in-out infinite"></span>
                        </div>
                        <span :class="i <= current ? 'text-ink' : 'text-ink-alt/50'" x-text="step"></span>
                    </div>
                </template>
            </div>
        </div>
    @endif

    {{-- ============ ÉCRAN 3 : RÉSULTAT ============ --}}
    @if ($state === 'result' && $generation)
        @php $palette = $generation->palette ?? []; @endphp
        <div class="max-w-[900px] mx-auto px-5 sm:px-6 pt-8 pb-12 w-full">

            <div class="text-center mb-10">
                <h1 class="font-title text-[28px] sm:text-4xl font-bold mb-6">Ton kit est <span class="text-accent">prêt</span> !</h1>
                <div class="flex gap-3 justify-center flex-wrap">
                    <a href="{{ route('kit.download', $generation) }}"
                       class="btn-accent px-10 py-4 text-[17px]">
                        ⬇ Télécharger le ZIP ({{ number_format($generation->zip_size / 1024, 0, ',', ' ') }} KB)
                    </a>
                    <button type="button" wire:click="restart" class="btn-ghost px-7 py-4 text-[15px]">
                        ↻ Refaire avec un autre logo
                    </button>
                </div>
            </div>

            {{-- Palette --}}
            <section class="mt-12">
                <h2 class="font-title text-sm font-medium text-ink-alt uppercase tracking-[2px] mb-5 pb-3 border-b border-ink-alt/10">
                    Palette extraite
                </h2>
                <div class="flex flex-wrap gap-3">
                    @foreach ($palette as $role => $hex)
                        <div class="flex-1 min-w-[calc(50%-6px)] sm:min-w-0 text-center" x-data="copyButton('{{ $hex }}')">
                            <div class="h-[72px] rounded-[12px] mb-2.5 border border-ink-alt/10" style="background: {{ $hex }}"></div>
                            <div class="font-mono text-[13px] text-ink uppercase">{{ $hex }}</div>
                            <div class="text-xs text-ink-alt mb-1.5 capitalize">{{ $role }}</div>
                            <button type="button" x-on:click="copy"
                                    class="text-[11px] text-accent bg-accent/[0.08] border border-accent/15 px-2.5 py-1 rounded-md hover:bg-accent/15 transition-colors">
                                <span x-text="copied ? 'Copié ✓' : 'Copier'"></span>
                            </button>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Favicons --}}
            @if ($this->faviconAssets)
            <section class="mt-12">
                <h2 class="font-title text-sm font-medium text-ink-alt uppercase tracking-[2px] mb-5 pb-3 border-b border-ink-alt/10">
                    Favicons ({{ count($this->faviconAssets) + 1 }} fichiers)
                </h2>
                <div class="flex items-end gap-4 flex-wrap">
                    @foreach ($this->faviconAssets as $size => $file)
                        @php $box = min(88, max(40, (int) round($size / 6 + 36))); @endphp
                        <div class="text-center">
                            <div class="bg-bg-alt border border-ink-alt/10 rounded-[10px] flex items-center justify-center mb-1.5 mx-auto p-2"
                                 style="width: {{ $box }}px; height: {{ $box }}px;">
                                <img src="{{ route('kit.preview', ['generation' => $generation, 'category' => 'favicons', 'file' => $file]) }}"
                                     alt="favicon {{ $size }}" class="max-w-full max-h-full object-contain">
                            </div>
                            <div class="text-[11px] text-ink-alt">{{ $size }}px</div>
                        </div>
                    @endforeach
                    <div class="bg-bg-alt border border-ink-alt/10 rounded-[10px] px-5 h-20 flex flex-col items-center justify-center text-center">
                        <span class="font-mono text-[13px] text-ink">.ico</span>
                        <small class="text-[11px] text-ink-alt mt-0.5">16+32+48</small>
                    </div>
                </div>
            </section>
            @endif

            {{-- Social images --}}
            @if ($this->socialAssets)
            <section class="mt-12">
                <h2 class="font-title text-sm font-medium text-ink-alt uppercase tracking-[2px] mb-5 pb-3 border-b border-ink-alt/10">
                    Social images ({{ count($this->socialAssets) }} fichiers)
                </h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach ($this->socialAssets as $name => $fmt)
                        <div class="bg-bg-alt border border-ink-alt/10 rounded-[12px] overflow-hidden">
                            <div class="w-full bg-surface flex items-center justify-center" style="aspect-ratio: {{ $fmt['w'] }} / {{ $fmt['h'] }}; max-height: 180px;">
                                <img src="{{ route('kit.preview', ['generation' => $generation, 'category' => 'social', 'file' => $name . '.png']) }}"
                                     alt="{{ $fmt['label'] }}" class="w-full h-full object-contain" loading="lazy">
                            </div>
                            <div class="px-3.5 py-2.5 flex justify-between items-center gap-2">
                                <span class="text-[13px] font-medium truncate">{{ $fmt['label'] }}</span>
                                <span class="text-[11px] text-ink-alt font-mono shrink-0">{{ $fmt['w'] }}×{{ $fmt['h'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            {{-- Mockups --}}
            @if ($this->mockupAssets)
            <section class="mt-12">
                <h2 class="font-title text-sm font-medium text-ink-alt uppercase tracking-[2px] mb-5 pb-3 border-b border-ink-alt/10">
                    Mockups ({{ count($this->mockupAssets) }})
                </h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach ($this->mockupAssets as $file => $label)
                        <div class="bg-bg-alt border border-ink-alt/10 rounded-[12px] overflow-hidden">
                            <div class="w-full bg-surface flex items-center justify-center p-3" style="min-height: 160px; max-height: 320px;">
                                <img src="{{ route('kit.preview', ['generation' => $generation, 'category' => 'mockups', 'file' => $file]) }}"
                                     alt="{{ $label }}" class="max-w-full max-h-[300px] object-contain rounded-[6px]" loading="lazy">
                            </div>
                            <div class="px-3.5 py-2.5">
                                <span class="text-[13px] font-medium">{{ $label }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            {{-- Config + SEO --}}
            <section class="mt-12">
                <h2 class="font-title text-sm font-medium text-ink-alt uppercase tracking-[2px] mb-5 pb-3 border-b border-ink-alt/10">
                    Meta SEO &amp; PWA · head-snippet
                </h2>
                <div class="relative bg-surface border border-ink-alt/10 rounded-[12px] p-5 sm:p-6 mb-4"
                     x-data="copyButton(@js($this->headSnippet))">
                    <button type="button" x-on:click="copy"
                            class="absolute top-3 right-3 text-xs text-accent bg-accent/[0.08] border border-accent/15 px-3 py-1 rounded-md hover:bg-accent/15 transition-colors">
                        <span x-text="copied ? 'Copié ✓' : 'Copier le code'"></span>
                    </button>
                    <pre class="font-mono text-[12px] leading-relaxed text-ink-alt overflow-x-auto no-scrollbar whitespace-pre"><code>{{ $this->headSnippet }}</code></pre>
                </div>

                <div class="flex gap-2.5 flex-wrap">
                    @foreach ($this->bonusFiles as $file)
                        <div class="bg-bg-alt border border-ink-alt/10 rounded-[10px] px-4 py-2.5 text-[13px] flex items-center gap-2">
                            <span>📄</span>
                            <span class="text-ink">{{ $file }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Bottom CTA --}}
            <div class="mt-14 text-center pt-8 border-t border-ink-alt/10">
                <a href="{{ route('kit.download', $generation) }}" class="btn-accent inline-block px-10 py-4 text-[17px] mb-4">
                    ⬇ Télécharger le ZIP
                </a>
                <p class="text-[13px] text-ink-alt">Généré par <span class="text-accent">BrandKitOne</span> — Projet #06/52 · Sprint Factory</p>
            </div>
        </div>
    @endif
</div>
