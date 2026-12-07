<?php

use App\Enums\StatusKehadiran;
use App\Models\DetailAbsensi;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\SesiAbsensi;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->user = User::factory()->create(['role' => 'siswa']);
    $this->kelas = Kelas::factory()->create();
    $this->siswa = Siswa::factory()->create([
        'user_id' => $this->user->id,
        'kelas_id' => $this->kelas->id,
    ]);
});

test('siswa dapat melihat dashboard dengan jadwal hari ini dan status', function () {
    Carbon::setTestNow('2026-09-21 08:00:00'); // Senin
    $hariIni = strtolower(Carbon::now()->locale('id')->isoFormat('dddd'));
    $tanggalHariIni = Carbon::today()->format('Y-m-d');

    $mapel = Mapel::factory()->create(['nama' => 'Matematika']);
    $guru = Guru::factory()->create();

    // Jadwal hari ini
    $jadwal = Jadwal::factory()->create([
        'kelas_id' => $this->kelas->id,
        'mapel_id' => $mapel->id,
        'guru_id' => $guru->id,
        'hari' => $hariIni,
    ]);

    // Belum diabsen
    $response = $this->actingAs($this->user)->get(route('siswa.dashboard'));
    $response->assertStatus(200);
    $response->assertSee('Matematika');
    $response->assertSee('Belum diabsen');

    // Sudah diabsen (Hadir)
    $sesi = SesiAbsensi::factory()->create([
        'jadwal_id' => $jadwal->id,
        'tanggal' => $tanggalHariIni,
    ]);

    DetailAbsensi::factory()->create([
        'sesi_absensi_id' => $sesi->id,
        'siswa_id' => $this->siswa->id,
        'status' => StatusKehadiran::HADIR,
    ]);

    $response = $this->actingAs($this->user)->get(route('siswa.dashboard'));
    $response->assertStatus(200);
    $response->assertSee('Hadir');
    $response->assertDontSee('Belum diabsen');
});

test('siswa dapat melihat riwayat dan memfilter berdasarkan tanggal dan mapel', function () {
    $mapel1 = Mapel::factory()->create(['nama' => 'Fisika']);
    $mapel2 = Mapel::factory()->create(['nama' => 'Biologi']);

    $jadwal1 = Jadwal::factory()->create(['kelas_id' => $this->kelas->id, 'mapel_id' => $mapel1->id]);
    $jadwal2 = Jadwal::factory()->create(['kelas_id' => $this->kelas->id, 'mapel_id' => $mapel2->id]);

    $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal1->id, 'tanggal' => '2026-09-01']);
    $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal2->id, 'tanggal' => '2026-09-02']);

    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi2->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::IZIN]);

    // Tanpa filter
    $response = $this->actingAs($this->user)->get(route('siswa.riwayat'));
    $response->assertStatus(200);
    $response->assertSee('Fisika');
    $response->assertSee('Biologi');

    // Filter by mapel
    $response = $this->actingAs($this->user)->get(route('siswa.riwayat', ['mapel_id' => $mapel1->id]));
    $response->assertStatus(200);
    $response->assertSee('01/09/2026');
    $response->assertDontSee('02/09/2026');

    // Filter by tanggal
    $response = $this->actingAs($this->user)->get(route('siswa.riwayat', ['tanggal' => '2026-09-02']));
    $response->assertStatus(200);
    $response->assertSee('02/09/2026');
    $response->assertDontSee('01/09/2026');
});

test('siswa dapat melihat persentase kehadiran dengan benar (AB-07: Hadir, Izin, Sakit dihitung positif)', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Kimia']);
    $jadwal = Jadwal::factory()->create(['kelas_id' => $this->kelas->id, 'mapel_id' => $mapel->id]);

    // 4 Sesi: 2 Hadir, 1 Sakit, 1 Alpa -> ((2 + 1) / 4) * 100 = 75%
    $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);
    $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-02']);
    $sesi3 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-03']);
    $sesi4 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-04']);

    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi2->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi3->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::SAKIT]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi4->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::ALPA]);

    $response = $this->actingAs($this->user)->get(route('siswa.riwayat'));
    $response->assertStatus(200);
    $response->assertSee('Kimia');
    $response->assertSee('75%');
});

