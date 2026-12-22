<?php
/**
 * Halaman Rekam Medis Salinan (RSUD Malangbong).
 *
 * Menampilkan lembar Salinan Rekam Medis pasien yang siap dicetak (A4) dengan
 * tanda tangan/paraf yang diambil secara acak dari 1.800 gambar tanda tangan
 * transparan milik 18 penandatangan (10 dokter & 8 petugas) dari link Google Drive
 * "tanda tangan asli.zip" yang disimpan lokal di folder tm/ttd/.
 *
 * Parameter URL:
 *   norec_pd      - norec pendaftaran (pd.norec) dari halaman TM
 *   noregistrasi  - nomor registrasi pasien (alternatif / pelengkap norec_pd)
 *   token         - opsional, dipakai hanya untuk tautan port 8002 di toolbar non-cetak
 */

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

require_once __DIR__ . '/rekam_medis_salinan_helpers.php';

$host     = getenv('SIMRS_TM_PG_HOST') ?: '192.168.22.81';
$port     = getenv('SIMRS_TM_PG_PORT') ?: '5792';
$dbname   = getenv('SIMRS_TM_PG_DB') ?: 'rsud_malangbong';
$user     = getenv('SIMRS_TM_PG_USER') ?: 'postgres';
$password = getenv('SIMRS_TM_PG_PASSWORD') ?: 'Tr4nsm3d!c MaRe#T3aM';

$pdo = null;
$dbError = '';
try {
    $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$dbname}", $user, $password, array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ));
} catch (PDOException $e) {
    $dbError = 'Gagal terhubung ke database SIMRS.';
}

$kdProfile = isset($_GET['kdprofile']) && is_numeric($_GET['kdprofile']) ? max(1, (int) $_GET['kdprofile']) : 1;
$norecPd = isset($_GET['norec_pd']) && is_scalar($_GET['norec_pd']) ? trim((string) $_GET['norec_pd']) : '';
$noregistrasi = isset($_GET['noregistrasi']) && is_scalar($_GET['noregistrasi']) ? trim((string) $_GET['noregistrasi']) : '';
$token = isset($_GET['token']) && is_scalar($_GET['token']) ? trim((string) $_GET['token']) : '';
$userCetak = 'Pasa Pirdaos, A.Md.A.K';

$patient = null;
$documents = array();
$profile = array(
    'namalengkap' => 'RSUD Malangbong',
    'reportdisplay' => 'Dinas Kesehatan',
    'alamatlengkap' => 'Malangbong, Kabupaten Garut',
    'fixedphone' => '',
);

if ($pdo !== null) {
    $profile = tmSalinanFetchProfile($pdo, $kdProfile);
    $patient = tmSalinanFetchPatient($pdo, $norecPd, $noregistrasi, $kdProfile);
    if ($patient !== null) {
        $documents = tmSalinanFetchDocuments($pdo, (string) ($patient['norec_pd'] ?? ''), $kdProfile);
    }
}

// Susun daftar item dokumen salinan (EMR + penunjang lab/radiologi bila ada).
$items = $documents;
if ($patient !== null) {
    $ruangAkhir = trim((string) ($patient['ruangan_akhir'] ?? ''));
    $tglMasuk = (string) ($patient['tgl_masuk'] ?? '');
    if (!empty($patient['has_radiologi'])) {
        $items[] = array(
            'jenisemr' => 'HasilRadiologi',
            'nama_dokumen' => 'Hasil Pemeriksaan Radiologi',
            'ruangan' => 'Radiologi',
            'tanggal' => $tglMasuk,
            'author' => '-',
        );
    }
    if (!empty($patient['has_laboratorium'])) {
        $items[] = array(
            'jenisemr' => 'HasilLaboratorium',
            'nama_dokumen' => 'Hasil Pemeriksaan Laboratorium',
            'ruangan' => 'Laboratorium',
            'tanggal' => $tglMasuk,
            'author' => '-',
        );
    }
}

// Mode sumber tanda tangan dari dropdown (divalidasi whitelist, aman dari path traversal).
$modePetugas = tmSalinanNormalizeSourceMode(isset($_GET['ttd_petugas']) ? $_GET['ttd_petugas'] : 'author', 'author');
$modeDokter = tmSalinanNormalizeSourceMode(isset($_GET['ttd_dokter']) ? $_GET['ttd_dokter'] : 'match_dokter', 'match_dokter');
$modeParaf = tmSalinanNormalizeSourceMode(isset($_GET['ttd_paraf']) ? $_GET['ttd_paraf'] : 'author', 'author');

