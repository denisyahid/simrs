<?php
/**
 * Helpers untuk halaman "Rekam Medis Salinan" (tm/rekam_medis_salinan.php).
 *
 * Tanda tangan yang dipasang pada halaman ini diambil secara acak dari 1.800 PNG
 * tanda tangan transparan (18 orang x 100 variasi masing-masing) yang berasal dari
 * file Google Drive "tanda tangan asli.zip" milik pengguna dan disimpan lokal di
 * tm/ttd/<folder>/<nama_file>.png sehingga halaman dapat dicetak tanpa internet.
 *
 * File ini hanya mendefinisikan fungsi dan aman di-require di unit test.
 */

/** Metadata 18 folder tanda tangan (10 dokter, 8 petugas) dari ZIP tanda tangan asli. */
function tmSalinanTtdGroups()
{
    return array(
        '01_dr_Dicky_Radiologi' => array('folder' => '01_dr_Dicky_Radiologi', 'label' => 'dr. Dicky (Radiologi)', 'group' => 'dokter', 'tokens' => array('dicky')),
        '02_dr_Richard_Laboratorium' => array('folder' => '02_dr_Richard_Laboratorium', 'label' => 'dr. Richard (Laboratorium)', 'group' => 'dokter', 'tokens' => array('richard')),
        '03_dr_Yayu' => array('folder' => '03_dr_Yayu', 'label' => 'dr. Yayu', 'group' => 'dokter', 'tokens' => array('yayu')),
        '04_dr_Deden' => array('folder' => '04_dr_Deden', 'label' => 'dr. Deden', 'group' => 'dokter', 'tokens' => array('deden')),
        '05_dr_Sandi' => array('folder' => '05_dr_Sandi', 'label' => 'dr. Sandi', 'group' => 'dokter', 'tokens' => array('sandi')),
        '06_dr_Asih' => array('folder' => '06_dr_Asih', 'label' => 'dr. Asih', 'group' => 'dokter', 'tokens' => array('asih')),
        '07_dr_Ferry' => array('folder' => '07_dr_Ferry', 'label' => 'dr. Ferry', 'group' => 'dokter', 'tokens' => array('ferry')),
        '08_dr_Hendi' => array('folder' => '08_dr_Hendi', 'label' => 'dr. Hendi', 'group' => 'dokter', 'tokens' => array('hendi')),
        '09_dr_Neng' => array('folder' => '09_dr_Neng', 'label' => 'dr. Neng', 'group' => 'dokter', 'tokens' => array('neng')),
        '10_dr_Kevin' => array('folder' => '10_dr_Kevin', 'label' => 'dr. Kevin', 'group' => 'dokter', 'tokens' => array('kevin')),
        '11_Nailah' => array('folder' => '11_Nailah', 'label' => 'Nailah', 'group' => 'petugas', 'tokens' => array('nailah')),
        '12_Reja' => array('folder' => '12_Reja', 'label' => 'Reja', 'group' => 'petugas', 'tokens' => array('reja')),
        '13_Sylvana' => array('folder' => '13_Sylvana', 'label' => 'Sylvana', 'group' => 'petugas', 'tokens' => array('sylvana')),
        '14_Nanda' => array('folder' => '14_Nanda', 'label' => 'Nanda', 'group' => 'petugas', 'tokens' => array('nanda')),
        '15_Atep' => array('folder' => '15_Atep', 'label' => 'Atep', 'group' => 'petugas', 'tokens' => array('atep')),
        '16_Rizki' => array('folder' => '16_Rizki', 'label' => 'Rizki', 'group' => 'petugas', 'tokens' => array('rizki')),
        '17_Pandi' => array('folder' => '17_Pandi', 'label' => 'Pandi', 'group' => 'petugas', 'tokens' => array('pandi')),
        '18_Panji' => array('folder' => '18_Panji', 'label' => 'Panji', 'group' => 'petugas', 'tokens' => array('panji')),
    );
}

