<?php

// Situs contoh untuk BrowserTabTest, dilayani oleh server bawaan PHP di PC ini.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$isSent = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($path === '/pindah') {
    header('Location: '.$_GET['ke']);

    return;
}

// Setiap permintaan dicatat, supaya tes tahu mana yang benar-benar terkirim.
file_put_contents(getenv('CATATAN'), "{$_SERVER['REQUEST_METHOD']} {$_SERVER['HTTP_HOST']} {$_SERVER['REQUEST_URI']}\n", FILE_APPEND);
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>Toko Contoh</title></head>
<body>
<nav><a href="/">Beranda</a> <a href="/kontak">Kontak</a></nav>
<main>
<?php if ($isSent) { ?>
    <h1>Terkirim</h1><p>Terima kasih, <?= htmlspecialchars($_POST['nama'] ?? '') ?>, kota <?= htmlspecialchars($_POST['kota'] ?? '') ?>.</p>
<?php } elseif (isset($_GET['q'])) { ?>
    <h1>Hasil untuk <?= htmlspecialchars($_GET['q']) ?></h1>
<?php } elseif ($path === '/kontak') { ?>
    <h1>Kontak</h1><p>Telepon 0561.</p>
<?php } else { ?>
    <h1>Barang</h1>
    <p>Stok <b>tersisa</b> 5.</p>
    <form action="/"><input name="q" placeholder="Cari barang"><button>Cari</button></form>
    <form method="post" action="/pesan">
        <label>Nama <input name="nama" value="Budi"></label>
        <label>Kota <select name="kota"><option>Jakarta</option><option>Pontianak</option></select></label>
        <label>Kata sandi <input type="password" name="sandi" value="sangat-rahasia"></label>
        <button>Pesan sekarang</button>
    </form>
    <a href="/pindah?ke=http://localhost:<?= $_SERVER['SERVER_PORT'] ?>/kontak">Mitra</a>
    <button type="button" onclick="document.querySelector('#hasil').textContent = confirm('Yakin?') ? 'Diterima' : 'Dibatalkan'">Tanya</button>
    <p id="hasil"></p>
    <button type="button" onclick="setTimeout(() => { document.querySelector('#nanti').textContent = 'Muncul belakangan' }, 300)">Muat</button>
    <p id="nanti"></p>
    <a href="/kontak" target="_blank">Kontak di tab baru</a>
    <button type="button" onclick="window.open('/kontak')">Buka jendela</button>
<?php } ?>
</main>
</body>
</html>
