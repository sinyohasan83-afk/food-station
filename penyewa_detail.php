<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

require_once 'includes/db.php';
require_once 'includes/meter.php';
require_once 'includes/flash.php';

$id = (int)($_GET['id'] ?? 0);
$penyewa = null;
$kontrakList = [];
$meterUnits = [];

if ($pdo && $id > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM penyewa WHERE id = ?");
        $stmt->execute([$id]);
        $penyewa = $stmt->fetch();

        if ($penyewa) {
            $kStmt = $pdo->prepare("
                SELECT k.*, u.kode AS kode_unit, u.nama AS nama_unit, ku.nama AS kategori,
                       (SELECT COUNT(*) FROM tagihan t WHERE t.kontrak_id = k.id AND t.status <> 'Lunas') AS belum_lunas
                FROM kontrak k
                JOIN units u ON u.id = k.unit_id
                JOIN kategori_unit ku ON ku.id = u.kategori_id
                WHERE k.penyewa_id = ?
                ORDER BY (k.status = 'Aktif') DESC, k.created_at DESC
            ");
            $kStmt->execute([$id]);
            $kontrakList = $kStmt->fetchAll();
        }
    } catch (PDOException $e) {
        $penyewa = null;
    }

    // QR meteran untuk unit yang sedang disewa (kontrak Aktif)
    if ($penyewa) {
        try {
            meter_ensure_schema($pdo);
            foreach ($kontrakList as $k) {
                if ($k['status'] !== 'Aktif') continue;
                meter_pastikan_id($pdo, (int)$k['unit_id']);
            }
            $mStmt = $pdo->prepare("
                SELECT u.id, u.kode, u.nama, u.meter_listrik_id, u.meter_air_id,
                       k.nomor AS nomor_kontrak, k.harga_sewa, k.tanggal_mulai, k.tanggal_selesai
                FROM kontrak k JOIN units u ON u.id = k.unit_id
                WHERE k.penyewa_id = ? AND k.status = 'Aktif'
                ORDER BY u.kode
            ");
            $mStmt->execute([$id]);
            $meterUnits = $mStmt->fetchAll();
        } catch (PDOException $e) {
            error_log('[penyewa_detail] meteran: ' . $e->getMessage());
        }
    }
}

if (!$penyewa) {
    http_response_code(404);
    die('Data penyewa tidak ditemukan.');
}

// Token untuk form "Akhiri kontrak" (dicek di kontrak_akhiri.php)
if (empty($_SESSION['kontrak_token'])) {
    $_SESSION['kontrak_token'] = bin2hex(random_bytes(16));
}
$kontrakToken = $_SESSION['kontrak_token'];

$kodePenyewa = 'PYW-' . str_pad($penyewa['id'], 4, '0', STR_PAD_LEFT);
$isLengkap   = !empty($penyewa['nik_nib']) && !empty($penyewa['alamat']);
$jumlahAktif = count($meterUnits);

function pd_tgl(?string $tgl): string {
    if (!$tgl) return '-';
    $bln = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $t = strtotime($tgl);
    return $t ? date('j', $t) . ' ' . $bln[(int)date('n', $t) - 1] . ' ' . date('Y', $t) : '-';
}
function pd_val(?string $v, string $kosong = 'Belum diisi'): string {
    $v = trim((string)$v);
    return $v === '' ? '<span class="kosong">' . $kosong . '</span>' : htmlspecialchars($v);
}

$alamat = trim(implode(', ', array_filter([
    $penyewa['alamat'] ?? '', $penyewa['kota'] ?? '', $penyewa['provinsi'] ?? '',
]))) . (!empty($penyewa['kode_pos']) ? ' ' . $penyewa['kode_pos'] : '');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Detail Penyewa — <?= htmlspecialchars($penyewa['nama']) ?></title>
  <script>
    // Ikuti tema yang dipilih di dashboard (gelap/terang)
    if (localStorage.getItem('fs_theme') === 'light') document.documentElement.classList.add('terang');
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500&display=swap" rel="stylesheet"/>
  <style>
    :root {
      --brand: #0b7a3e; --brand-text: #5cc48a; --brand-soft: rgba(11,122,62,0.16);
      --danger: #f06b6b; --danger-soft: rgba(240,107,107,0.12); --warn: #e0a23a; --warn-soft: rgba(224,162,58,0.14);
      --bg: #111513; --surface: #191d1b; --surface-2: #1f2421; --border: #2a302c;
      --text: #e6e9e7; --text-2: #b4bbb6; --muted: #8b938d;
    }
    html.terang {
      --brand-text: #0b6a36; --brand-soft: rgba(11,122,62,0.10);
      --danger: #b52f2f; --danger-soft: rgba(181,47,47,0.08); --warn: #8a5a06; --warn-soft: rgba(168,112,15,0.12);
      --bg: #e8ebe4; --surface: #f7f8f4; --surface-2: #eef1ea; --border: #d6dbd2;
      --text: #161b17; --text-2: #3a423c; --muted: #5c655f;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'IBM Plex Sans', system-ui, sans-serif; font-size: 14px; line-height: 1.5; color: var(--text); background: var(--bg); -webkit-font-smoothing: antialiased; }
    a { color: inherit; }
    .wrap { max-width: 880px; margin: 0 auto; padding: 20px 16px 48px; }

    .topbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
    .topbar .crumb { font-size: 13px; color: var(--muted); }
    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; }
    .btn:hover { background: var(--surface-2); }
    .btn-primary { background: var(--brand); border-color: var(--brand); color: #fff; }
    .btn-primary:hover { background: #086132; }
    .btn-danger { background: var(--danger); border-color: var(--danger); color: #fff; }
    .btn-sm { padding: 5px 10px; font-size: 12.5px; }
    .btn-link { background: none; border: 0; padding: 0; font: inherit; font-size: 13px; font-weight: 600; color: var(--brand-text); cursor: pointer; text-decoration: none; }
    .btn-link:hover { text-decoration: underline; }
    .btn-link.merah { color: var(--danger); }

    .flash { padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; font-size: 13.5px; border: 1px solid var(--border); }
    .flash-success { background: var(--brand-soft); color: var(--brand-text); border-color: transparent; }
    .flash-error   { background: var(--danger-soft); color: var(--danger); border-color: transparent; }
    .flash-info    { background: var(--surface-2); color: var(--text-2); }

    .panel { background: var(--surface); border: 1px solid var(--border); border-radius: 10px; margin-bottom: 16px; }
    .panel-head { padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .panel-title { font-size: 15px; font-weight: 600; }
    .panel-sub { font-size: 12.5px; color: var(--muted); }
    .panel-body { padding: 16px 18px; }

    .profil { display: flex; align-items: center; gap: 14px; padding: 18px; }
    .avatar { width: 52px; height: 52px; border-radius: 50%; background: var(--brand); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 700; flex: none; }
    .profil h1 { font-size: 20px; font-weight: 700; line-height: 1.25; }
    .profil .sub { font-size: 13px; color: var(--muted); }
    .profil .kanan { margin-left: auto; text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
    .mono { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-size: 12.5px; color: var(--text-2); }
    .tag { display: inline-block; padding: 2px 9px; border-radius: 20px; font-size: 12px; font-weight: 600; }
    .tag-ok { background: var(--brand-soft); color: var(--brand-text); }
    .tag-warn { background: var(--warn-soft); color: var(--warn); }
    .tag-mati { background: var(--surface-2); color: var(--muted); }
    .tag-batal { background: var(--danger-soft); color: var(--danger); }

    .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 24px; }
    .full { grid-column: 1 / -1; }
    .lbl { font-size: 12px; color: var(--muted); margin-bottom: 1px; }
    .val { font-size: 14px; font-weight: 500; color: var(--text); word-break: break-word; }
    .kosong { color: var(--muted); font-weight: 400; font-style: italic; }

    /* Unit yang disewa: dilipat per unit */
    .unit { border-top: 1px solid var(--border); }
    .unit:first-child { border-top: 0; }
    .unit > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 12px; padding: 12px 18px; }
    .unit > summary::-webkit-details-marker { display: none; }
    .unit > summary:hover { background: var(--surface-2); }
    .unit-nama { font-weight: 600; }
    .unit-info { font-size: 12.5px; color: var(--muted); }
    .panah { margin-left: auto; color: var(--muted); transition: transform .15s ease; flex: none; }
    .unit[open] .panah { transform: rotate(180deg); }
    .unit-isi { padding: 4px 18px 18px; }
    .qr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 200px)); gap: 12px; }
    .qr-card { border: 1px solid var(--border); border-radius: 8px; padding: 12px; text-align: center; background: var(--surface-2); }
    .qr-card .ttl { font-size: 12.5px; font-weight: 600; margin-bottom: 8px; color: var(--text-2); }
    .meter-qr canvas { background: #fff; }
    .meter-qr-btn { display: block; width: 100%; margin-top: 8px; padding: 6px 10px; border-radius: 6px; font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; background: var(--surface); border: 1px solid var(--border); color: var(--brand-text); }
    .meter-qr-btn:hover { background: var(--brand-soft); }
    .unit-aksi { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }

    table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    th { text-align: left; font-size: 12.5px; font-weight: 600; color: var(--muted); padding: 10px 18px; border-bottom: 1px solid var(--border); background: var(--surface-2); }
    td { padding: 11px 18px; border-bottom: 1px solid var(--border); vertical-align: top; }
    tr:last-child td { border-bottom: 0; }
    td .kecil { font-size: 12px; color: var(--muted); }
    .aksi { white-space: nowrap; text-align: right; }
    .aksi > * + * { margin-left: 12px; }
    .tabel-gulir { overflow-x: auto; }
    .tabel-gulir table { min-width: 620px; }
    .kosong-note { padding: 16px 18px; color: var(--muted); font-size: 13.5px; }

    /* Dialog akhiri kontrak */
    dialog { border: 1px solid var(--border); border-radius: 12px; background: var(--surface); color: var(--text); padding: 0; width: min(460px, calc(100vw - 32px)); margin: auto; }
    dialog::backdrop { background: rgba(0,0,0,0.5); }
    .dlg-head { padding: 16px 18px 4px; }
    .dlg-head h2 { font-size: 16px; font-weight: 700; }
    .dlg-body { padding: 8px 18px 4px; font-size: 13.5px; color: var(--text-2); }
    .dlg-body p + p { margin-top: 8px; }
    .pilihan { display: grid; gap: 8px; margin: 12px 0; }
    .pilihan label { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; cursor: pointer; }
    .pilihan label:has(input:checked) { border-color: var(--brand); background: var(--brand-soft); }
    .pilihan b { display: block; color: var(--text); font-weight: 600; }
    .pilihan small { color: var(--muted); font-size: 12.5px; }
    textarea { width: 100%; min-height: 70px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg); color: var(--text); font: inherit; font-size: 13.5px; resize: vertical; }
    textarea:focus { outline: none; border-color: var(--brand); }
    .peringatan { margin-top: 10px; padding: 8px 10px; border-radius: 8px; background: var(--warn-soft); color: var(--warn); font-size: 12.5px; }
    .dlg-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 18px 16px; }

    @media (max-width: 600px) {
      .grid2 { grid-template-columns: 1fr; }
      .profil { flex-wrap: wrap; }
      .profil .kanan { margin-left: 0; align-items: flex-start; text-align: left; width: 100%; flex-direction: row; }
      .qr-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      th, td { padding-left: 12px; padding-right: 12px; }
    }
    @media print {
      :root, html.terang { --bg: #fff; --surface: #fff; --surface-2: #f4f5f2; --border: #d6dbd2; --text: #111; --text-2: #333; --muted: #555; --brand-text: #0b6a36; }
      .topbar, .flash, .meter-qr-btn, .unit-aksi, .aksi, .th-aksi, dialog { display: none !important; }
      .wrap { padding: 0; max-width: none; }
      .unit-isi { display: block !important; }
      .panel { break-inside: avoid; }
    }
  </style>
</head>
<body>
<div class="wrap">

  <div class="topbar">
    <span class="crumb">Data Penyewa · Detail</span>
    <span style="display:flex;gap:8px;">
      <button type="button" class="btn" onclick="window.print()">Cetak</button>
      <button type="button" class="btn" onclick="tutupHalaman()">Tutup</button>
    </span>
  </div>

  <?php if ($flash): ?>
    <div class="flash flash-<?= in_array($flash['type'], ['success','error','info'], true) ? $flash['type'] : 'info' ?>"><?= htmlspecialchars($flash['message']) ?></div>
  <?php endif; ?>

  <!-- Identitas -->
  <section class="panel profil">
    <div class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($penyewa['nama'], 0, 1))) ?></div>
    <div style="min-width:0;">
      <h1><?= htmlspecialchars($penyewa['nama']) ?></h1>
      <p class="sub"><?= htmlspecialchars($penyewa['jenis'] ?: 'Penyewa') ?><?= !empty($penyewa['jabatan_penanggung_jawab']) ? ' · ' . htmlspecialchars($penyewa['jabatan_penanggung_jawab']) : '' ?></p>
    </div>
    <div class="kanan">
      <span class="mono"><?= $kodePenyewa ?></span>
      <span class="tag <?= $isLengkap ? 'tag-ok' : 'tag-warn' ?>"><?= $isLengkap ? 'Data lengkap' : 'Data belum lengkap' ?></span>
    </div>
  </section>

  <!-- Data kontak & alamat -->
  <section class="panel">
    <div class="panel-head"><h2 class="panel-title">Data penyewa</h2></div>
    <div class="panel-body grid2">
      <div><p class="lbl">Telepon</p><p class="val"><?= pd_val($penyewa['telepon'] ?? '') ?></p></div>
      <div><p class="lbl">Email</p><p class="val"><?= pd_val($penyewa['email'] ?? '') ?></p></div>
      <div><p class="lbl">NIK / NIB</p><p class="val"><?= pd_val($penyewa['nik_nib'] ?? '') ?></p></div>
      <div><p class="lbl">NPWP</p><p class="val"><?= pd_val($penyewa['npwp'] ?? '') ?></p></div>
      <div><p class="lbl">Penanggung jawab</p><p class="val"><?= pd_val($penyewa['nama_penanggung_jawab'] ?? '') ?></p></div>
      <div><p class="lbl">Jabatan</p><p class="val"><?= pd_val($penyewa['jabatan_penanggung_jawab'] ?? '') ?></p></div>
      <div class="full"><p class="lbl">Alamat</p><p class="val"><?= pd_val($alamat) ?></p></div>
      <div><p class="lbl">Kontak darurat</p><p class="val"><?= pd_val($penyewa['kontak_darurat_nama'] ?? '') ?></p></div>
      <div><p class="lbl">Telepon darurat</p><p class="val"><?= pd_val($penyewa['kontak_darurat_telepon'] ?? '', '-') ?></p></div>
      <?php if (!empty($penyewa['catatan'])): ?>
        <div class="full"><p class="lbl">Catatan</p><p class="val" style="font-weight:400;"><?= nl2br(htmlspecialchars($penyewa['catatan'])) ?></p></div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Unit yang disewa + QR meteran (dilipat per unit) -->
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Unit yang disewa<?= $jumlahAktif > 0 ? ' (' . $jumlahAktif . ')' : '' ?></h2>
        <p class="panel-sub"><?= $jumlahAktif > 1 ? 'Klik unit untuk melihat QR meteran listrik & air' : 'QR meteran listrik & air' ?></p>
      </div>
    </div>
    <?php if (empty($meterUnits)): ?>
      <p class="kosong-note">Tidak ada unit yang sedang disewa. QR meteran muncul setelah penyewa memiliki kontrak aktif.</p>
    <?php else: foreach ($meterUnits as $mu): $labelUnit = $mu['kode'] . ' – ' . $mu['nama']; ?>
      <details class="unit" <?= $jumlahAktif === 1 ? 'open' : '' ?>>
        <summary>
          <span style="min-width:0;">
            <span class="unit-nama"><?= htmlspecialchars($labelUnit) ?></span><br>
            <span class="unit-info"><?= htmlspecialchars($mu['nomor_kontrak']) ?> · Rp <?= number_format((float)$mu['harga_sewa'], 0, ',', '.') ?>/bln · s/d <?= pd_tgl($mu['tanggal_selesai']) ?></span>
          </span>
          <svg class="panah" width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </summary>
        <div class="unit-isi">
          <div class="qr-grid">
            <?php foreach ([['Meteran listrik', $mu['meter_listrik_id']], ['Meteran air', $mu['meter_air_id']]] as [$judul, $kode]): ?>
              <div class="qr-card">
                <p class="ttl"><?= $judul ?></p>
                <div class="meter-qr" data-lebar="150" data-kode="<?= htmlspecialchars((string)$kode) ?>" data-judul="<?= $judul ?>" data-unit="<?= htmlspecialchars($labelUnit) ?>"></div>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if (!empty($penyewa['tenant_account_id'])): ?>
            <div class="unit-aksi">
              <form method="POST" action="meter_kirim_qr.php" onsubmit="return confirm('Kirim QR meteran unit <?= htmlspecialchars(addslashes($mu['kode'])) ?> ke inbox penyewa?');">
                <input type="hidden" name="penyewa_id" value="<?= (int)$penyewa['id'] ?>"/>
                <input type="hidden" name="unit_id" value="<?= (int)$mu['id'] ?>"/>
                <button type="submit" class="btn btn-sm">Kirim QR ke inbox penyewa</button>
              </form>
            </div>
          <?php endif; ?>
        </div>
      </details>
    <?php endforeach; endif; ?>
  </section>

  <!-- Riwayat kontrak + tombol akhiri -->
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2 class="panel-title">Kontrak</h2>
        <p class="panel-sub">Kontrak aktif bisa diakhiri atau dibatalkan dari sini</p>
      </div>
    </div>
    <?php if (empty($kontrakList)): ?>
      <p class="kosong-note">Belum ada kontrak untuk penyewa ini.</p>
    <?php else: ?>
      <div class="tabel-gulir">
        <table>
          <thead><tr><th>No. kontrak</th><th>Unit</th><th>Masa sewa</th><th>Harga/bln</th><th>Status</th><th class="th-aksi"></th></tr></thead>
          <tbody>
            <?php foreach ($kontrakList as $k):
              $tagCls = match($k['status']) { 'Aktif' => 'tag-ok', 'Berakhir' => 'tag-mati', default => 'tag-batal' };
            ?>
              <tr>
                <td><span class="mono"><?= htmlspecialchars($k['nomor']) ?></span></td>
                <td><?= htmlspecialchars($k['kode_unit']) ?><br><span class="kecil"><?= htmlspecialchars($k['nama_unit']) ?></span></td>
                <td><?= pd_tgl($k['tanggal_mulai']) ?><br><span class="kecil">s/d <?= pd_tgl($k['tanggal_selesai']) ?></span></td>
                <td>Rp <?= number_format((float)$k['harga_sewa'], 0, ',', '.') ?></td>
                <td>
                  <span class="tag <?= $tagCls ?>"><?= htmlspecialchars($k['status']) ?></span>
                  <?php if ((int)$k['belum_lunas'] > 0): ?><br><span class="kecil"><?= (int)$k['belum_lunas'] ?> tagihan belum lunas</span><?php endif; ?>
                </td>
                <td class="aksi">
                  <a href="kontrak_cetak.php?id=<?= (int)$k['id'] ?>" target="_blank" class="btn-link">Lihat</a>
                  <?php if ($k['status'] === 'Aktif'): ?>
                    <button type="button" class="btn-link merah"
                            data-akhiri='<?= htmlspecialchars(json_encode([
                                'id' => (int)$k['id'], 'nomor' => $k['nomor'],
                                'unit' => $k['kode_unit'] . ' – ' . $k['nama_unit'],
                                'belum' => (int)$k['belum_lunas'],
                            ]), ENT_QUOTES) ?>'>Akhiri</button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- Dialog: akhiri / batalkan kontrak -->
