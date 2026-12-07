import test from 'node:test';
import assert from 'node:assert/strict';
import { PALET_GRAFIK, ambilPaletTema } from '../grafik-warna.js';
import {
    bangunKonfigurasiBatangHorizontal,
    bangunKonfigurasiDonut,
    bangunKonfigurasiGaris,
    bangunKonfigurasiGrafik,
    formatJumlah,
    formatPersen,
} from '../grafik-kehadiran-data.js';

test('1. formatPersen memformat bilangan bulat dan desimal gaya Indonesia', () => {
    assert.equal(formatPersen(0), '0%');
    assert.equal(formatPersen(100), '100%');
    assert.equal(formatPersen(75.0), '75%');
    assert.equal(formatPersen(85.71), '85,71%');
    assert.equal(formatPersen(50.5), '50,5%');
    assert.equal(formatPersen('tidak-valid'), '0%');
});

test('2. formatJumlah memformat bilangan bulat dengan pemisah ribuan titik', () => {
    assert.equal(formatJumlah(0), '0');
    assert.equal(formatJumlah(42), '42');
    assert.equal(formatJumlah(1250), '1.250');
    assert.equal(formatJumlah(-5), '0');
});

test('3. ambilPaletTema memilih palet terang dan gelap dengan token warna baku', () => {
    const terang = ambilPaletTema(false);
    const gelap = ambilPaletTema(true);

    assert.deepEqual(terang, PALET_GRAFIK.terang);
    assert.deepEqual(gelap, PALET_GRAFIK.gelap);

    // Status memakai warna baku (emerald, blue, amber, red)
    assert.equal(terang.status.hadir, '#059669');
    assert.equal(terang.status.izin, '#2563eb');
    assert.equal(terang.status.sakit, '#d97706');
    assert.equal(terang.status.alpa, '#dc2626');

    assert.equal(gelap.status.hadir, '#34d399');
    assert.equal(gelap.status.izin, '#60a5fa');
    assert.equal(gelap.status.sakit, '#fbbf24');
    assert.equal(gelap.status.alpa, '#f87171');

    // Garis tren netral, tidak memakai warna status
    assert.ok(!Object.values(terang.status).includes(terang.garis));
    assert.ok(!Object.values(gelap.status).includes(gelap.garis));
});

test('4. bangunKonfigurasiGaris menyusun dataset garis netral, sumbu 0-100, tanpa fill, dan tooltip Indonesia', () => {
    const tren = [
        { bulan: '2026-09', label: 'September 2026', persen: 100, jumlah_catatan: 3 },
        { bulan: '2026-11', label: 'November 2026', persen: 85.71, jumlah_catatan: 14 },
    ];

    const config = bangunKonfigurasiGaris(tren, { isDark: false, reducedMotion: false });

    assert.equal(config.type, 'line');
    assert.deepEqual(config.data.labels, ['September 2026', 'November 2026']);
    assert.deepEqual(config.data.datasets[0].data, [100, 85.71]);
    assert.equal(config.data.datasets[0].fill, false);
    assert.equal(config.data.datasets[0].borderColor, PALET_GRAFIK.terang.garis);
    assert.equal(config.options.scales.y.min, 0);
    assert.equal(config.options.scales.y.max, 100);
    assert.equal(config.options.plugins.legend.display, false);
    assert.equal(config.options.scales.y.ticks.callback(75), '75%');
    assert.equal(
        config.options.plugins.tooltip.callbacks.label({ parsed: { y: 85.71 }, dataIndex: 1 }),
        'Kehadiran: 85,71% (14 catatan)'
    );
});

