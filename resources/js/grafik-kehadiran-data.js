import { LABEL_STATUS, URUTAN_STATUS, ambilPaletTema } from './grafik-warna.js';

/**
 * Format angka persentase ke gaya Bahasa Indonesia (koma desimal, tanpa .00).
 *
 * @param {number|string} nilai
 * @returns {string}
 */
export function formatPersen(nilai) {
    const num = Number(nilai);
    if (!Number.isFinite(num)) {
        return '0%';
    }

    const dibulatkan = Math.round(num * 100) / 100;
    const formatted = Number.isInteger(dibulatkan)
        ? String(dibulatkan)
        : dibulatkan.toFixed(2).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');

    return `${formatted}%`;
}

/**
 * Format bilangan bulat dengan pemisah ribuan titik (gaya Indonesia).
 *
 * @param {number|string} nilai
 * @returns {string}
 */
export function formatJumlah(nilai) {
    const num = Math.max(0, Math.round(Number(nilai) || 0));

    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Bangun konfigurasi Chart.js untuk grafik garis persentase kehadiran bulanan.
 * Garis memakai warna netral sesuai docs/DESAIN.md, tanpa gradien dan tanpa area fill.
 *
 * @param {Array<{bulan: string, label: string, persen: number, jumlah_catatan: number}>} tren
 * @param {{ isDark?: boolean, reducedMotion?: boolean }} [opsi]
 */
export function bangunKonfigurasiGaris(tren = [], opsi = {}) {
    const { isDark = false, reducedMotion = false } = opsi;
    const palet = ambilPaletTema(isDark);
    const daftar = Array.isArray(tren) ? tren : [];

    const labels = daftar.map((item) => String(item.label ?? item.bulan ?? ''));
    const values = daftar.map((item) => {
        const val = Number(item.persen);

        return Number.isFinite(val) ? val : 0;
    });
    const catatanList = daftar.map((item) => Math.max(0, Math.round(Number(item.jumlah_catatan) || 0)));

    return {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Kehadiran',
                    data: values,
                    borderColor: palet.garis,
                    backgroundColor: palet.garis,
                    pointBackgroundColor: palet.garis,
                    pointBorderColor: palet.latarKartu,
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    borderWidth: 2.5,
                    fill: false,
                    tension: 0.2,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: reducedMotion ? false : { duration: 250 },
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: palet.tooltip.latar,
                    titleColor: palet.tooltip.teks,
                    bodyColor: palet.tooltip.teks,
                    borderColor: palet.tooltip.border,
                    borderWidth: 1,
                    padding: 10,
                    displayColors: false,
                    callbacks: {
                        label(ctx) {
                            const persen = formatPersen(ctx.parsed?.y ?? 0);
                            const jumlah = formatJumlah(catatanList[ctx.dataIndex] ?? 0);

                            return `Kehadiran: ${persen} (${jumlah} catatan)`;
                        },
                    },
                },
            },
            scales: {
                y: {
                    min: 0,
                    max: 100,
                    border: {
                        display: false,
                    },
                    grid: {
                        color: palet.grid,
                    },
                    ticks: {
                        stepSize: 25,
                        color: palet.teksSumbu,
                        callback(value) {
                            return formatPersen(value);
                        },
                    },
                },
                x: {
                    border: {
                        display: false,
                    },
                    grid: {
                        display: false,
                    },
                    ticks: {
                        color: palet.teksSumbu,
                        maxRotation: 0,
                        autoSkip: true,
                    },
                },
            },
        },
    };
}

/**
 * Bangun konfigurasi Chart.js untuk grafik donut komposisi status kehadiran.
 * Memakai token warna status baku (Hadir emerald, Izin blue, Sakit amber, Alpa red).
 *
 * @param {{ hadir?: number, izin?: number, sakit?: number, alpa?: number, total?: number, persen?: Record<string, number> }} komposisi
 * @param {{ isDark?: boolean, reducedMotion?: boolean }} [opsi]
 */
export function bangunKonfigurasiDonut(komposisi = {}, opsi = {}) {
    const { isDark = false, reducedMotion = false } = opsi;
    const palet = ambilPaletTema(isDark);
    const dataSumber = komposisi && typeof komposisi === 'object' ? komposisi : {};

    const labels = URUTAN_STATUS.map((kode) => LABEL_STATUS[kode]);
    const values = URUTAN_STATUS.map((kode) => Math.max(0, Math.round(Number(dataSumber[kode]) || 0)));
    const total = Number(dataSumber.total) > 0
        ? Math.round(Number(dataSumber.total))
        : values.reduce((acc, v) => acc + v, 0);
    const persenMap = dataSumber.persen && typeof dataSumber.persen === 'object' ? dataSumber.persen : {};
    const persenList = URUTAN_STATUS.map((kode, idx) => {
        if (persenMap[kode] !== undefined && Number.isFinite(Number(persenMap[kode]))) {
            return Number(persenMap[kode]);
        }

        return total > 0 ? Math.round((values[idx] / total) * 10000) / 100 : 0;
    });
    const colors = URUTAN_STATUS.map((kode) => palet.status[kode]);

    return {
        type: 'doughnut',
        data: {
            labels,
            datasets: [
                {
                    data: values,
                    backgroundColor: colors,
                    borderColor: palet.latarKartu,
                    borderWidth: 2,
                    hoverOffset: 4,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            animation: reducedMotion ? false : { duration: 250 },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: palet.tooltip.latar,
                    titleColor: palet.tooltip.teks,
                    bodyColor: palet.tooltip.teks,
                    borderColor: palet.tooltip.border,
                    borderWidth: 1,
                    padding: 10,
                    callbacks: {
                        label(ctx) {
                            const label = ctx.label ?? '';
                            const jumlah = formatJumlah(ctx.parsed ?? 0);
                            const persen = formatPersen(persenList[ctx.dataIndex] ?? 0);

                            return `${label}: ${jumlah} catatan (${persen})`;
                        },
                    },
                },
            },
        },
    };
}

/**
 * Dispatcher tunggal pembangunan konfigurasi grafik berdasarkan jenis ('garis' atau 'donut').
 *
 * @param {'garis'|'donut'} jenis
 * @param {Object|Array} data
 * @param {{ isDark?: boolean, reducedMotion?: boolean }} [opsi]
 */
export function bangunKonfigurasiGrafik(jenis, data, opsi = {}) {
    if (jenis === 'garis') {
        const tren = Array.isArray(data) ? data : (data?.tren ?? []);

        return bangunKonfigurasiGaris(tren, opsi);
    }

    if (jenis === 'donut') {
        const komposisi = data?.komposisi ?? data ?? {};

        return bangunKonfigurasiDonut(komposisi, opsi);
    }

    throw new Error(`Jenis grafik tidak didukung: ${jenis}`);
}