/** Mode sumber tanda tangan khusus untuk dropdown (selain 18 folder orang). */
function tmSalinanTtdModeOptions()
{
    return array(
        'match_dokter' => 'Otomatis: ttd sesuai nama dokter (variasi acak)',
        'author' => 'Otomatis: cocokkan nama pembuat dokumen',
        'random_all' => 'Acak bebas dari semua 1.800 ttd di link',
        'random_dokter' => 'Acak dari ttd dokter di link',
        'random_petugas' => 'Acak dari ttd petugas di link',
    );
}

/** Validasi mode sumber tanda tangan terhadap daftar yang diizinkan (cegah traversal path). */
function tmSalinanNormalizeSourceMode($value, $default = 'random_all')
{
    $candidate = is_scalar($value) ? trim((string) $value) : '';
    if ($candidate !== '') {
        $groups = tmSalinanTtdGroups();
        if (isset($groups[$candidate]) || isset(tmSalinanTtdModeOptions()[$candidate])) {
            return $candidate;
        }
    }
    $fallback = is_scalar($default) ? trim((string) $default) : 'random_all';
    if (isset(tmSalinanTtdGroups()[$fallback]) || isset(tmSalinanTtdModeOptions()[$fallback])) {
        return $fallback;
    }
    return 'random_all';
}

/** Pecah nama menjadi token alfanumerik huruf kecil (mis. "dr. Deden, M.Kes" -> ['dr','deden','m','kes']). */
function tmSalinanNameTokens($name)
{
    if (!is_string($name) && !is_numeric($name)) {
        return array();
    }
    $raw = trim((string) $name);
    if ($raw === '') {
        return array();
    }
    $lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
    $tokens = preg_split('/[^\p{L}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($tokens)) {
        // Cadangan untuk teks yang bukan UTF-8 valid.
        $ascii = strtolower(preg_replace('/[^a-zA-Z0-9]+/', ' ', $raw));
        $tokens = preg_split('/\s+/', trim($ascii), -1, PREG_SPLIT_NO_EMPTY);
    }
    return is_array($tokens) ? $tokens : array();
}

/**
 * Temukan slug folder tanda tangan milik seseorang berdasarkan token nama.
 * Hanya mencocokkan token kata utuh agar "Ananda" tidak terbaca sebagai "Nanda".
 */
function tmSalinanMatchTtdFolder($personName, $preferredGroup = '')
{
    $tokens = tmSalinanNameTokens($personName);
    if (empty($tokens)) {
        return '';
    }
    $groups = tmSalinanTtdGroups();
    if ($preferredGroup === 'dokter' || $preferredGroup === 'petugas') {
        foreach ($groups as $slug => $info) {
            if ($info['group'] !== $preferredGroup) {
                continue;
            }
            foreach ($info['tokens'] as $token) {
                if (in_array($token, $tokens, true)) {
                    return $slug;
                }
            }
        }
        return '';
    }
    foreach ($groups as $slug => $info) {
        foreach ($info['tokens'] as $token) {
            if (in_array($token, $tokens, true)) {
                return $slug;
            }
        }
    }
    return '';
}

/** Daftar file PNG di dalam satu folder ttd (hasil di-cache di memori request). */
function tmSalinanListSignatureFiles($folderSlug, $ttdDir = null)
{
    static $cache = array();
    $groups = tmSalinanTtdGroups();
    if (!isset($groups[$folderSlug])) {
        return array();
    }
    if ($ttdDir === null) {
        $ttdDir = __DIR__ . DIRECTORY_SEPARATOR . 'ttd';
    }
    $ttdDir = rtrim((string) $ttdDir, DIRECTORY_SEPARATOR);
    $cacheKey = $ttdDir . '|' . $folderSlug;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $pattern = $ttdDir . DIRECTORY_SEPARATOR . $folderSlug . DIRECTORY_SEPARATOR . '*.png';
    $files = glob($pattern);
    if (!is_array($files)) {
        $cache[$cacheKey] = array();
        return array();
    }
    $names = array();
    foreach ($files as $fullPath) {
        if (is_file($fullPath)) {
            $names[] = basename($fullPath);
        }
    }
    sort($names, SORT_STRING);
    $cache[$cacheKey] = $names;
    return $names;
}