test('siswa dapat melihat rincian breakdown kehadiran dan persentase di dashboard', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Fisika']);
    $jadwal = Jadwal::factory()->create(['kelas_id' => $this->kelas->id, 'mapel_id' => $mapel->id]);

    $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);
    $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-02']);
    $sesi3 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-03']);
    $sesi4 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-04']);

    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi2->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::IZIN]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi3->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::SAKIT]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi4->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::ALPA]);

    // 4 Sesi: 1 Hadir, 1 Izin, 1 Sakit, 1 Alpa -> ((1 + 1 + 1) / 4) * 100 = 75%
    $response = $this->actingAs($this->user)->get(route('siswa.dashboard'));
    $response->assertStatus(200);
    $response->assertSee('Halo, '.$this->user->name.'!');
    $response->assertSee('Tanggal Hari Ini');
    $response->assertSee('whitespace-nowrap');
    // Banner header siswa memakai emerald primer, bukan banner biru lama non-Izin (bg-blue-600 dark:bg-blue-700);
    // bg-blue-600 kini dipakai secara sah sebagai swatch status Izin pada legenda grafik donut.
    $response->assertSee('bg-emerald-700 dark:bg-emerald-800 rounded-xl', false);
    $response->assertDontSee('bg-blue-600 dark:bg-blue-700', false);
    $response->assertDontSee('sm:grid-cols-4');
    $response->assertDontSee('Mengikuti KBM');
    $response->assertDontSee('Lihat Riwayat Lengkap');
    $response->assertSee('role="progressbar"', false);
    $response->assertSee('aria-valuenow="75"', false);
    $response->assertSee('aria-valuemin="0"', false);
    $response->assertSee('aria-valuemax="100"', false);
    $response->assertSee('aria-label="Persentase kehadiran"', false);
    $response->assertSee('Total Hadir');
    $response->assertSee('Masuk kelas');
    $response->assertSee('Total Izin');
    $response->assertSee('Dihitung hadir');
    $response->assertSee('Total Sakit');
    $response->assertSee('Total Alpa');
    $response->assertSee('Mengurangi %');
    $response->assertSee('75%');
    $response->assertSee('Jadwal & Status Hari Ini', false);
    $response->assertSee('Rincian & Persentase Kehadiran', false);
    $response->assertDontSee('Jadwal &amp; Status Hari Ini', false);
    $response->assertDontSee('Rincian &amp; Persentase Kehadiran', false);
    $response->assertSee('<h2 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">', false);
    $response->assertSee('focus-visible:ring-4 focus-visible:ring-emerald-500', false);
    $response->assertSee('Lihat Riwayat');
    $response->assertSee('Riwayat & Persentase Mapel', false);
});

test('siswa hanya dapat melihat datanya sendiri (AB-08)', function () {
    $siswaLain = Siswa::factory()->create(['kelas_id' => $this->kelas->id]);
    $mapel = Mapel::factory()->create(['nama' => 'Sejarah']);
    $jadwal = Jadwal::factory()->create(['kelas_id' => $this->kelas->id, 'mapel_id' => $mapel->id]);

    $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);

    // Data siswa ini
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR, 'keterangan' => 'KetSiswaIni']);

    // Data siswa lain
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswaLain->id, 'status' => StatusKehadiran::ALPA, 'keterangan' => 'KetSiswaLain']);

    $response = $this->actingAs($this->user)->get(route('siswa.riwayat'));
    $response->assertStatus(200);
    $response->assertSee('KetSiswaIni');
    $response->assertDontSee('KetSiswaLain');
});

