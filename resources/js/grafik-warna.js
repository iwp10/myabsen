/**
 * Pemetaan warna terpusat untuk grafik kehadiran (mode terang dan mode gelap).
 * Mengikuti prinsip "Satu Warna Satu Arti" pada docs/DESAIN.md:
 * - Hadir: Emerald, Izin: Blue, Sakit: Amber, Alpa: Red
 * - Garis tren: Netral Slate (bukan warna status)
 * Seluruh segmen non-teks memenuhi kontras >= 3:1 terhadap latar kartu (#ffffff / #0f172a).
 */

export const URUTAN_STATUS = ['hadir', 'izin', 'sakit', 'alpa'];

export const LABEL_STATUS = {
    hadir: 'Hadir',
    izin: 'Izin',
    sakit: 'Sakit',
    alpa: 'Alpa',
};

export const PALET_GRAFIK = {
    terang: {
        status: {
            hadir: '#059669', // emerald-600 (3.77:1 di atas #ffffff)
            izin: '#2563eb',  // blue-600 (5.17:1 di atas #ffffff)
            sakit: '#d97706', // amber-600 (3.19:1 di atas #ffffff)
            alpa: '#dc2626',  // red-600 (4.83:1 di atas #ffffff)
        },
        garis: '#334155',      // slate-700 (10.35:1 di atas #ffffff)
        batang: {
            normal: '#334155',    // slate-700 (10.35:1 di atas #ffffff; sama dengan garis netral)
            perhatian: '#dc2626', // red-600 (4.83:1 di atas #ffffff; sama dengan token alpa/peringatan)
        },
        latarKartu: '#ffffff', // bg-white
        teksSumbu: '#475569',  // slate-600 (7.58:1 di atas #ffffff)
        grid: '#e2e8f0',       // slate-200
        tooltip: {
            latar: '#0f172a',
            teks: '#ffffff',
            border: '#334155',
        },
    },
    gelap: {
        status: {
            hadir: '#34d399', // emerald-400 (9.29:1 di atas #0f172a)
            izin: '#60a5fa',  // blue-400 (7.02:1 di atas #0f172a)
            sakit: '#fbbf24', // amber-400 (10.69:1 di atas #0f172a)
            alpa: '#f87171',  // red-400 (6.45:1 di atas #0f172a)
        },
        garis: '#e2e8f0',      // slate-200 (14.48:1 di atas #0f172a)
        batang: {
            normal: '#e2e8f0',    // slate-200 (14.48:1 di atas #0f172a; sama dengan garis netral)
            perhatian: '#f87171', // red-400 (6.45:1 di atas #0f172a; sama dengan token alpa/peringatan)
        },
        latarKartu: '#0f172a', // dark:bg-slate-900
        teksSumbu: '#cbd5e1',  // slate-300 (12.02:1 di atas #0f172a)
        grid: '#334155',       // slate-700
        tooltip: {
            latar: '#1e293b',
            teks: '#f8fafc',
            border: '#475569',
        },
    },
};

/**
 * Mengambil palet warna grafik berdasarkan tema aktif.
 *
 * @param {boolean} isDark
 */
export function ambilPaletTema(isDark = false) {
    return isDark ? PALET_GRAFIK.gelap : PALET_GRAFIK.terang;
}