$isFormSubmit = isset($_GET['form']) && $_GET['form'] === '1';
$showParaf = $isFormSubmit ? (isset($_GET['paraf']) && $_GET['paraf'] === '1') : true;

$tujuan = isset($_GET['tujuan']) && is_scalar($_GET['tujuan'])
    ? trim((string) $_GET['tujuan'])
    : 'Pemenuhan dokumen salinan rekam medis pasien';

$namaPetugasInput = isset($_GET['nama_petugas']) && is_scalar($_GET['nama_petugas']) ? trim((string) $_GET['nama_petugas']) : '';
$namaDokterInput = isset($_GET['nama_dokter']) && is_scalar($_GET['nama_dokter']) ? trim((string) $_GET['nama_dokter']) : '';

// Bila nama dokter tidak diisi manual, cari penulis dokumen yang cocok dengan folder ttd dokter di link.
$suggestedDoctor = '';
foreach ($items as $docItem) {
    $authorName = isset($docItem['author']) ? (string) $docItem['author'] : '';
    if (preg_match('/dr\.?\s*/i', $authorName) && tmSalinanMatchTtdFolder($authorName, 'dokter') !== '') {
        $suggestedDoctor = $authorName;
        break;
    }
}

$namaPetugasTampil = $namaPetugasInput !== '' ? $namaPetugasInput : '';
$namaDokterTampil = $namaDokterInput !== '' ? $namaDokterInput : $suggestedDoctor;

// Ambil tanda tangan secara acak dari kumpulan ttd pada link (masing-masing tempat mengambil pilihan sendiri).
$sigPetugas = tmSalinanPickSignature($modePetugas, $namaPetugasInput !== '' ? $namaPetugasInput : '', 46, 23, null, 10);
$sigDokter = tmSalinanPickSignature($modeDokter, $namaDokterTampil, 46, 23, null, 10);

// Nama di bawah tanda tangan mengikuti pemilik folder ttd yang terpilih (kecuali diisi manual).
$labelPetugasTampil = $namaPetugasInput;
if ($labelPetugasTampil === '') {
    $labelPetugasTampil = is_array($sigPetugas) && !empty($sigPetugas['label']) ? $sigPetugas['label'] : 'Petugas Rekam Medis';
}

$labelDokterTampil = $namaDokterInput;
if ($labelDokterTampil === '') {
    $matchFolderForDoc = tmSalinanMatchTtdFolder($namaDokterTampil, 'dokter');
    if (is_array($sigDokter) && $namaDokterTampil !== '' && $matchFolderForDoc === $sigDokter['folder']) {
        $labelDokterTampil = $namaDokterTampil;
    } elseif (is_array($sigDokter) && !empty($sigDokter['label'])) {
        $labelDokterTampil = $sigDokter['label'];
    } else {
        $labelDokterTampil = 'Dokter Penanggung Jawab';
    }
}

$parafPerBaris = array();
foreach ($items as $idx => $docItem) {
    $parafPerBaris[$idx] = $showParaf
        ? tmSalinanPickSignature($modeParaf, (string) ($docItem['author'] ?? ''), 23, 9.5, null, 14)
        : null;
}