<dialog id="dlgAkhiri">
  <form method="POST" action="kontrak_akhiri.php" id="formAkhiri">
    <input type="hidden" name="token" value="<?= htmlspecialchars($kontrakToken) ?>"/>
    <input type="hidden" name="penyewa_id" value="<?= (int)$penyewa['id'] ?>"/>
    <input type="hidden" name="kontrak_id" id="akKontrakId" value=""/>
    <div class="dlg-head"><h2>Akhiri kontrak</h2></div>
    <div class="dlg-body">
      <p>Kontrak <b id="akNomor"></b> untuk unit <b id="akUnit"></b>.</p>
      <div class="pilihan">
        <label><input type="radio" name="status_baru" value="Berakhir" checked>
          <span><b>Berakhir</b><small>Masa sewa selesai / penyewa sudah keluar</small></span></label>
        <label><input type="radio" name="status_baru" value="Dibatalkan">
          <span><b>Dibatalkan</b><small>Kontrak salah dibuat atau sewa batal</small></span></label>
      </div>
      <p class="lbl" style="margin-bottom:4px;">Alasan / keterangan (opsional)</p>
      <textarea name="alasan" maxlength="500" placeholder="Contoh: penyewa pindah ke unit lain"></textarea>
      <p class="peringatan" id="akPeringatan" hidden></p>
      <p style="margin-top:10px;font-size:12.5px;color:var(--muted);">Unit akan kembali berstatus Kosong. Tagihan yang sudah ada tidak dihapus. Penyewa mendapat pemberitahuan di inbox.</p>
    </div>
    <div class="dlg-foot">
      <button type="button" class="btn" onclick="document.getElementById('dlgAkhiri').close()">Batal</button>
      <button type="submit" class="btn btn-danger">Akhiri kontrak</button>
    </div>
  </form>
