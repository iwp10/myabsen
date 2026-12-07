import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    DoughnutController,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { bangunKonfigurasiGrafik } from './grafik-kehadiran-data.js';

// Daftarkan hanya komponen Chart.js yang dipakai (bukan registerables penuh)
Chart.register(
    LineController,
    LineElement,
    PointElement,
    DoughnutController,
    ArcElement,
    BarController,
    BarElement,
    LinearScale,
    CategoryScale,
    Tooltip
);

/**
 * Merender instance Chart.js pada elemen canvas target.
 *
 * @param {HTMLCanvasElement} canvas
 * @param {'garis'|'donut'|'batang_horizontal'} jenis
 * @param {Object|Array} data
 * @param {{ isDark?: boolean, reducedMotion?: boolean }} opsi
 * @returns {Chart}
 */
export function buatGrafikKehadiran(canvas, jenis, data, opsi = {}) {
    const config = bangunKonfigurasiGrafik(jenis, data, opsi);

    return new Chart(canvas, config);
}