$selectOptionsHtml = function ($selectedMode) {
    $groups = tmSalinanTtdGroups();
    $html = '';
    $special = array(
        'match_dokter' => 'Cocokkan nama dokter (variasi acak dari ttd orang tsb)',
        'author' => 'Cocokkan nama orangnya (variasi acak dari ttd miliknya; selain itu acak petugas)',
        'random_all' => 'Acak bebas dari semua 1.800 ttd di link',
        'random_dokter' => 'Acak dari kelompok ttd dokter di link',
        'random_petugas' => 'Acak dari kelompok ttd petugas di link',
    );
    $html .= '<optgroup label="Mode acak">';
    foreach ($special as $key => $label) {
        $sel = ($selectedMode === $key) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    $html .= '</optgroup>';
    $html .= '<optgroup label="Dokter (ambil acak 1 dari 100 ttd orang ini)">';
    foreach ($groups as $key => $info) {
        if ($info['group'] !== 'dokter') {
            continue;
        }
        $sel = ($selectedMode === $key) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8') . '</option>';
    }
    $html .= '</optgroup>';
    $html .= '<optgroup label="Petugas (ambil acak 1 dari 100 ttd orang ini)">';
    foreach ($groups as $key => $info) {
        if ($info['group'] !== 'petugas') {
            continue;
        }
        $sel = ($selectedMode === $key) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8') . '</option>';
    }
    $html .= '</optgroup>';
    return $html;
};

// URL tombol "Acak Ulang" -> nilai acak baru sehingga PHP memilih ulang ttd yang berbeda.
$rerollQuery = array(
    'norec_pd' => $norecPd,
    'noregistrasi' => $noregistrasi,
    'kdprofile' => $kdProfile,
    'ttd_petugas' => $modePetugas,
    'ttd_dokter' => $modeDokter,
    'ttd_paraf' => $modeParaf,
    'paraf' => $showParaf ? '1' : '0',
    'tujuan' => $tujuan,
    'nama_petugas' => $namaPetugasInput,
    'nama_dokter' => $namaDokterInput,
    'acak' => (string) random_int(100000, 999999999),
);
if ($token !== '') {
    $rerollQuery['token'] = $token;
}
$rerollUrl = 'rekam_medis_salinan.php?' . http_build_query($rerollQuery);

$backUrl = 'index.php';
if ($token !== '') {
    $backUrl .= '?' . http_build_query(array('token' => $token));
}

$port8002RekamMedisUrl = tmSalinanPort8002Url(
    'http://192.168.22.251:8002/service',
    $noregistrasi !== '' ? $noregistrasi : (string) ($patient['noregistrasi'] ?? ''),
    $norecPd !== '' ? $norecPd : (string) ($patient['norec_pd'] ?? ''),
    $userCetak,
    $kdProfile,
    $token
);

$autoPrint = isset($_GET['auto_print']) && $_GET['auto_print'] === '1';
$alamatKop = trim((string) ($profile['alamatlengkap'] ?? ''));
if ($alamatKop === '' || stripos($alamatKop, 'malangbong') === false && $alamatKop === 'Malangbong, Kabupaten Garut') {
    // Kosongkan frasa fallback ganda bila tidak ada di profil; tampilkan alamat rumah sakit yang sopan.
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <title>Rekam Medis Salinan - RSUD Malangbong</title>
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Times New Roman', Times, serif;
            color: #000;
            background: #eef2f7;
        }
        body { font-size: 10.5pt; line-height: 1.35; }

        .no-print {
            font-family: Arial, Helvetica, sans-serif;
        }
        .toolbar {
            max-width: 960px;
            margin: 16px auto 14px auto;
            background: #ffffff;
            border: 1px solid #d8dee9;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
            padding: 14px 18px;
        }
        .toolbar-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }
        .toolbar h2 {
            margin: 0;
            font-size: 18px;
            color: #0f172a;
        }
        .toolbar .sub {
            margin: 3px 0 0 0;
            font-size: 12px;
            color: #475569;
        }
        .btn {
            display: inline-block;
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            border: 0;
            cursor: pointer;
            line-height: 1.2;
        }
        .btn-primary { background: #7c3aed; color: #fff; }
        .btn-primary:hover { background: #6d28d9; }
        .btn-green { background: #15803d; color: #fff; }
        .btn-green:hover { background: #166534; }
        .btn-gray { background: #475569; color: #fff; }
        .btn-gray:hover { background: #334155; }
        .btn-blue { background: #1d4ed8; color: #fff; }
        .btn-blue:hover { background: #1e40af; }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 10px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            font-size: 12px;
        }
        .settings-grid label {
            display: block;
            font-weight: bold;
            color: #1e293b;
            margin-bottom: 4px;
        }
        .settings-grid input[type="text"],
        .settings-grid select {
            width: 100%;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            font-size: 12px;
            font-family: Arial, sans-serif;
            background: #fff;
        }
        .notice-box {
            max-width: 960px;
            margin: 0 auto 14px auto;
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-family: Arial, sans-serif;
        }
        .error-box {
            max-width: 960px;
            margin: 0 auto 14px auto;
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-family: Arial, sans-serif;
        }

        .sheet {
            width: 210mm;
            margin: 0 auto 28px auto;
            background: #ffffff;
            padding: 12mm 13mm 14mm 13mm;
            box-shadow: 0 3px 16px rgba(15, 23, 42, 0.15);
            position: relative;
            overflow: hidden;
        }
        .watermark {
            position: absolute;
            top: 42%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-28deg);
            font-size: 118pt;
            font-weight: bold;
            letter-spacing: 8px;
            color: #f1f1f1;
            z-index: 0;
            pointer-events: none;
            user-select: none;
            white-space: nowrap;
        }
        .sheet-body {
            position: relative;
            z-index: 1;
        }

        .top-bar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        .top-bar td { vertical-align: middle; padding: 0; }
        .salinan-stamp {
            display: inline-block;
            border: 1.6px solid #000;
            padding: 2px 18px;
            font-weight: bold;
            font-size: 13pt;
            letter-spacing: 1px;
            background-color: transparent;
        }

        .kop {
            width: 100%;
            border-collapse: collapse;
        }
        .kop td { vertical-align: middle; padding: 0; }
        .kop-logo { width: 88px; text-align: center; }
        .kop-logo img { width: 70px; height: auto; display: block; margin: 0 auto; }
        .kop-text { text-align: center; padding: 0 8px !important; }
        .kop-line1 { font-size: 11pt; text-transform: uppercase; }
        .kop-line2 { font-size: 11pt; text-transform: uppercase; }
        .kop-name { font-size: 16pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
        .kop-alamat { font-size: 9.5pt; }
        .kop-garis {
            border-top: 3px solid #000;
            border-bottom: 1px solid #000;
            height: 2px;
            margin: 6px 0 10px 0;
        }

        .judul {
            text-align: center;
            margin: 4px 0 10px 0;
        }
        .judul h1 {
            margin: 0;
            font-size: 15pt;
            font-weight: bold;
            text-decoration: underline;
            letter-spacing: 0.6px;
        }
        .judul p {
            margin: 3px 0 0 0;
            font-size: 10pt;
        }

        table.identitas, table.daftar {
            width: 100%;
            border-collapse: collapse;
        }
        table.identitas td {
            border: 1px solid #333;
            padding: 4px 7px;
            vertical-align: top;
            font-size: 10pt;
        }
        table.identitas td.lbl {
            width: 24%;
            font-weight: bold;
        }
        table.identitas td.sep {
            width: 3%;
            text-align: center;
        }

        .section-title {
            font-weight: bold;
            font-size: 11pt;
            margin: 12px 0 5px 0;
        }

        table.daftar th {
            border: 1px solid #222;
            background-color: #f4f4f4 !important;
            padding: 4px 5px;
            font-size: 9.5pt;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        table.daftar td {
            border: 1px solid #222;
            padding: 3px 5px;
            font-size: 9.5pt;
            vertical-align: middle;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        table.daftar thead { display: table-header-group; }
        table.daftar tr { break-inside: avoid; page-break-inside: avoid; }
        .paraf-cell {
            text-align: center;
            height: 11mm;
        }
        .paraf-cell img {
            background-color: transparent !important;
            display: inline-block;
        }

        .ttd-img {
            background-color: transparent !important;
            display: inline-block;
        }

        .statement {
            margin: 11px 0 8px 0;
            font-size: 10pt;
            text-align: justify;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .sign-wrap {
            break-inside: avoid;
            page-break-inside: avoid;
            margin-top: 6px;
        }
        .place-date {
            text-align: right;
            font-size: 10pt;
            margin-bottom: 4px;
        }
        table.sign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.sign-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0 4px;
            font-size: 10pt;
        }
        .sign-role { min-height: 12mm; }
        .sign-img-box {
            height: 25mm;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: transparent;
        }
        .sign-name { font-weight: bold; }

        .sheet-footer {
            margin-top: 14px;
            padding-top: 4px;
            border-top: 1px dashed #999;
            font-size: 8.5pt;
            color: #444;
            display: flex;
            justify-content: space-between;
        }

        @page {
            size: A4 portrait;
            margin: 10mm 11mm 12mm 11mm;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
            }
            .watermark {
                position: fixed;
                top: 38%;
                left: 50%;
                color: #f0f0f0 !important;
            }
        }
    </style>
</head>
<body>

<div class="no-print">
    <div class="toolbar">
        <div class="toolbar-head">
            <div>
                <h2>Rekam Medis Salinan</h2>
                <p class="sub">
                    RSUD Malangbong &middot; Tanda tangan diambil acak dari 1.800 file tanda tangan pada link Google Drive ttd (18 orang &times; 100 variasi).
                    Pilih sumber tanda tangan di bawah bila ingin tanda tangan khusus orang tertentu.
                </p>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:7px;">
                <a class="btn btn-gray" href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>">Kembali ke TM</a>
                <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
                <a class="btn btn-green" href="<?= htmlspecialchars($rerollUrl, ENT_QUOTES, 'UTF-8') ?>">Acak Ulang Tanda Tangan</a>
                <?php if ($noregistrasi !== '' || $norecPd !== ''): ?>
                    <a class="btn btn-blue" href="<?= htmlspecialchars($port8002RekamMedisUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" title="Buka PDF Rekam Medis lengkap dari service port 8002">Rekam Medis Lengkap (8002)</a>
                <?php endif; ?>
            </div>
        </div>

        <form method="get" action="rekam_medis_salinan.php">
            <input type="hidden" name="form" value="1">
            <input type="hidden" name="norec_pd" value="<?= htmlspecialchars($norecPd, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="noregistrasi" value="<?= htmlspecialchars($noregistrasi, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="kdprofile" value="<?= (int) $kdProfile ?>">
            <?php if ($token !== ''): ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>

            <div class="settings-grid">
                <div>
                    <label for="tujuan">Tujuan Salinan</label>
                    <input type="text" id="tujuan" name="tujuan" maxlength="150" value="<?= htmlspecialchars($tujuan, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="nama_petugas">Nama Petugas (bawah ttd kiri, opsional)</label>
                    <input type="text" id="nama_petugas" name="nama_petugas" maxlength="80" placeholder="Kosongkan = Petugas Rekam Medis" value="<?= htmlspecialchars($namaPetugasInput, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="nama_dokter">Nama Dokter (bawah ttd kanan, opsional)</label>
                    <input type="text" id="nama_dokter" name="nama_dokter" maxlength="80" placeholder="<?= htmlspecialchars($suggestedDoctor !== '' ? $suggestedDoctor : 'Otomatis dari EMR') ?>" value="<?= htmlspecialchars($namaDokterInput, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="ttd_petugas">Sumber ttd Petugas Rekam Medis</label>
                    <select id="ttd_petugas" name="ttd_petugas"><?= $selectOptionsHtml($modePetugas) ?></select>
                </div>
                <div>
                    <label for="ttd_dokter">Sumber ttd Dokter Penanggung Jawab</label>
                    <select id="ttd_dokter" name="ttd_dokter"><?= $selectOptionsHtml($modeDokter) ?></select>
                </div>
                <div>
                    <label for="ttd_paraf">Sumber paraf tiap baris daftar dokumen</label>
                    <select id="ttd_paraf" name="ttd_paraf"><?= $selectOptionsHtml($modeParaf) ?></select>
                </div>
                <div style="display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;">
                    <label style="font-weight:normal;margin:0;display:flex;align-items:center;gap:6px;">
                        <input type="checkbox" name="paraf" value="1" <?= $showParaf ? 'checked' : '' ?>> Tampilkan paraf ttd per baris dokumen
                    </label>
                    <button type="submit" class="btn btn-gray">Terapkan</button>
                </div>
            </div>
        </form>
    </div>

    <?php if ($dbError !== ''): ?>
        <div class="error-box"><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php elseif ($patient === null): ?>
        <div class="notice-box">
            Data pendaftaran pasien tidak ditemukan untuk parameter
            <code>norec_pd=<?= htmlspecialchars($norecPd, ENT_QUOTES, 'UTF-8') ?></code>,
            <code>noregistrasi=<?= htmlspecialchars($noregistrasi, ENT_QUOTES, 'UTF-8') ?></code>.
            Lembar di bawah tetap dapat dicetak bila perlu diisi manual.
        </div>
    <?php endif; ?>
</div>

<div class="sheet">
    <div class="watermark">SALINAN</div>
    <div class="sheet-body">
        <table class="top-bar">
            <tr>
                <td style="width:50%;text-align:left;">
                    <span class="salinan-stamp">SALINAN</span>
                </td>
                <td style="width:50%;text-align:right;font-size:10pt;font-weight:bold;">
                    Formulir Salinan Rekam Medis
                </td>
            </tr>
        </table>

        <table class="kop">
            <tr>
                <td class="kop-logo">
                    <img src="logo-rs.png" alt="Logo RSUD Malangbong">
                </td>
                <td class="kop-text">
                    <div class="kop-line1"><?= htmlspecialchars($reportLine1, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="kop-name"><?= htmlspecialchars($namaRsTampil, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="kop-alamat">
                        <?= htmlspecialchars($alamatKop, ENT_QUOTES, 'UTF-8') ?>
                        <?php if (!empty($profile['fixedphone'])): ?>
                            &middot; Telp. <?= htmlspecialchars((string) $profile['fixedphone'], ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </div>
                </td>
                <td style="width:118px;text-align:right;vertical-align:top;">
                    <table class="kop" style="width:118px;margin-left:auto;">
                        <tr>
                            <td style="text-align:right;font-size:8.5pt;line-height:1.25;">
                                <b>No. RM</b><br>
                                <span style="font-size:12pt;font-weight:bold;"><?= htmlspecialchars((string) ($patient['nocm'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
        <div class="kop-garis"></div>

        <div class="judul">
            <h1>REKAM MEDIS SALINAN</h1>
            <p>Lembar Pengesahan dan Daftar Dokumen Salinan Rekam Medis Pasien</p>
        </div>

        <table class="identitas">
            <tr>
                <td class="lbl">Nama Lengkap Pasien</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars((string) ($patient['namapasien'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="lbl" style="width:20%;">No. Registrasi</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars((string) ($patient['noregistrasi'] ?? ($noregistrasi !== '' ? $noregistrasi : '-')), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="lbl">No. Rekam Medis (RM)</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars((string) ($patient['nocm'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="lbl">Tanggal Masuk</td>
                <td class="sep">:</td>
                <td><?= tmSalinanFormatTanggalIndo($patient['tgl_masuk'] ?? '') ?></td>
            </tr>
            <tr>
                <td class="lbl">NIK</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars(trim((string) ($patient['nik'] ?? '')) !== '' ? (string) $patient['nik'] : '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td class="lbl">Tanggal Pulang</td>
                <td class="sep">:</td>
                <td><?= tmSalinanFormatTanggalIndo($patient['tglpulang'] ?? '') ?></td>
            </tr>
            <tr>
                <td class="lbl">Jenis Kelamin / Umur</td>
                <td class="sep">:</td>
                <td>
                    <?= htmlspecialchars((string) ($patient['jeniskelamin'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                    &middot;
                    <?= htmlspecialchars(tmSalinanUmurSingkat($patient['tgllahir'] ?? null, $patient['tglpulang'] ?? ($patient['tgl_masuk'] ?? null)), ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td class="lbl">Ruangan Terakhir</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars((string) ($patient['ruangan_akhir'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="lbl">Penjamin / Cara Bayar</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars((string) ($patient['penjamin'] ?? 'UMUM'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="lbl">No. SEP</td>
                <td class="sep">:</td>
                <td><?= htmlspecialchars(trim((string) ($patient['nosep'] ?? '')) !== '' ? (string) $patient['nosep'] : '-', ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="lbl">Tujuan Salinan</td>
                <td class="sep">:</td>
                <td colspan="4"><?= htmlspecialchars($tujuan !== '' ? $tujuan : '-', ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </table>

        <div class="section-title">Daftar Dokumen Rekam Medis yang Termasuk dalam Salinan Ini</div>
        <table class="daftar">
            <thead>
                <tr>
                    <th style="width:7%;">No.</th>
                    <th style="width:31%;">Jenis Dokumen Rekam Medis</th>
                    <th style="width:17%;">Ruangan</th>
                    <th style="width:16%;">Tanggal Dokumen</th>
                    <th style="width:15%;">Dibuat Oleh</th>
                    <th style="width:14%;">Paraf / Tanda Tangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center;padding:10px;">
                            Tidak ditemukan entri EMR tersimpan pada pendaftaran ini di database.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $idx => $docItem): ?>
                        <tr>
                            <td style="text-align:center;"><?= $idx + 1 ?></td>
                            <td><?= htmlspecialchars((string) ($docItem['nama_dokumen'] ?? 'Dokumen Rekam Medis'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($docItem['ruangan'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= tmSalinanFormatTanggalSingkat($docItem['tanggal'] ?? '', true) ?></td>
                            <td><?= htmlspecialchars((string) ($docItem['author'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="paraf-cell">
                                <?php $sigRow = isset($parafPerBaris[$idx]) ? $parafPerBaris[$idx] : null; ?>
                                <?php if (is_array($sigRow)): ?>
                                    <img class="paraf-img" src="<?= htmlspecialchars($sigRow['src'], ENT_QUOTES, 'UTF-8') ?>"
                                         alt="Tanda tangan"
                                         style="width:<?= $sigRow['width_mm'] ?>mm;height:<?= $sigRow['height_mm'] ?>mm;transform:rotate(<?= (int) $sigRow['rotation'] ?>deg);">
                                <?php else: ?>
                                    <span style="color:#aaa;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="statement">
            Salinan rekam medis ini dibuat dari berkas rekam medis yang tersimpan pada Sistem Informasi Manajemen Rumah Sakit
            <?php if ($patient !== null): ?>
                atas nama <b><?= htmlspecialchars((string) $patient['namapasien'], ENT_QUOTES, 'UTF-8') ?></b>
                dengan No. RM <b><?= htmlspecialchars((string) $patient['nocm'], ENT_QUOTES, 'UTF-8') ?></b>
            <?php endif; ?>
            dan dinyatakan sesuai dengan dokumen yang tercantum dalam daftar di atas. Salinan ini diberikan hanya untuk tujuan yang tercantum
            di atas dan tidak boleh diperbanyak atau diubah tanpa izin sesuai ketentuan peraturan perundang-undangan yang berlaku.
        </div>

        <div class="sign-wrap">
            <div class="place-date">Malangbong, <?= tmSalinanFormatTanggalIndo(date('Y-m-d')) ?></div>
            <table class="sign-table">
                <tr>
                    <td>
                        <div class="sign-role">
                            Menyerahkan,<br>
                            <b>Petugas Rekam Medis</b>
                        </div>
                        <div class="sign-img-box">
                            <?php if (is_array($sigPetugas)): ?>
                                <img class="ttd-img" src="<?= htmlspecialchars($sigPetugas['src'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="Tanda tangan Petugas Rekam Medis"
                                     style="width:<?= $sigPetugas['width_mm'] ?>mm;height:<?= $sigPetugas['height_mm'] ?>mm;transform:rotate(<?= (int) $sigPetugas['rotation'] ?>deg);">
                            <?php else: ?>
                                <span>&nbsp;</span>
                            <?php endif; ?>
                        </div>
                        <div class="sign-name">( <?= htmlspecialchars($labelPetugasTampil, ENT_QUOTES, 'UTF-8') ?> )</div>
                        <?php if (is_array($sigPetugas)): ?>
                            <div class="no-print" style="font-size:9px;color:#64748b;margin-top:3px;">Variasi acak: <?= htmlspecialchars($sigPetugas['filename'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="sign-role">
                            Mengetahui,<br>
                            <b>Dokter Penanggung Jawab</b>
                        </div>
                        <div class="sign-img-box">
                            <?php if (is_array($sigDokter)): ?>
                                <img class="ttd-img" src="<?= htmlspecialchars($sigDokter['src'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="Tanda tangan Dokter Penanggung Jawab"
                                     style="width:<?= $sigDokter['width_mm'] ?>mm;height:<?= $sigDokter['height_mm'] ?>mm;transform:rotate(<?= (int) $sigDokter['rotation'] ?>deg);">
                            <?php else: ?>
                                <span>&nbsp;</span>
                            <?php endif; ?>
                        </div>
                        <div class="sign-name">( <?= htmlspecialchars($labelDokterTampil, ENT_QUOTES, 'UTF-8') ?> )</div>
                        <?php if (is_array($sigDokter)): ?>
                            <div class="no-print" style="font-size:9px;color:#64748b;margin-top:3px;">Variasi acak: <?= htmlspecialchars($sigDokter['filename'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="sign-role">
                            Penerima Salinan,<br>
                            <b>Pasien / Keluarga</b>
                        </div>
                        <div class="sign-img-box">
                            <!-- Dibiarkan kosong agar pasien/keluarga menandatangani sendiri saat menerima salinan. -->
                        </div>
                        <div class="sign-name">( __________________________ )</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="sheet-footer">
            <span>Rekam Medis Salinan &middot; <?= htmlspecialchars((string) ($profile['namalengkap'] ?? 'RSUD Malangbong'), ENT_QUOTES, 'UTF-8') ?></span>
            <span>No. RM: <?= htmlspecialchars((string) ($patient['nocm'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>
</div>

<?php if ($autoPrint): ?>
<script>
window.addEventListener('load', function () {
    window.setTimeout(function () {
        window.print();
    }, 400);
});
</script>
<?php endif; ?>

</body>
</html>
