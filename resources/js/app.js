
import Alpine from 'alpinejs';
import { grafikKehadiran } from './grafik-kehadiran';
import { pilihanMassal } from './pilihan-massal';

window.Alpine = Alpine;
window.pilihanMassal = pilihanMassal;

Alpine.data('pilihanMassal', pilihanMassal);
Alpine.data('grafikKehadiran', grafikKehadiran);

Alpine.start();