/** Ukuran lebar & tinggi PNG (px) untuk menjaga proporsi tanda tangan saat dipasang. */
function tmSalinanSignaturePixelSize($fullPath)
{
    static $cache = array();
    if (isset($cache[$fullPath])) {
        return $cache[$fullPath];
    }
    $size = array(220, 220);
    if (is_file($fullPath) && is_readable($fullPath)) {
        $info = @getimagesize($fullPath);
        if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
            $size = array((int) $info[0], (int) $info[1]);
        }
    }
    $cache[$fullPath] = $size;
    return $size;
}

/**
 * Pilih SATU gambar tanda tangan secara acak sesuai mode sumber, dari kumpulan ttd di link.
 * Setiap pemanggilan menghasilkan pilihan acak sendiri (masing-masing dari file ttd di link).
 *
 * @return array|null ['src', 'folder', 'label', 'filename', 'width_mm', 'height_mm', 'rotation'] atau null bila file tidak ditemukan.
 */
function tmSalinanPickSignature($sourceMode, $authorName = '', $maxWidthMm = 42, $maxHeightMm = 22, $ttdDir = null, $rotationLimit = 10)
{
    $mode = tmSalinanNormalizeSourceMode($sourceMode, 'random_all');
    $groups = tmSalinanTtdGroups();
    if ($ttdDir === null) {
        $ttdDir = __DIR__ . DIRECTORY_SEPARATOR . 'ttd';
    }
    $ttdDir = rtrim((string) $ttdDir, DIRECTORY_SEPARATOR);

    $candidates = array(); // daftar ['folder' => slug, 'filename' => nama.png]

    if (isset($groups[$mode])) {
        foreach (tmSalinanListSignatureFiles($mode, $ttdDir) as $file) {
            $candidates[] = array('folder' => $mode, 'filename' => $file);
        }
    } elseif ($mode === 'author' || $mode === 'match_dokter') {
        $preferredGroup = ($mode === 'match_dokter') ? 'dokter' : '';
        $matched = tmSalinanMatchTtdFolder($authorName, $preferredGroup);
        if ($matched !== '') {
            foreach (tmSalinanListSignatureFiles($matched, $ttdDir) as $file) {
                $candidates[] = array('folder' => $matched, 'filename' => $file);
            }
        } else {
            // Nama tidak cocok dengan 18 folder -> ambil acak dari kelompok yang relevan.
            $fallbackGroup = ($mode === 'match_dokter') ? 'dokter' : 'petugas';
            foreach ($groups as $slug => $info) {
                if ($info['group'] !== $fallbackGroup) {
                    continue;
                }
                foreach (tmSalinanListSignatureFiles($slug, $ttdDir) as $file) {
                    $candidates[] = array('folder' => $slug, 'filename' => $file);
                }
            }
        }
    } elseif ($mode === 'random_dokter' || $mode === 'random_petugas') {
        $wanted = ($mode === 'random_dokter') ? 'dokter' : 'petugas';
        foreach ($groups as $slug => $info) {
            if ($info['group'] !== $wanted) {
                continue;
            }
            foreach (tmSalinanListSignatureFiles($slug, $ttdDir) as $file) {
                $candidates[] = array('folder' => $slug, 'filename' => $file);
            }
        }
    } else { // random_all: acak bebas dari seluruh 1.800 PNG di link.
        foreach ($groups as $slug => $info) {
            foreach (tmSalinanListSignatureFiles($slug, $ttdDir) as $file) {
                $candidates[] = array('folder' => $slug, 'filename' => $file);
            }
        }
    }

    if (empty($candidates)) {
        return null;
    }

    $chosen = $candidates[random_int(0, count($candidates) - 1)];
    $slug = $chosen['folder'];
    $filename = $chosen['filename'];
    $fullPath = $ttdDir . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . $filename;
    list($pxW, $pxH) = tmSalinanSignaturePixelSize($fullPath);
    $ratio = $pxW > 0 && $pxH > 0 ? ($pxW / $pxH) : 1.0;

    $maxWidthMm = (float) $maxWidthMm;
    $maxHeightMm = (float) $maxHeightMm;
    $wMm = $maxWidthMm;
    $hMm = $wMm / $ratio;
    if ($hMm > $maxHeightMm) {
        $hMm = $maxHeightMm;
        $wMm = $hMm * $ratio;
    }

    $limit = max(0, min(25, (int) $rotationLimit));
    $rotation = $limit > 0 ? random_int(-$limit, $limit) : 0;
    $label = isset($groups[$slug]) ? $groups[$slug]['label'] : $slug;

    return array(
        'src' => 'ttd/' . rawurlencode($slug) . '/' . rawurlencode($filename),
        'folder' => $slug,
        'label' => $label,
        'filename' => $filename,
        'width_mm' => round($wMm, 2),
        'height_mm' => round($hMm, 2),
        'rotation' => $rotation,
    );
}

