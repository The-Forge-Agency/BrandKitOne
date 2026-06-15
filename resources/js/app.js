// Empêche le navigateur d'ouvrir un fichier déposé en dehors de la dropzone.
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('drop', (e) => e.preventDefault());

// Alpine est fourni par Livewire 4. On enregistre nos helpers avant son démarrage.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('copyButton', (text) => ({
        copied: false,
        copy() {
            navigator.clipboard.writeText(text).then(() => {
                this.copied = true;
                setTimeout(() => (this.copied = false), 1600);
            });
        },
    }));

    // Progress cosmétique de la génération. Le back fait tout d'un coup ;
    // on simule les étapes côté front pour l'effet "wow".
    window.Alpine.data('kitProgress', () => ({
        steps: [
            'Normalisation du logo',
            'Extraction de la palette',
            'Génération des favicons',
            'Composition des social images',
            'Fichiers config & overrides',
            'Compilation du ZIP',
        ],
        current: 0,
        pct: 0,
        timer: null,
        observer: null,
        init() {
            this.observer = new MutationObserver(() => {
                const visible = this.$el.style.display !== 'none';
                if (visible && !this.timer) {
                    this.start();
                } else if (!visible) {
                    this.stop();
                }
            });
            this.observer.observe(this.$el, { attributes: true, attributeFilter: ['style'] });
        },
        start() {
            this.current = 0;
            this.pct = 8;
            this.timer = setInterval(() => {
                if (this.current < this.steps.length - 1) {
                    this.current++;
                }
                this.pct = Math.min(96, Math.round(((this.current + 1) / this.steps.length) * 100));
                if (this.current >= this.steps.length - 1) {
                    clearInterval(this.timer);
                    this.timer = setInterval(() => {}, 1e9);
                }
            }, 600);
        },
        stop() {
            clearInterval(this.timer);
            this.timer = null;
        },
    }));
});
