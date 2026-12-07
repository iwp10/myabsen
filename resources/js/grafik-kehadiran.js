/**
 * Pengait Alpine.data('grafikKehadiran') yang ringan.
 * Memuat modul Chart.js secara dinamis (lazy chunk) hanya saat komponen grafik terpasang di DOM,
 * sehingga bundel JS halaman lain tidak ikut membesar.
 */
export function grafikKehadiran() {
    let chartInstance = null;
    let themeObserver = null;
    let currentDark = null;

    return {
        jenis: 'garis',
        payload: null,

        async init() {
            this.jenis = this.$el.dataset.jenis || 'garis';

            try {
                this.payload = this.$el.dataset.grafik ? JSON.parse(this.$el.dataset.grafik) : null;
            } catch {
                this.payload = null;
            }

            if (!this.payload || !this.$refs.canvas) {
                return;
            }

            currentDark = document.documentElement.classList.contains('dark');
            const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            await this.gambarUlang(currentDark, reducedMotion);

            themeObserver = new MutationObserver(() => {
                const nextDark = document.documentElement.classList.contains('dark');
                if (nextDark !== currentDark) {
                    currentDark = nextDark;
                    this.gambarUlang(currentDark, true);
                }
            });

            themeObserver.observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        },

        async gambarUlang(isDark, reducedMotion) {
            const { buatGrafikKehadiran } = await import('./grafik-kehadiran-chart.js');

            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }

            if (!this.$refs.canvas) {
                return;
            }

            chartInstance = buatGrafikKehadiran(this.$refs.canvas, this.jenis, this.payload, {
                isDark,
                reducedMotion,
            });
        },

        destroy() {
            if (themeObserver) {
                themeObserver.disconnect();
                themeObserver = null;
            }

            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }
        },
    };
}

export default grafikKehadiran;