/** Label tanggal Indonesia yang rapi tanpa bergantung pada locale server. */
function tmSalinanBulanIndo()
{
    return array(
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    );
}

function tmSalinanFormatTanggalIndo($dateValue, $withTime = false)
{
    $raw = trim((string) ($dateValue ?? ''));
    if ($raw === '' || $raw === '-') {
        return '-';
    }
    $ts = strtotime($raw);
    if ($ts === false || $ts <= 0) {
        return htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
    }
    $months = tmSalinanBulanIndo();
    $day = (int) date('j', $ts);
    $month = $months[(int) date('n', $ts)];
    $year = (int) date('Y', $ts);
    $result = $day . ' ' . $month . ' ' . $year;
    if ($withTime) {
        $result .= ' ' . date('H:i', $ts);
    }
    return $result;
}

function tmSalinanFormatTanggalSingkat($dateValue, $withTime = true)
{
    $raw = trim((string) ($dateValue ?? ''));
    if ($raw === '' || $raw === '-') {
        return '-';
    }
    $ts = strtotime($raw);
    if ($ts === false || $ts <= 0) {
        return htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
    }
    return date('d/m/Y', $ts) . ($withTime ? ' ' . date('H:i', $ts) : '');
}

function tmSalinanUmurSingkat($tgllahir, $refDate = null)
{
    $tsLahir = strtotime(trim((string) ($tgllahir ?? '')));
    if ($tsLahir === false || $tsLahir <= 0) {
        return '-';
    }
    $tsRef = $refDate ? strtotime((string) $refDate) : time();
    if ($tsRef === false || $tsRef < $tsLahir) {
        $tsRef = time();
    }
    $lamaDetik = $tsRef - $tsLahir;
    $tahun = (int) floor($lamaDetik / (365.25 * 86400));
    return $tahun . ' tahun';
}