test('5. bangunKonfigurasiDonut memetakan status H/I/S/A ke warna baku, tema gelap, dan tooltip Indonesia', () => {
    const komposisi = {
        hadir: 12,
        izin: 2,
        sakit: 1,
        alpa: 5,
        total: 20,
        persen: { hadir: 60, izin: 10, sakit: 5, alpa: 25 },
    };

    const config = bangunKonfigurasiDonut(komposisi, { isDark: true, reducedMotion: true });

    assert.equal(config.type, 'doughnut');
    assert.deepEqual(config.data.labels, ['Hadir', 'Izin', 'Sakit', 'Alpa']);
    assert.deepEqual(config.data.datasets[0].data, [12, 2, 1, 5]);
    assert.deepEqual(config.data.datasets[0].backgroundColor, [
        PALET_GRAFIK.gelap.status.hadir,
        PALET_GRAFIK.gelap.status.izin,
        PALET_GRAFIK.gelap.status.sakit,
        PALET_GRAFIK.gelap.status.alpa,
    ]);
    assert.equal(config.data.datasets[0].borderColor, PALET_GRAFIK.gelap.latarKartu);
    assert.equal(config.options.animation, false);
    assert.equal(config.options.plugins.legend.display, false);
    assert.equal(
        config.options.plugins.tooltip.callbacks.label({ label: 'Alpa', parsed: 5, dataIndex: 3 }),
        'Alpa: 5 catatan (25%)'
    );
});

test('6. bangunKonfigurasiGrafik mendukung objek penuh dari service dan menolak jenis tak dikenal', () => {
    const payload = {
        komposisi: { hadir: 3, izin: 1, sakit: 0, alpa: 0, total: 4, persen: { hadir: 75, izin: 25, sakit: 0, alpa: 0 } },
        tren: [{ bulan: '2026-09', label: 'September 2026', persen: 100, jumlah_catatan: 4 }],
        per_kelas_mapel: [
            { kelas: 'X RPL 1', mapel: 'Algoritma', persen: 66.67, total_catatan: 3, di_bawah_batas: true },
            { kelas: 'XI RPL 1', mapel: 'Basis Data', persen: 100, total_catatan: 4, di_bawah_batas: false },
        ],
        is_kosong: false,
    };

    const garis = bangunKonfigurasiGrafik('garis', payload, { reducedMotion: true });
    const donut = bangunKonfigurasiGrafik('donut', payload, { reducedMotion: false });
    const batang = bangunKonfigurasiGrafik('batang_horizontal', payload, { reducedMotion: true });

    assert.equal(garis.type, 'line');
    assert.equal(garis.options.animation, false);
    assert.equal(donut.type, 'doughnut');
    assert.deepEqual(donut.options.animation, { duration: 250 });
    assert.equal(batang.type, 'bar');
    assert.equal(batang.options.indexAxis, 'y');

    assert.throws(() => bangunKonfigurasiGrafik('radar', payload), /Jenis grafik tidak didukung/);
});

test('7. bangunKonfigurasiBatangHorizontal memakai urutan dan penanda di_bawah_batas apa adanya dari server', () => {
    const items = [
        { kelas: 'X RPL 1', mapel: 'Algoritma', persen: 66.67, total_catatan: 3, di_bawah_batas: true },
        { kelas: 'XI RPL 1', mapel: 'Basis Data', persen: 75, total_catatan: 4, di_bawah_batas: false },
    ];

    const configTerang = bangunKonfigurasiBatangHorizontal(items, { isDark: false, reducedMotion: false });
    const configGelap = bangunKonfigurasiBatangHorizontal(items, { isDark: true, reducedMotion: true });

    assert.equal(configTerang.type, 'bar');
    assert.equal(configTerang.options.indexAxis, 'y');
    assert.deepEqual(configTerang.data.labels, ['X RPL 1 - Algoritma', 'XI RPL 1 - Basis Data']);
    assert.deepEqual(configTerang.data.datasets[0].data, [66.67, 75]);
    assert.deepEqual(configTerang.data.datasets[0].backgroundColor, [
        PALET_GRAFIK.terang.batang.perhatian,
        PALET_GRAFIK.terang.batang.normal,
    ]);
    assert.deepEqual(configGelap.data.datasets[0].backgroundColor, [
        PALET_GRAFIK.gelap.batang.perhatian,
        PALET_GRAFIK.gelap.batang.normal,
    ]);
    assert.equal(configTerang.options.scales.x.min, 0);
    assert.equal(configTerang.options.scales.x.max, 100);
    assert.equal(configGelap.options.animation, false);
    assert.equal(
        configTerang.options.plugins.tooltip.callbacks.label({ parsed: { x: 66.67 }, dataIndex: 0 }),
        'Kehadiran: 66,67% (3 catatan, Perlu perhatian)'
    );
    assert.equal(
        configTerang.options.plugins.tooltip.callbacks.label({ parsed: { x: 75 }, dataIndex: 1 }),
        'Kehadiran: 75% (4 catatan)'
    );
});
