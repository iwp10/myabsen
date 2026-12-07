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
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->guruUser = User::factory()->create(['role' => 'guru', 'name' => 'Budi Santoso']);
    $this->guru = Guru::create(['user_id' => $this->guruUser->id, 'nip' => '198501012010011001']);

    $this->guruLainUser = User::factory()->create(['role' => 'guru', 'name' => 'Siti Rahma']);
    $this->guruLain = Guru::create(['user_id' => $this->guruLainUser->id, 'nip' => '198802022012012002']);

    $this->jurusanRPL = Jurusan::create(['nama' => 'Rekayasa Perangkat Lunak', 'kode' => 'RPL']);
    $this->jurusanTKJ = Jurusan::create(['nama' => 'Teknik Komputer Jaringan', 'kode' => 'TKJ']);

    $this->kelasA = Kelas::create(['jurusan_id' => $this->jurusanRPL->id, 'nama' => 'X RPL 1', 'tingkat' => 10, 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
    $this->kelasB = Kelas::create(['jurusan_id' => $this->jurusanRPL->id, 'nama' => 'XI RPL 1', 'tingkat' => 11, 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);
    $this->kelasLain = Kelas::create(['jurusan_id' => $this->jurusanTKJ->id, 'nama' => 'XII TKJ 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027', 'semester' => 'Ganjil']);

    $this->mapel1 = Mapel::create(['nama' => 'Pemrograman Berorientasi Objek', 'kode' => 'PBO']);
    $this->mapel2 = Mapel::create(['nama' => 'Basis Data', 'kode' => 'BD']);
    $this->mapelLain = Mapel::create(['nama' => 'Jaringan Nirkabel Khusus', 'kode' => 'JNK']);

    // Jadwal guru Budi (2 kelas, 2 mapel)
    Jadwal::create([
        'kelas_id' => $this->kelasA->id,
        'mapel_id' => $this->mapel1->id,
        'guru_id' => $this->guru->id,
        'hari' => 'senin',
        'jam_mulai' => '07:30:00',
        'jam_selesai' => '09:00:00',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);
    Jadwal::create([
        'kelas_id' => $this->kelasA->id,
        'mapel_id' => $this->mapel2->id,
        'guru_id' => $this->guru->id,
        'hari' => 'selasa',
        'jam_mulai' => '09:15:00',
        'jam_selesai' => '10:45:00',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);
    Jadwal::create([
        'kelas_id' => $this->kelasB->id,
        'mapel_id' => $this->mapel1->id,
        'guru_id' => $this->guru->id,
        'hari' => 'rabu',
        'jam_mulai' => '07:30:00',
        'jam_selesai' => '09:00:00',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);

    // Jadwal guru lain (tidak boleh masuk modal dan statistik Budi)
    Jadwal::create([
        'kelas_id' => $this->kelasLain->id,
        'mapel_id' => $this->mapelLain->id,
        'guru_id' => $this->guruLain->id,
        'hari' => 'kamis',
        'jam_mulai' => '08:00:00',
        'jam_selesai' => '09:30:00',
        'tahun_ajaran' => '2026/2027',
        'semester' => 'Ganjil',
    ]);
});

test('dashboard guru: kartu Total Kelas dan Total Mapel memuat pemicu modal dan menampilkan data yang sesuai', function () {
    $response = $this->actingAs($this->guruUser)->get(route('guru.dashboard'));

    $response->assertStatus(200);

    // Memuat pemicu Alpine untuk kedua modal
    $response->assertSee('modal-daftar-kelas');
    $response->assertSee('modal-daftar-mapel');
    $response->assertSee('role="button"', false);
    $response->assertSee('tabindex="0"', false);

    // Kartu menampilkan angka yang sesuai (2 kelas, 2 mapel) dengan warna netral tanpa badge redundan
    $response->assertSee('Daftar Kelas');
    $response->assertSee('Daftar Mapel');
    $response->assertDontSee('Klik rincian');
    $response->assertSee('border-l-slate-600 dark:border-l-slate-400', false);
    $response->assertDontSee('border-l-blue-600');
    $response->assertDontSee('border-l-teal-600');
    $response->assertSee('<h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">', false);
    $response->assertSee('focus-visible:ring-4 focus-visible:ring-emerald-500', false);

    // Modal kelas: memuat kelas guru login, bukan kelas guru lain
    $response->assertSee('X RPL 1');
    $response->assertSee('XI RPL 1');
    $response->assertDontSee('XII TKJ 1');

    // Modal mapel: memuat mapel guru login, bukan mapel guru lain
    $response->assertSee('Pemrograman Berorientasi Objek');
    $response->assertSee('Basis Data');
    $response->assertDontSee('Jaringan Nirkabel Khusus');

    // Tautan mengarah ke Jadwal Mengajar dengan parameter yang tepat
    $response->assertSee(route('guru.jadwal', ['kelas_id' => $this->kelasA->id]));
    $response->assertSee(route('guru.jadwal', ['mapel_id' => $this->mapel1->id]));

    // Saat belum ada catatan absensi: seksi Grafik Kehadiran menampilkan empty state tanpa canvas
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Belum ada data kehadiran');
    $response->assertDontSee('<canvas', false);
});

test('dashboard guru: data modal hanya memuat kelas dan mapel guru itu saja pada periode aktif', function () {
    $response = $this->actingAs($this->guruLainUser)->get(route('guru.dashboard'));

    $response->assertStatus(200);

    // Guru lain hanya melihat kelas & mapel miliknya
    $response->assertSee('XII TKJ 1');
    $response->assertSee('Jaringan Nirkabel Khusus');
    $response->assertDontSee('PBO');
});

test('AB-16: dashboard guru mengirim variabel grafikKehadiran terisolasi per guru dan periode aktif, serta menolak role lain', function () {
    app(PeriodeService::class)->setPeriodeAktif('2026/2027', 'Ganjil');

    $siswa1 = Siswa::factory()->create(['kelas_id' => $this->kelasA->id]);
    $siswa2 = Siswa::factory()->create(['kelas_id' => $this->kelasA->id]);

    $jadwalBudi = Jadwal::where('guru_id', $this->guru->id)->first();
    $jadwalLain = Jadwal::where('guru_id', $this->guruLain->id)->first();

    $sesiBudi = SesiAbsensi::create([
        'jadwal_id' => $jadwalBudi->id,
        'tanggal' => '2026-09-07',
        'diabsen_oleh' => $this->guruUser->id,
    ]);
    DetailAbsensi::create(['sesi_absensi_id' => $sesiBudi->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::HADIR]);
    DetailAbsensi::create(['sesi_absensi_id' => $sesiBudi->id, 'siswa_id' => $siswa2->id, 'status' => StatusKehadiran::ALPA]);

    // Data guru lain (tidak boleh masuk grafik Budi)
    $sesiLain = SesiAbsensi::create([
        'jadwal_id' => $jadwalLain->id,
        'tanggal' => '2026-09-10',
        'diabsen_oleh' => $this->guruLainUser->id,
    ]);
    DetailAbsensi::create(['sesi_absensi_id' => $sesiLain->id, 'siswa_id' => $siswa1->id, 'status' => StatusKehadiran::HADIR]);

    $response = $this->actingAs($this->guruUser)->get(route('guru.dashboard'));
    $response->assertStatus(200);
    $response->assertViewHas('grafikKehadiran', function (array $grafik): bool {
        return $grafik['is_kosong'] === false
            && $grafik['komposisi']['hadir'] === 1
            && $grafik['komposisi']['alpa'] === 1
            && $grafik['komposisi']['total'] === 2
            && $grafik['komposisi']['persen_kehadiran'] === 50.0
            && count($grafik['tren']) === 1
            && $grafik['tren'][0]['bulan'] === '2026-09'
            && count($grafik['per_kelas_mapel']) === 1
            && $grafik['per_kelas_mapel'][0]['di_bawah_batas'] === true;
    });

    // Memastikan seksi grafik guru, heading h2/h3, 3 kartu grafik, tabel sr-only, dan badge Perlu perhatian tampil
    $response->assertSee('<h2 id="judul-grafik-kehadiran-guru" class="text-lg font-bold text-slate-900 dark:text-white">', false);
    $response->assertSee('Grafik Kehadiran');
    $response->assertSee('Periode aktif: 2026/2027 Ganjil');
    $response->assertSee('Komposisi Status');
    $response->assertSee('Kehadiran per Bulan');
    $response->assertSee('Kehadiran per Kelas-Mapel');
    $response->assertSee('<canvas x-ref="canvas" role="img"', false);
    $response->assertSee('<table class="sr-only">', false);
    $response->assertSee('Perlu perhatian');
    $response->assertSee('50%');
    $response->assertDontSee('Belum ada data kehadiran');

    // Guru tanpa profil menerima struktur grafik kosong tanpa error dan tanpa canvas
    $userGuruTanpaProfil = User::factory()->create(['role' => 'guru']);
    $resTanpaProfil = $this->actingAs($userGuruTanpaProfil)->get(route('guru.dashboard'));
    $resTanpaProfil->assertStatus(200);
    $resTanpaProfil->assertViewHas('grafikKehadiran', fn (array $grafik): bool => $grafik['is_kosong'] === true && $grafik['per_kelas_mapel'] === []);
    $resTanpaProfil->assertSee('Belum ada data kehadiran');
    $resTanpaProfil->assertDontSee('<canvas', false);

    // Akses role lain tetap ditolak 403
    $admin = User::factory()->create(['role' => 'admin']);
    $siswaUser = User::factory()->create(['role' => 'siswa']);
    $this->actingAs($admin)->get(route('guru.dashboard'))->assertStatus(403);
    $this->actingAs($siswaUser)->get(route('guru.dashboard'))->assertStatus(403);
});