test('AB-08: siswa dapat memfilter riwayat berdasarkan status kehadiran', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Bahasa Daerah']);
    $jadwal = Jadwal::factory()->create([
        'kelas_id' => $this->kelas->id,
        'mapel_id' => $mapel->id,
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);
    $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-02']);

    DetailAbsensi::factory()->create([
        'sesi_absensi_id' => $sesi1->id,
        'siswa_id' => $this->siswa->id,
        'status' => StatusKehadiran::HADIR,
        'keterangan' => 'KeteranganHadirBaris',
    ]);

    DetailAbsensi::factory()->create([
        'sesi_absensi_id' => $sesi2->id,
        'siswa_id' => $this->siswa->id,
        'status' => StatusKehadiran::IZIN,
        'keterangan' => 'KeteranganIzinBaris',
    ]);

    // Filter status izin -> hanya baris izin yang tampil di tabel riwayat
    $responseIzin = $this->actingAs($this->user)->get(route('siswa.riwayat', ['status' => 'izin']));
    $responseIzin->assertStatus(200);
    $responseIzin->assertSee('KeteranganIzinBaris');
    $responseIzin->assertDontSee('KeteranganHadirBaris');

    // Filter status hadir -> hanya baris hadir yang tampil
    $responseHadir = $this->actingAs($this->user)->get(route('siswa.riwayat', ['status' => 'hadir']));
    $responseHadir->assertStatus(200);
    $responseHadir->assertSee('KeteranganHadirBaris');
    $responseHadir->assertDontSee('KeteranganIzinBaris');
});

test('AB-08: filter status riwayat siswa tidak mengubah rekapitulasi dan persentase kehadiran per mapel', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Ekonomi']);
    $jadwal = Jadwal::factory()->create([
        'kelas_id' => $this->kelas->id,
        'mapel_id' => $mapel->id,
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    $sesi1 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-01']);
    $sesi2 = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-02']);

    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi1->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesi2->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::ALPA]);

    // Tanpa filter status: 1 Hadir, 1 Alpa -> persentase 50%, total sesi 2
    $responseNormal = $this->actingAs($this->user)->get(route('siswa.riwayat'));
    $responseNormal->assertStatus(200);
    $responseNormal->assertSee('50%');
    $responseNormal->assertSee('Total 2 Sesi');

    // Dengan filter status 'alpa': daftar riwayat hanya menampilkan alpa, tetapi rekap per mapel tetap 50% dan Total 2 Sesi
    $responseFilter = $this->actingAs($this->user)->get(route('siswa.riwayat', ['status' => 'alpa']));
    $responseFilter->assertStatus(200);
    $responseFilter->assertSee('50%');
    $responseFilter->assertSee('Total 2 Sesi');
});

test('AB-08: filter status tidak valid pada riwayat siswa ditolak dengan error validasi', function () {
    $response = $this->actingAs($this->user)->get(route('siswa.riwayat', ['status' => 'tidak_valid']));
    $response->assertSessionHasErrors(['status']);
});