/** Nama jenis dokumen yang ramah dibaca (kemiripan dengan normalizeEmrItem di tm). */
function tmSalinanHumanizeDocumentName($jenisemr, $caption = '', $collection = '')
{
    $known = array(
        'SuratPermintaanDirawat' => 'Surat Permintaan Dirawat (SPRI)',
        'resumeMedis' => 'Resume Medis',
        'ResumeMedis' => 'Resume Medis',
        'ResumeMedisRawatJalan' => 'Resume Medis Rawat Jalan',
        'CPPT' => 'Catatan Perkembangan Pasien Terintegrasi (CPPT)',
        'AsesmenMedisRawatInap' => 'Asesmen Medis Rawat Inap',
        'asesmen_medis' => 'Asesmen Medis',
        'RujukanPasien' => 'Surat Rujukan Pasien',
        'TriagePasienIGD' => 'Triase Pasien IGD',
        'AsesmenAwalMedisGawatDarurat' => 'Asesmen Awal Medis Gawat Darurat',
        'AsesmenAwalKeperawatanGawatDarurat' => 'Asesmen Awal Keperawatan Gawat Darurat',
        'laporanOperasi' => 'Laporan Operasi',
        'LaporanOperasi' => 'Laporan Operasi',
    );
    foreach (array((string) $jenisemr, (string) $collection, (string) $caption) as $key) {
        if ($key !== '' && isset($known[$key])) {
            return $known[$key];
        }
    }
    $base = trim((string) ($caption !== '' ? $caption : ($jenisemr !== '' ? $jenisemr : $collection)));
    if ($base === '') {
        return 'Dokumen Rekam Medis';
    }
    if (preg_match('/[a-z] [a-z]/', $base)) {
        return ucfirst($base);
    }
    $spaced = str_replace(array('_', '-'), ' ', $base);
    $spaced = preg_replace('/([a-z])([A-Z])/', '$1 $2', $spaced);
    $spaced = preg_replace('/\s+/', ' ', trim($spaced));
    return ucwords(strtolower($spaced));
}

/**
 * Ambil identitas pasien dari Postgres dengan join kolom yang sama dengan tm/index.php.
 * Mengembalikan array baris pasien atau null bila tidak ditemukan.
 */
function tmSalinanFetchPatient(PDO $pdo, $norecPd, $noregistrasi, $kdProfile = 1)
{
    $norecPd = trim((string) $norecPd);
    $noregistrasi = trim((string) $noregistrasi);
    if ($norecPd === '' && $noregistrasi === '') {
        return null;
    }

    $sql = "
        SELECT
            pd.norec AS norec_pd,
            pd.noregistrasi,
            pd.tglregistrasi AS tgl_masuk,
            pd.tglpulang,
            ps.namapasien,
            ps.nocm,
            ps.noidentitas AS nik,
            ps.tgllahir,
            jk.jeniskelamin,
            ru.namaruangan AS ruangan_akhir,
            COALESCE(rk.namarekanan, 'UMUM') AS penjamin,
            (
                SELECT pa.nosep FROM pemakaianasuransi_t pa
                WHERE pa.noregistrasifk = pd.norec AND pa.statusenabled::text IN ('1','t','true')
                  AND NULLIF(BTRIM(pa.nosep), '') IS NOT NULL
                ORDER BY pa.tglsep DESC NULLS LAST
                LIMIT 1
            ) AS nosep,
            CASE WHEN EXISTS (
                SELECT 1 FROM strukorder_t so WHERE so.noregistrasifk = pd.norec
                  AND so.keteranganorder = 'Order Laboratorium' AND so.statusenabled::text IN ('1','t','true')
            ) THEN 1 ELSE 0 END AS has_laboratorium,
            CASE WHEN EXISTS (
                SELECT 1 FROM strukorder_t so WHERE so.noregistrasifk = pd.norec
                  AND so.keteranganorder = 'Order Radiologi' AND so.statusenabled::text IN ('1','t','true')
            ) THEN 1 ELSE 0 END AS has_radiologi
        FROM pasiendaftar_t pd
        JOIN pasien_m ps ON ps.id = pd.nocmfk
        LEFT JOIN jeniskelamin_m jk ON jk.id = ps.objectjeniskelaminfk
        LEFT JOIN ruangan_m ru ON ru.id = pd.objectruanganlastfk
        LEFT JOIN rekanan_m rk ON rk.id = pd.objectrekananfk
        WHERE (pd.statusenabled IS NULL OR pd.statusenabled::text IN ('1','t','true'))
          AND (pd.kdprofile IS NULL OR pd.kdprofile = :kdprofile)
    ";
    $params = array(':kdprofile' => (int) $kdProfile);

    $whereBy = array();
    if ($norecPd !== '') {
        $whereBy[] = 'pd.norec = :norec_pd';
        $params[':norec_pd'] = $norecPd;
    }
    if ($noregistrasi !== '') {
        $whereBy[] = 'pd.noregistrasi = :noregistrasi';
        $params[':noregistrasi'] = $noregistrasi;
    }
    $sql .= ' AND (' . implode(' OR ', $whereBy) . ') ORDER BY pd.tglregistrasi DESC LIMIT 1';

    try {
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    } catch (PDOException $e) {
        // Lanjut ke query ringkas di bawah bila ada kolom tambahan yang berbeda.
    }

    // Query ringkas yang hanya memakai kolom inti pendaftaran.
    $whereSimple = array();
    $paramsSimple = array();
    if ($norecPd !== '') {
        $whereSimple[] = 'pd.norec = :norec_pd';
        $paramsSimple[':norec_pd'] = $norecPd;
    }
    if ($noregistrasi !== '') {
        $whereSimple[] = 'pd.noregistrasi = :noregistrasi';
        $paramsSimple[':noregistrasi'] = $noregistrasi;
    }
    $simpleSql = "
        SELECT pd.norec AS norec_pd, pd.noregistrasi, pd.tglregistrasi AS tgl_masuk, pd.tglpulang,
               ps.namapasien, ps.nocm, ps.tgllahir, jk.jeniskelamin,
               ru.namaruangan AS ruangan_akhir, COALESCE(rk.namarekanan, 'UMUM') AS penjamin,
               '' AS nik, '' AS nosep, 0 AS has_laboratorium, 0 AS has_radiologi
        FROM pasiendaftar_t pd
        JOIN pasien_m ps ON ps.id = pd.nocmfk
        LEFT JOIN jeniskelamin_m jk ON jk.id = ps.objectjeniskelaminfk
        LEFT JOIN ruangan_m ru ON ru.id = pd.objectruanganlastfk
        LEFT JOIN rekanan_m rk ON rk.id = pd.objectrekananfk
        WHERE (" . implode(' OR ', $whereSimple) . ")
        ORDER BY pd.tglregistrasi DESC LIMIT 1
    ";
    try {
        $stmt2 = $pdo->prepare($simpleSql);
        foreach ($paramsSimple as $key => $value) {
            $stmt2->bindValue($key, $value);
        }
        $stmt2->execute();
        $row = $stmt2->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : null;
    } catch (PDOException $e) {
        return null;
    }
}

