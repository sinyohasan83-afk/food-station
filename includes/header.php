<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?= $pageTitle ?? 'PT. Food Station — Management System' ?></title>

  <!-- Anti-flash: terapkan tema SEBELUM render agar tidak berkedip -->
  <script>
    (function(){
      var t = localStorage.getItem('fs_theme') || 'dark';
      document.documentElement.setAttribute('data-theme', t);
      if (t === 'light') document.documentElement.classList.add('light-preload');
    })();
  </script>
  <style>
    /* Warna dasar cadangan: kalau style.css gagal dimuat, teks tetap terbaca */
    html            { background: #111513; color: #e6e9e7; }
    html.light-preload { background: #f3f4f1; color: #1b1f1c; }
    html.light-preload body { color: #1b1f1c; }
  </style>

  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="<?= $assetBase ?? '' ?>assets/css/style.css?v=<?= substr((string) @md5_file(__DIR__ . '/../assets/css/style.css'), 0, 10) ?>"/>
</head>