test('AB-08: filter status bekerja bersama filter periode, tanggal, dan mapel', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Sosiologi']);
    $jadwal = Jadwal::factory()->create([
        'kelas_id' => $this->kelas->id,
        'mapel_id' => $mapel->id,
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    $sesi = SesiAbsensi::factory()->create(['jadwal_id' => $jadwal->id, 'tanggal' => '2026-09-10']);
    DetailAbsensi::factory()->create([
        'sesi_absensi_id' => $sesi->id,
        'siswa_id' => $this->siswa->id,
        'status' => StatusKehadiran::SAKIT,
        'keterangan' => 'DemamBerdarah',
    ]);

    $response = $this->actingAs($this->user)->get(route('siswa.riwayat', [
        'periode' => '2026/2027|Ganjil',
        'mapel_id' => $mapel->id,
        'tanggal' => '2026-09-10',
        'status' => 'sakit',
    ]));

    $response->assertStatus(200);
    $response->assertSee('DemamBerdarah');
});

test('dashboard siswa menampilkan teks ringkas saat belum ada jadwal hari ini dan belum ada data absensi', function () {
    Carbon::setTestNow('2026-09-27 08:00:00'); // Minggu

    $response = $this->actingAs($this->user)->get(route('siswa.dashboard'));
    $response->assertStatus(200);
    $response->assertSee('Tidak ada Jadwal hari ini.');
    $response->assertSee('Tidak ada Mapel yang dijadwalkan hari ini.');
    $response->assertSee('Belum ada data');
    $response->assertSee('dari 0 pertemuan');
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Semua periode');
    $response->assertSee('Belum ada data kehadiran');
    $response->assertDontSee('<canvas', false);
    $response->assertViewHas('grafikKehadiran', fn (array $grafik): bool => $grafik['is_kosong'] === true && $grafik['periode']['cakupan'] === 'semua');
});

test('AB-16: dashboard siswa mengirim variabel grafikKehadiran semua periode terisolasi per siswa dan menolak role lain', function () {
    $mapel = Mapel::factory()->create(['nama' => 'Bahasa Indonesia']);
    $kelasLama = Kelas::factory()->create(['tahun_ajaran' => '2025/2026', 'semester' => 'Genap']);

    $jadwalLama = Jadwal::factory()->create([
        'kelas_id' => $kelasLama->id,
        'mapel_id' => $mapel->id,
        'tahun_ajaran' => '2025/2026',
        'semester' => 'Genap',
    ]);
    $jadwalAktif = Jadwal::factory()->create([
        'kelas_id' => $this->kelas->id,
        'mapel_id' => $mapel->id,
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    $sesiLama = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalLama->id, 'tanggal' => '2026-02-10']);
    $sesiAktif = SesiAbsensi::factory()->create(['jadwal_id' => $jadwalAktif->id, 'tanggal' => '2026-09-10']);

    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiLama->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiAktif->id, 'siswa_id' => $this->siswa->id, 'status' => StatusKehadiran::ALPA]);

    // Data siswa lain tidak boleh bocor
    $siswaLain = Siswa::factory()->create(['kelas_id' => $this->kelas->id]);
    DetailAbsensi::factory()->create(['sesi_absensi_id' => $sesiAktif->id, 'siswa_id' => $siswaLain->id, 'status' => StatusKehadiran::HADIR]);

    $response = $this->actingAs($this->user)->get(route('siswa.dashboard'));
    $response->assertStatus(200);
    $response->assertViewHas('grafikKehadiran', function (array $grafik): bool {
        return $grafik['is_kosong'] === false
            && $grafik['periode']['cakupan'] === 'semua'
            && $grafik['komposisi']['hadir'] === 1
            && $grafik['komposisi']['alpa'] === 1
            && $grafik['komposisi']['total'] === 2
            && $grafik['komposisi']['persen_kehadiran'] === 50.0
            && count($grafik['tren']) === 2
            && $grafik['tren'][0]['bulan'] === '2026-02'
            && $grafik['tren'][1]['bulan'] === '2026-09';
    });

    // Memastikan seksi grafik siswa, heading h2/h3, 2 kartu grafik, legenda HTML, dan tabel sr-only tampil
    $response->assertSee('<h2 id="judul-grafik-kehadiran-siswa" class="text-base font-bold text-slate-900 dark:text-white">', false);
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Semua periode');
    $response->assertSee('Komposisi Status');
    $response->assertSee('Kehadiran per Bulan');
    $response->assertSee('<canvas x-ref="canvas" role="img"', false);
    $response->assertSee('<table class="sr-only">', false);
    $response->assertSee('1 (50%)');
    $response->assertSee('Februari 2026');
    $response->assertSee('September 2026');
    $response->assertDontSee('Belum ada data kehadiran');

    // Siswa tanpa profil menerima struktur grafik kosong tanpa error dan tanpa canvas
    $userSiswaTanpaProfil = User::factory()->create(['role' => 'siswa']);
    $resTanpaProfil = $this->actingAs($userSiswaTanpaProfil)->get(route('siswa.dashboard'));
    $resTanpaProfil->assertStatus(200);
    $resTanpaProfil->assertViewHas('grafikKehadiran', fn (array $grafik): bool => $grafik['is_kosong'] === true && $grafik['tren'] === []);
    $resTanpaProfil->assertSee('Belum ada data kehadiran');
    $resTanpaProfil->assertDontSee('<canvas', false);

    // Akses role lain tetap ditolak 403
    $admin = User::factory()->create(['role' => 'admin']);
    $guru = User::factory()->create(['role' => 'guru']);
    $this->actingAs($admin)->get(route('siswa.dashboard'))->assertStatus(403);
    $this->actingAs($guru)->get(route('siswa.dashboard'))->assertStatus(403);
});