/** Ambil profil RS dari tabel profile_m (nama dan alamat rumah sakit untuk kop surat). */
function tmSalinanFetchProfile(PDO $pdo, $kdProfile = 1)
{
    $default = array(
        'namalengkap' => 'RSUD Malangbong',
        'reportdisplay' => 'Dinas Kesehatan',
        'alamatlengkap' => 'Malangbong, Kabupaten Garut',
        'fixedphone' => '',
    );
    try {
        $stmt = $pdo->prepare('SELECT namalengkap, reportdisplay, alamatlengkap, fixedphone FROM profile_m WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', (int) $kdProfile, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            foreach ($default as $key => $fallback) {
                if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                    $default[$key] = $row[$key];
                }
            }
        }
    } catch (PDOException $e) {
        try {
            $stmt = $pdo->prepare('SELECT namalengkap FROM profile_m WHERE id = :id LIMIT 1');
            $stmt->bindValue(':id', (int) $kdProfile, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && !empty($row['namalengkap'])) {
                $default['namalengkap'] = $row['namalengkap'];
            }
        } catch (PDOException $e2) {
            // Pertahankan default RSUD Malangbong.
        }
    }
    return $default;
}

/**
 * Ambil daftar dokumen EMR pasien dari emrpasien_t (mengikuti query di tm/aja_emr_detail.php).
 * Mengembalikan daftar array terstruktur untuk tabel daftar salinan rekam medis.
 */
