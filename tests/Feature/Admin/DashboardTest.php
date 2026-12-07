<?php

use App\Enums\StatusKehadiran;
use App\Models\DetailAbsensi;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\SesiAbsensi;
use App\Models\Siswa;
use App\Models\User;
use App\Services\PeriodeService;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
});

test('admin can access dashboard and view master data statistics', function () {
    $jurusan = Jurusan::create(['nama' => 'Teknik Komputer', 'kode' => 'TKJ']);
    $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'X TKJ 1', 'tingkat' => 'X', 'tahun_ajaran' => '2026/2027']);
    $mapel = Mapel::create(['nama' => 'Matematika', 'kode' => 'MTK']);

    $userGuru = User::factory()->create(['role' => 'guru']);
    Guru::create(['user_id' => $userGuru->id, 'nip' => '1987654321']);

    $userSiswa = User::factory()->create(['role' => 'siswa']);
    Siswa::create(['user_id' => $userSiswa->id, 'kelas_id' => $kelas->id, 'nis' => '10293847']);

    $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

    $response->assertStatus(200);
    $response->assertViewIs('admin.dashboard');
    $response->assertViewHas('total_siswa', 1);
    $response->assertViewHas('total_guru', 1);
    $response->assertViewHas('total_kelas', 1);
    $response->assertViewHas('total_mapel', 1);
    $response->assertViewHas('grafikKehadiran', function (array $grafik): bool {
        return $grafik['is_kosong'] === true
            && $grafik['komposisi']['total'] === 0
            && $grafik['tren'] === [];
    });

    // Memastikan header sapaan ringkas, tanggal ditumpuk rapi, dan periode aktif tampil tanpa pill eyebrow
    $response->assertSee('Halo, Administrator!');
    $response->assertSee('Kelola data master, Jadwal, Koreksi Absensi, dan Laporan.');
    $response->assertSee('Tanggal Hari Ini');
    $response->assertSee('whitespace-nowrap');
    $response->assertSee('Periode aktif:');
    $response->assertDontSee('Pusat Kendali Utama');

    // Memastikan kartu statistik dengan deskripsi singkat & aksi cepat dirender
    $response->assertSee('Total Siswa');
    $response->assertSee('Siswa aktif');
    $response->assertSee('Total Guru');
    $response->assertSee('Guru aktif');
    $response->assertSee('Total Kelas');
    $response->assertSee('Kelas aktif');
    $response->assertSee('Total Mapel');
    $response->assertSee('Mapel aktif');
    $response->assertSee('Aksi Cepat');
    $response->assertSee('Pintasan Laporan, Koreksi Absensi, Siswa, dan Jadwal.');
    $response->assertSee('Lihat rekap kehadiran dan unduh Laporan Excel atau PDF.');
    $response->assertSee('Ubah atau isi absensi Siswa pada tanggal sebelumnya.');
    $response->assertSee('Tambah, impor Excel, dan ubah data Siswa.');
    $response->assertSee('Atur Jadwal Mapel, Kelas, dan Guru pengajar.');
    $response->assertSee('Buka Koreksi');
    $response->assertSee('border-l-slate-600 dark:border-l-slate-400', false);
    $response->assertSee('text-slate-700 dark:text-slate-200', false);
    $response->assertDontSee('text-amber-600');
    $response->assertSee('<h2 class="text-lg font-bold text-slate-900 dark:text-white">', false);
    $response->assertSee('<h3 class="mt-3 text-sm font-bold', false);
    // Saat belum ada catatan absensi: seksi Grafik Kehadiran menampilkan empty state tanpa canvas
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Belum ada data kehadiran');
    $response->assertDontSee('<canvas', false);
    $response->assertSee(route('admin.laporan.index'));
    $response->assertSee(route('admin.siswa.index'));
});

test('admin dashboard mengirim data grafikKehadiran periode aktif ke view', function () {
    app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

    $jurusan = Jurusan::create(['nama' => 'Rekayasa Perangkat Lunak', 'kode' => 'RPL']);
    $kelas = Kelas::create([
        'jurusan_id' => $jurusan->id,
        'nama' => 'XI RPL 1',
        'tingkat' => 'XI',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);
    $mapel = Mapel::create(['nama' => 'Basis Data', 'kode' => 'BD']);
    $userGuru = User::factory()->create(['role' => 'guru']);
    $guru = Guru::create(['user_id' => $userGuru->id, 'nip' => '1988112233']);

    $userSiswa1 = User::factory()->create(['role' => 'siswa']);
    $siswa1 = Siswa::create(['user_id' => $userSiswa1->id, 'kelas_id' => $kelas->id, 'nis' => '20260001']);
    $userSiswa2 = User::factory()->create(['role' => 'siswa']);
    $siswa2 = Siswa::create(['user_id' => $userSiswa2->id, 'kelas_id' => $kelas->id, 'nis' => '20260002']);

    $jadwal = Jadwal::create([
        'kelas_id' => $kelas->id,
        'mapel_id' => $mapel->id,
        'guru_id' => $guru->id,
        'hari' => 'senin',
        'jam_mulai' => '07:30:00',
        'jam_selesai' => '09:00:00',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    $sesi = SesiAbsensi::create([
        'jadwal_id' => $jadwal->id,
        'tanggal' => '2026-09-07',
        'diabsen_oleh' => $userGuru->id,
    ]);

    DetailAbsensi::create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::create(['sesi_absensi_id' => $sesi->id, 'siswa_id' => $siswa2->id, 'status' => StatusKehadiran::ALPA]);

    $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

    $response->assertStatus(200);
    $response->assertViewHas('grafikKehadiran', function (array $grafik): bool {
        return $grafik['is_kosong'] === false
            && $grafik['komposisi']['hadir'] === 1
            && $grafik['komposisi']['izin'] === 0
            && $grafik['komposisi']['sakit'] === 0
            && $grafik['komposisi']['alpa'] === 1
            && $grafik['komposisi']['total'] === 2
            && $grafik['komposisi']['persen_kehadiran'] === 50.0
            && count($grafik['tren']) === 1
            && $grafik['tren'][0]['bulan'] === '2026-09'
            && $grafik['tren'][0]['label'] === 'September 2026'
            && $grafik['tren'][0]['persen'] === 50.0
            && $grafik['tren'][0]['jumlah_catatan'] === 2;
    });

    // Memastikan seksi grafik, heading h2/h3, canvas aksesibel, legenda HTML, dan tabel sr-only tampil
    $response->assertSee('<h2 id="judul-grafik-kehadiran" class="text-lg font-bold text-slate-900 dark:text-white">', false);
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Ringkasan periode Ganjil 2026/2027.');
    $response->assertSee('Kehadiran per Bulan');
    $response->assertSee('Komposisi Status');
    $response->assertSee('<canvas x-ref="canvas" role="img"', false);
    $response->assertSee('<table class="sr-only">', false);
    $response->assertSee('September 2026');
    $response->assertSee('50%');
    $response->assertSee('1 (50%)');
    $response->assertDontSee('Belum ada data kehadiran');
});

test('guru cannot access admin dashboard', function () {
    $guru = User::factory()->create(['role' => 'guru']);

    $response = $this->actingAs($guru)->get(route('admin.dashboard'));
    $response->assertStatus(403);
});

test('siswa cannot access admin dashboard', function () {
    $siswa = User::factory()->create(['role' => 'siswa']);

    $response = $this->actingAs($siswa)->get(route('admin.dashboard'));
    $response->assertStatus(403);
});

test('guest is redirected to login when accessing admin dashboard', function () {
    $response = $this->get(route('admin.dashboard'));
    $response->assertRedirect(route('login'));
});