</dialog>

<script>
function tutupHalaman() {
  window.close();
  // Jika halaman tidak dibuka di tab baru, window.close() tidak berlaku — kembali ke daftar penyewa
  setTimeout(function () { location.href = 'dashboard.php?page=penyewa'; }, 150);
}
// Saat dicetak, semua unit dibuka supaya QR ikut tercetak
window.addEventListener('beforeprint', function () {
  document.querySelectorAll('details.unit').forEach(function (d) { d.open = true; });
});
(function () {
  const dlg = document.getElementById('dlgAkhiri');
  document.querySelectorAll('[data-akhiri]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const d = JSON.parse(btn.getAttribute('data-akhiri'));
      document.getElementById('akKontrakId').value = d.id;
      document.getElementById('akNomor').textContent = d.nomor;
      document.getElementById('akUnit').textContent = d.unit;
      const p = document.getElementById('akPeringatan');
      if (d.belum > 0) {
        p.textContent = 'Masih ada ' + d.belum + ' tagihan belum lunas untuk kontrak ini. Tagihan tetap tercatat di Penagihan setelah kontrak diakhiri.';
        p.hidden = false;
      } else { p.hidden = true; }
      dlg.querySelector('textarea').value = '';
      dlg.querySelector('input[value="Berakhir"]').checked = true;
      if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
    });
  });
  document.getElementById('formAkhiri').addEventListener('submit', function (e) {
    const status = this.querySelector('input[name="status_baru"]:checked').value;
    const nomor = document.getElementById('akNomor').textContent;
    if (!confirm((status === 'Berakhir' ? 'Akhiri' : 'Batalkan') + ' kontrak ' + nomor + '? Tindakan ini tidak bisa dibatalkan dari aplikasi.')) e.preventDefault();
  });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script src="assets/js/meter-qr.js?v=<?= substr((string) @md5_file(__DIR__ . '/assets/js/meter-qr.js'), 0, 10) ?>"></script>
</body>
</html>