function tmSalinanFetchDocuments(PDO $pdo, $norecPd, $kdProfile = 1)
{
    $norecPd = trim((string) $norecPd);
    if ($norecPd === '') {
        return array();
    }

    $sql = "
        SELECT
            ep.norec AS emrpasienfk,
            ep.jenisemr,
            ep.tglemr AS last_update,
            ep.namaruangan AS ruangan,
            ep.noemr,
            COALESCE(pg.namalengkap, '-') AS author,
            e.caption AS caption_master,
            e.collection AS collection_master
        FROM emrpasien_t ep
        LEFT JOIN pegawai_m pg ON pg.id = ep.pegawaifk
        LEFT JOIN LATERAL (
            SELECT caption, collection
            FROM emr_t
            WHERE statusenabled::text IN ('1','t','true')
              AND (
                    collection = ep.jenisemr
                 OR LOWER(REPLACE(caption, ' ', '')) = LOWER(REPLACE(ep.jenisemr, ' ', ''))
                 OR url_form = ep.jenisemr
              )
            ORDER BY id
            LIMIT 1
        ) e ON true
        WHERE ep.noregistrasifk = :norec_pd
          AND (ep.statusenabled IS NULL OR ep.statusenabled::text IN ('1','t','true',''))
          AND (ep.kdprofile IS NULL OR ep.kdprofile = :kdprofile)
        ORDER BY ep.tglemr ASC NULLS LAST, ep.norec ASC
    ";
    $rows = array();
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':norec_pd', $norecPd);
        $stmt->bindValue(':kdprofile', (int) $kdProfile, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        try {
            $sql2 = "
                SELECT ep.norec AS emrpasienfk, ep.jenisemr, ep.tglemr AS last_update,
                       ep.namaruangan AS ruangan, ep.noemr,
                       COALESCE(pg.namalengkap, '-') AS author
                FROM emrpasien_t ep
                LEFT JOIN pegawai_m pg ON pg.id = ep.pegawaifk
                WHERE ep.noregistrasifk = :norec_pd
                  AND (ep.statusenabled IS NULL OR ep.statusenabled::text IN ('1','t','true',''))
                ORDER BY ep.tglemr ASC NULLS LAST, ep.norec ASC
            ";
            $stmt = $pdo->prepare($sql2);
            $stmt->bindValue(':norec_pd', $norecPd);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e2) {
            return array();
        }
    }

    $items = array();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $jenis = (string) ($row['jenisemr'] ?? '');
        $caption = (string) ($row['caption_master'] ?? '');
        $collection = (string) ($row['collection_master'] ?? $jenis);
        if (strtolower($collection) === 'vitalsign' || strtolower($jenis) === 'vitalsign') {
            continue;
        }
        $items[] = array(
            'emrpasienfk' => (string) ($row['emrpasienfk'] ?? ''),
            'jenisemr' => $collection !== '' ? $collection : $jenis,
            'nama_dokumen' => tmSalinanHumanizeDocumentName($jenis, $caption, $collection),
            'ruangan' => trim((string) ($row['ruangan'] ?? '')) !== '' ? (string) $row['ruangan'] : '-',
            'tanggal' => (string) ($row['last_update'] ?? ''),
            'author' => (string) ($row['author'] ?? '-'),
        );
    }
    return $items;
}

/** Bangun URL eksternal cetak rekam medis port 8002 (opsional, hanya di toolbar non-cetak). */
function tmSalinanPort8002Url($baseUrl, $noregistrasi, $norecPd, $userCetak, $kdProfile, $token)
{
    $params = array(
        'noregistrasi' => (string) $noregistrasi,
        'norec_pd' => (string) $norecPd,
        'user' => (string) $userCetak,
        'kdprofile' => (int) $kdProfile,
        'bangsa' => 'WNI',
    );
    if ((string) $token !== '') {
        $params['token'] = (string) $token;
    }
    return rtrim((string) $baseUrl, '/') . '/emr/cetak-all-rekam-medis?' . http_build_query($params);
}
