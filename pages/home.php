<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';

const HOME_BULAN_PENDEK = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
const HOME_BULAN        = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const HOME_HARI         = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

$stats = [
    'gudang' => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
    'toko'   => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
    'kantin' => ['tersedia' => 0, 'total' => 0, 'terisi' => 0],
];
$totalPenyewa = 0;
$kontrakAktif = 0;
$tagihanBulan = 0;
$lunasBulan   = 0;
$terlambat    = [];
$jumlahTerlambat = 0;
$pengajuanMenunggu = 0;
$pesanBelumDibaca  = 0;
$chartNilai = array_fill(0, 6, 0);
$chartLabel = [];

if ($pdo) {
    try {
        $catMap = [1 => 'gudang', 2 => 'toko', 3 => 'kantin'];
        $stmt = $pdo->query("SELECT kategori_id, COUNT(*) total, SUM(status='Terisi') terisi, SUM(status='Kosong') tersedia
                             FROM units GROUP BY kategori_id");
        foreach ($stmt->fetchAll() as $row) {
            $key = $catMap[$row['kategori_id']] ?? null;
            if ($key) {
                $stats[$key] = ['tersedia' => (int)$row['tersedia'], 'total' => (int)$row['total'], 'terisi' => (int)$row['terisi']];
            }
        }

        $totalPenyewa = (int)$pdo->query("SELECT COUNT(*) FROM penyewa")->fetchColumn();
        $kontrakAktif = (int)$pdo->query("SELECT COUNT(*) FROM kontrak WHERE status = 'Aktif'")->fetchColumn();

        $bulanIni = $pdo->query("SELECT COALESCE(SUM(nominal),0) total, COALESCE(SUM(CASE WHEN status='Lunas' THEN nominal END),0) lunas
                                 FROM tagihan WHERE periode_bulan = MONTH(CURDATE()) AND periode_tahun = YEAR(CURDATE())")->fetch();
        $tagihanBulan = (int)$bulanIni['total'];
        $lunasBulan   = (int)$bulanIni['lunas'];

        $jumlahTerlambat = (int)$pdo->query("SELECT COUNT(*) FROM tagihan WHERE status <> 'Lunas' AND tanggal_jatuh_tempo < CURDATE()")->fetchColumn();
        $terlambat = $pdo->query("
            SELECT t.nomor, t.nominal, t.tanggal_jatuh_tempo, DATEDIFF(CURDATE(), t.tanggal_jatuh_tempo) hari,
                   p.nama, u.kode AS kode_unit
            FROM tagihan t
            JOIN penyewa p ON p.id = t.penyewa_id
            JOIN units u   ON u.id = t.unit_id
            WHERE t.status <> 'Lunas' AND t.tanggal_jatuh_tempo < CURDATE()
            ORDER BY t.tanggal_jatuh_tempo ASC LIMIT 5")->fetchAll();

        $pengajuanMenunggu = (int)$pdo->query("SELECT COUNT(*) FROM booking_requests WHERE status = 'Menunggu'")->fetchColumn();
        $pesanBelumDibaca  = (int)$pdo->query("SELECT COUNT(*) FROM pesan WHERE pengirim = 'tenant' AND is_read = 0")->fetchColumn();

        $rev = $pdo->prepare("SELECT COALESCE(SUM(nominal),0) FROM tagihan WHERE periode_bulan = ? AND periode_tahun = ?");
        for ($i = 5; $i >= 0; $i--) {
            $ts = strtotime(date('Y-m-01') . " -$i months");
            $rev->execute([(int)date('n', $ts), (int)date('Y', $ts)]);
            $chartLabel[] = HOME_BULAN_PENDEK[(int)date('n', $ts) - 1];
            $chartNilai[5 - $i] = (int)$rev->fetchColumn();
        }
    } catch (PDOException $e) {
        error_log('[home] ' . $e->getMessage());
    }
}

$totalUnit     = $stats['gudang']['total'] + $stats['toko']['total'] + $stats['kantin']['total'];
$totalTerisi   = $stats['gudang']['terisi'] + $stats['toko']['terisi'] + $stats['kantin']['terisi'];
$totalTersedia = $stats['gudang']['tersedia'] + $stats['toko']['tersedia'] + $stats['kantin']['tersedia'];
$persenHunian  = $totalUnit > 0 ? (int)round($totalTerisi / $totalUnit * 100) : 0;

$rp = fn(int $n) => 'Rp ' . number_format($n, 0, ',', '.');
$tglIndo = function (string $tgl, bool $jam = false): string {
    $ts = strtotime($tgl);
    return date('j', $ts) . ' ' . HOME_BULAN_PENDEK[(int)date('n', $ts) - 1] . ($jam ? ', ' . date('H.i', $ts) : ' ' . date('Y', $ts));
};

// Tanggal hari ini menurut waktu Indonesia (WIB), apa pun zona waktu server
$sekarang = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
$hariIni  = HOME_HARI[(int)$sekarang->format('w')] . ', ' . $sekarang->format('j') . ' '
          . HOME_BULAN[(int)$sekarang->format('n') - 1] . ' ' . $sekarang->format('Y');
$namaUser = $_SESSION['username'] ?? 'Administrator';
$namaBulanIni = HOME_BULAN[(int)$sekarang->format('n') - 1];

$adaTindakan = $jumlahTerlambat > 0 || $pengajuanMenunggu > 0 || $pesanBelumDibaca > 0;
?>

<!-- Judul -->
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
  <div>
    <p class="dash-date"><?= $hariIni ?></p>
    <h1 class="dash-title">Halo, <?= htmlspecialchars($namaUser) ?></h1>
  </div>
  <div class="flex flex-wrap gap-2">
    <a href="dashboard.php?page=pengajuan" class="btn">
      Pengajuan sewa
      <?php if ($pengajuanMenunggu > 0): ?><span class="btn-count"><?= $pengajuanMenunggu ?></span><?php endif; ?>
    </a>
    <a href="dashboard.php?page=scan_meter" class="btn btn-primary">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM14 14h2v2h-2z"/></svg>
      Scan meteran
    </a>
  </div>
</div>

<!-- Angka utama -->
<section class="kpi-grid kpi-5 panel mb-6" aria-label="Ringkasan">
  <div class="kpi">
    <p class="kpi-label">Tagihan <?= $namaBulanIni ?></p>
    <p class="kpi-value"><?= $rp($tagihanBulan) ?></p>
    <p class="kpi-note num"><?= $rp($lunasBulan) ?> sudah lunas</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Unit tersedia</p>
    <p class="kpi-value"><?= $totalTersedia ?> <small>/ <?= $totalUnit ?></small></p>
    <p class="kpi-note">Hunian <?= $persenHunian ?>%</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Kontrak aktif</p>
    <p class="kpi-value"><?= $kontrakAktif ?></p>
    <p class="kpi-note">Sedang berjalan</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Data penyewa</p>
    <p class="kpi-value"><?= $totalPenyewa ?></p>
    <p class="kpi-note"><a href="dashboard.php?page=penyewa" class="link">Lihat daftar</a></p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Tagihan terlambat</p>
    <p class="kpi-value <?= $jumlahTerlambat > 0 ? 'is-danger' : '' ?>"><?= $jumlahTerlambat ?></p>
    <p class="kpi-note"><?= $jumlahTerlambat > 0 ? 'Lewat jatuh tempo, belum lunas' : 'Semua tagihan tepat waktu' ?></p>
  </div>
</section>

<!-- Semua menu -->
<?php
$ikon = [
  'gudang'  => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
  'toko'    => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
  'kantin'  => 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4',
  'dokumen' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
  'pesan'   => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
  'tagihan' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
  'penyewa' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
  'scan'    => 'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM14 14h2v2h-2z',
  'bank'    => 'M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
  'atur'    => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
  'profil'  => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
];
$menu = [
  ['Gudang',               'gudang',        'gudang',  $stats['gudang']['tersedia'] . ' unit kosong', false],
  ['Toko',                 'toko',          'toko',    $stats['toko']['tersedia'] . ' unit kosong', false],
  ['Kantin · Pergudangan', 'kantin_gudang', 'kantin',  'Kantin di area gudang', false],
  ['Kantin · Pertokoan',   'kantin_toko',   'kantin',  'Kantin di area toko', false],
  ['Pengajuan Sewa',       'pengajuan',     'dokumen', $pengajuanMenunggu > 0 ? $pengajuanMenunggu . ' menunggu persetujuan' : 'Tidak ada yang menunggu', $pengajuanMenunggu > 0],
  ['Pesan',                'pesan',         'pesan',   $pesanBelumDibaca > 0 ? $pesanBelumDibaca . ' belum dibaca' : 'Percakapan dengan penyewa', $pesanBelumDibaca > 0],
  ['Penagihan',            'tagihan',       'tagihan', $jumlahTerlambat > 0 ? $jumlahTerlambat . ' tagihan terlambat' : 'Tagihan & pembayaran', $jumlahTerlambat > 0],
  ['Data Penyewa',         'penyewa',       'penyewa', $totalPenyewa . ' penyewa · kirim tagihan', false],
  ['Scan Meteran',         'scan_meter',    'scan',    'Catat meteran listrik & air', false],
  ['Rekening Perusahaan',  'rekening',      'bank',    'Rekening pembayaran sewa', false],
];
if (($_SESSION['user_role'] ?? '') === 'superadmin') {
  $menu[] = ['Pengaturan', 'pengaturan', 'atur', 'Pengguna, akun penyewa, tarif', false];
}
$menu[] = ['Profil Saya', 'profil', 'profil', 'Akun & riwayat aktivitas', false];
?>
<section class="panel mb-6">
  <div class="panel-head">
    <h2 class="panel-title">Menu</h2>
  </div>
  <div class="menu-grid">
    <?php foreach ($menu as [$judul, $halaman, $ik, $ket, $perlu]): ?>
      <a href="dashboard.php?page=<?= $halaman ?>" class="menu-item">
        <span class="menu-icon"><svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="<?= $ikon[$ik] ?>"/></svg></span>
        <span class="min-w-0">
          <span class="menu-title"><?= htmlspecialchars($judul) ?></span>
          <span class="menu-note <?= $perlu ? 'is-alert' : '' ?>"><?= htmlspecialchars($ket) ?></span>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- Grafik + hunian -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <section class="panel lg:col-span-2">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Tagihan per bulan</h2>
        <p class="panel-sub">Total nominal yang ditagihkan, 6 bulan terakhir</p>
      </div>
    </div>
    <div class="panel-body">
      <?php if (array_sum($chartNilai) === 0): ?>
        <p class="empty-note" style="padding:70px 18px">Belum ada tagihan dalam 6 bulan terakhir. Grafik muncul setelah tagihan pertama dikirim.</p>
      <?php else: ?>
      <div style="height:220px">
        <canvas id="revenueChart"
                data-labels="<?= htmlspecialchars(json_encode($chartLabel)) ?>"
                data-values="<?= htmlspecialchars(json_encode($chartNilai)) ?>"></canvas>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Hunian unit</h2>
        <p class="panel-sub num"><?= $totalTerisi ?> dari <?= $totalUnit ?> unit terisi</p>
      </div>
    </div>
    <div class="panel-body space-y-5">
      <?php foreach ([['Gudang', 'gudang', 'gudang'], ['Toko', 'toko', 'toko'], ['Kantin', 'kantin', 'kantin_gudang']] as [$label, $key, $link]):
        $d = $stats[$key];
        $pct = $d['total'] > 0 ? (int)round($d['terisi'] / $d['total'] * 100) : 0;
      ?>
        <div>
          <div class="flex items-baseline justify-between gap-3 mb-1.5">
            <a href="dashboard.php?page=<?= $link ?>" class="row-title hover:underline"><?= $label ?></a>
            <span class="num text-[13px]" style="color:var(--text-secondary)"><?= $d['terisi'] ?>/<?= $d['total'] ?> terisi</span>
          </div>
          <div class="bar"><span style="width:<?= $pct ?>%"></span></div>
          <div class="flex items-center justify-between gap-3 mt-1">
            <p class="row-sub num"><?= $d['tersedia'] ?> kosong · <?= $pct ?>%</p>
            <a href="dashboard.php?page=<?= $link ?>" class="link">Lihat unit</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<!-- Tindak lanjut -->
<div>
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Perlu ditindaklanjuti</h2>
        <p class="panel-sub"><?= $adaTindakan ? 'Diurutkan dari yang paling lama tertunda' : 'Tidak ada yang tertunda' ?></p>
      </div>
    </div>
    <div>
      <?php foreach ($terlambat as $t): ?>
        <div class="row-item">
          <span class="row-dot is-danger"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title truncate"><?= htmlspecialchars($t['nama']) ?> · <?= htmlspecialchars($t['kode_unit']) ?></p>
            <p class="row-sub num">Jatuh tempo <?= $tglIndo($t['tanggal_jatuh_tempo']) ?> · <?= $rp((int)$t['nominal']) ?></p>
          </div>
          <span class="tag tag-danger"><?= (int)$t['hari'] ?> hari</span>
        </div>
      <?php endforeach; ?>
      <?php if ($jumlahTerlambat > count($terlambat)): ?>
        <div class="row-item"><a href="dashboard.php?page=tagihan" class="link">Lihat <?= $jumlahTerlambat - count($terlambat) ?> tagihan terlambat lainnya</a></div>
      <?php endif; ?>
      <?php if ($pengajuanMenunggu > 0): ?>
        <div class="row-item">
          <span class="row-dot is-warn"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title"><?= $pengajuanMenunggu ?> pengajuan sewa menunggu persetujuan</p>
          </div>
          <a href="dashboard.php?page=pengajuan" class="link">Tinjau</a>
        </div>
      <?php endif; ?>
      <?php if ($pesanBelumDibaca > 0): ?>
        <div class="row-item">
          <span class="row-dot is-brand"></span>
          <div class="flex-1 min-w-0">
            <p class="row-title"><?= $pesanBelumDibaca ?> pesan penyewa belum dibaca</p>
          </div>
          <a href="dashboard.php?page=pesan" class="link">Buka</a>
        </div>
      <?php endif; ?>
      <?php if (!$adaTindakan): ?>
        <p class="empty-note">Tagihan, pengajuan, dan pesan sudah tertangani semua.</p>
      <?php endif; ?>
    </div>
  </section>

</div>
