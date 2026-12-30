<?php

namespace App\Http\Controllers\EMR;

use App\Http\Controllers\Controller;
use App\Models\Master\Diagnosa;
use App\Models\Master\Pegawai;
use App\Models\Master\Pasien;
use App\Models\Transaksi\EmrDokumen;
use App\Models\Transaksi\EMRPasien;
use App\Models\Transaksi\EMRPasienForm;
use App\Models\Transaksi\PasienDaftar;
use App\Traits\Valet;
use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\App;
use Ramsey\Uuid\Uuid;
use App\Models\Master\Profile;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelHigh;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelLow;
use App\Http\Controllers\Bridging\BridgingBPJSCtrl;
use App\Http\Controllers\Kasir\BillingCtrl;
use App\Http\Controllers\Laboratorium\LaboratoriumCtrl;
use App\Http\Controllers\Laporan\LaporanKeteranganLahirCtrl;
use App\Http\Controllers\Radiologi\RadiologiCtrl;
use App\Http\Controllers\Report\ReportCtrl;
use App\Services\DoctorSignatureImage;
use App\Services\DoctorSignatureVariantImage;
use App\Services\RekamMedis2DemoAccess;
use App\Services\RasterizedPdf;
use App\Services\ReportImageDataUri;
use App\Services\ResumeMedisReportData;
use App\Services\SalinanStampPdf;
use Endroid\QrCode\QrCode as Png;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Webklex\PDFMerger\Facades\PDFMergerFacade as PDFMerger;


class ReportEMRCtrl extends Controller
{
    use Valet;

    /** Active only while the separate Rekam Medis 2 demo route is rendering. */
    private $useRekamMedis2DemoSignatureVariants = false;

    protected $bridgingBPJSCtrl;
    public function __construct(BridgingBPJSCtrl $bridgingBPJSCtrl)
    {
        parent::__construct($is_encrypt = true);
        $this->bridgingBPJSCtrl = $bridgingBPJSCtrl;
    }

    function dateLocalID($format, $time = false)
    { // "Asia/Tokyo"
        $day = array('Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min');
        $days = array('Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');
        $month = array('', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');
        $months = array('', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

        if (!is_a($time, 'DateTime')) {
            if (is_int($time)) {
                $time = new DateTime(date('Y-m-d H:i:s.u', $time));
            } elseif (is_string($time)) {
                try {
                    $time = new DateTime($time);
                } catch (Exception $e) {
                    $time = new DateTime();
                }
            } else {
                $time = new DateTime();
            }
        }
        $ret = '';
        for ($i = 0; $i < strlen($format); $i++) {
            switch ($format[$i]) {
                case 'D':
                    $ret .= $day[$time->format('w')];
                    break;
                case 'l':
                    $ret .= $days[$time->format('w')];
                    break;
                case 'M':
                    $ret .= $month[$time->format('n')];
                    break;
                case 'F':
                    $ret .= $months[$time->format('n')];
                    break;
                case '\\':
                    $ret .= $format[$i + 1];
                    $i++;
                    break;
                default:
                    $ret .= $time->format($format[$i]);
                    break;
            }
        }
        return $ret;
    }

    public function init(Request $r)
    {

        $res = DB::connection('mongodb')
            ->table($r['collection'])
            ->where('registrasi.norec_pd', $r['norec_pd'])
            ->where('pasien.nocmfk', $r['nocmfk'])
            ->where('profile.kdprofile', $this->kdProfile)
            ->where('statusenabled', true);
        if (isset($r['emrpasienfk']) && $r['emrpasienfk'] != '') {
            $res = $res->where('emrpasienfk', $r['emrpasienfk']);
            $res = $res->where('emrpasienfk', $r['emrpasienfk']);
        }
        $res = $res->orderByDesc('created_at');
        $res = $res->get()->toArray();
        $data = $res[0];
        $pasien = [
            "nocm" => $data['pasien']['nocm'],
            "namapasien" => $data['pasien']['namapasien'],
            "jeniskelamin" => $data['pasien']['jeniskelamin'],
            "tgllahir" => $data['pasien']['tgllahir'],
            "namaruangan" => $data['registrasi']['namaruangan'],
        ];
        $result = [
            "pasien" => $pasien,
            "datas" => $data,
        ];

        return $result;
    }

    function generateDataQR($data, $collection, $routeName = 'dokumen.qrcode', $additionalParams = [], $overrides = [], $margin = 5, $size = 100)
    {
        // Default data
        $dataQR = [
            "nocm" => isset($data['pasien']['nocm']) ? $data['pasien']['nocm'] : '',
            "namaruangan" => $data['registrasi']['namaruangan'],
            "dpjp" => $data['registrasi']['dokter'],
            "tglberkunjung" => date("Y-m-d", strtotime($data['registrasi']['tglregistrasi'])),
            "tglpulang" => date("Y-m-d", strtotime($data['registrasi']['tglpulang'])),
            "created_at" => date("Y-m-d", strtotime($data['created_at'])),
            "type" => $collection,
        ];

        // Override the default values with provided values
        $dataQR = array_merge($dataQR, $overrides);

        // Build the string for the QR code (only include values that exist)
        $stringQR = $collection . ';' . $data['_id']; // collection and id are always required

        // Add dpjp if it exists
        if (isset($dataQR['dpjp'])) {
            $stringQR .= ';' . $dataQR['dpjp'];
        }

        // Encode the string for the QR code
        $encryptQR = base64_encode($stringQR);

        // Add additional parameters to the URL (e.g., signature URL and other params)
        $urlParams = http_build_query($additionalParams);
        $dataQR['qrcode'] = route($routeName) . '?key=' . $encryptQR . '&' . $urlParams;

        // Generate QR code from the URL
        $canvasPNG = new Png($dataQR['qrcode']);
        $canvasPNG->setMargin($margin); // Set dynamic margin
        $canvasPNG->setSize($size); // Set dynamic size

        // Set error correction level
        $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);

        // Write the QR code to PNG format
        $writer = new PngWriter();
        $resultBarcode = $writer->write($canvasPNG);

        // Encode to base64 for display
        $qrcode = base64_encode($resultBarcode->getString());
        $dataQR['qrcode_base64'] = $qrcode; // Add base64 encoded QR code to the data

        return $dataQR;
    }

    public function getDiagnosaPasienICD9($nocm)
    {

        $data = DB::table('pasiendaftar_t as pd')
            ->join('pasien_m as ps', 'ps.id', '=', 'pd.nocmfk')
            ->join('antrianpasiendiperiksa_t as apd', 'apd.noregistrasifk', '=', 'pd.norec')
            ->join('ruangan_m as ru', 'ru.id', '=', 'apd.objectruanganfk')
            ->join('diagnosatindakanpasien_t as dtp', 'dtp.objectpasienfk', '=', 'apd.norec')
            ->join('detaildiagnosatindakanpasien_t as ddt', 'ddt.objectdiagnosatindakanpasienfk', '=', 'dtp.norec')
            ->join('diagnosatindakan_m as dt', 'dt.id', '=', 'ddt.objectdiagnosatindakanfk')
            ->leftjoin('pegawai_m as pg', 'pg.id', '=', 'ddt.objectpegawaifk')
            ->select(
                'pd.noregistrasi',
                'pd.tglregistrasi',
                'ru.namaruangan',
                'ddt.objectdiagnosatindakanfk',
                'dt.kddiagnosatindakan',
                'dt.namadiagnosatindakan',
                'ddt.keterangantindakan',
                'pg.namalengkap',
                DB::raw("CAST(ddt.tglinputdiagnosa as DATE)")
            )
            ->where('pd.kdprofile', $this->kdProfile)
            ->where('ps.nocm', '=', $nocm)
            ->orderby('ddt.tglinputdiagnosa', 'desc')
            ->get();

        return $data;
    }

    public function getDiagnosaPasienICD10($nocm)
    {

        $data = DB::table('pasiendaftar_t as pd')
            ->select(
                'pd.noregistrasi',
                'pd.tglregistrasi',
                'apd.objectruanganfk',
                'ru.namaruangan',
                'ddp.objectdiagnosafk',
                'dg.kddiagnosa',
                'dg.namadiagnosa',
                'ddp.objectjenisdiagnosafk',
                'jd.jenisdiagnosa',
                'ddp.tglinputdiagnosa',
                DB::raw("CAST(ddp.tglinputdiagnosa as DATE)"),
                'pg.namalengkap',
                'dp.ketdiagnosis',
                'ddp.keterangan',
                'dp.iskasusbaru',
                'dp.iskasuslama'
            )
            ->join('pasien_m as ps', 'ps.id', '=', 'pd.nocmfk')
            ->join('antrianpasiendiperiksa_t as apd', 'apd.noregistrasifk', '=', 'pd.norec')
            ->join('ruangan_m as ru', 'ru.id', '=', 'apd.objectruanganfk')
            ->join('diagnosapasien_t as dp', 'dp.noregistrasifk', '=', 'apd.norec')
            ->join('detaildiagnosapasien_t as ddp', 'ddp.objectdiagnosapasienfk', '=', 'dp.norec')
            ->join('diagnosa_m as dg', 'dg.id', '=', 'ddp.objectdiagnosafk')
            ->join('jenisdiagnosa_m as jd', 'jd.id', '=', 'ddp.objectjenisdiagnosafk')
            ->leftjoin('pegawai_m as pg', 'pg.id', '=', 'ddp.objectpegawaifk')
            ->where('pd.kdprofile', $this->kdProfile)
            ->where('ps.nocm', $nocm)
            ->orderby('ddp.tglinputdiagnosa', 'desc')
            ->get();

        return $data;
    }

    public function cetakAsesmenMedisRI(Request $request)
    {

        $data = $this->init($request);

        $pasien = $data['pasien'];
        $data = $data['datas'];
        $profile = $this->profile();
        $icd9 = $this->getDiagnosaPasienICD9($pasien['nocm']);
        $icd10 = $this->getDiagnosaPasienICD10($pasien['nocm']);

        return view('report.emr.asesmen-medis-ri', compact('profile', 'pasien', 'data', 'icd9', 'icd10'));
    }

    public function cetakAsesmenGiziAwal(Request $request)
    {

        $data = $this->init($request);

        $pasien = $data['pasien'];
        $data = $data['datas'];
        $profile = $this->profile();

        return view('report.emr.asesmen-awal-gizi', compact('profile', 'pasien', 'data'));
    }

    public function cetakAsesmenAwalKeperawatanRI(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        $tgl = explode('T', $data[' '])[0];
        $waktu = explode('T', $data['tgldanJam'])[1];
        $jam = explode('.', $waktu)[0];
        return view('report.emr.asesmen-awal-keperawatan-ri', compact('profile', 'data', 'pasien', 'tgl', 'jam'));
    }

    public function cetakTriase(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        return view('report.emr.triase', compact('profile', 'data', 'pasien'));
    }

    /**
     * Return active Resume Medis Rawat Inap (Mongo collection "resumeMedis") references
     * for the given registration numbers. Registrations without one are omitted so
     * callers (such as the TM page) can skip them. Outpatient resumes are not used.
     */
    public function lookupResumeMedisRanap(Request $request)
    {
        $kdProfile = (int) ($this->kdProfile ?: session('kdProfile'));
        if ($kdProfile <= 0) {
            return $this->respond([], 422, 'Profil pengguna tidak tersedia.');
        }

        $rawItems = $request->input('items');
        if (!is_array($rawItems)) {
            $singleNoreg = $request->input('noregistrasi');
            $rawItems = (is_scalar($singleNoreg) && trim((string) $singleNoreg) !== '')
                ? [trim((string) $singleNoreg)]
                : [];
        }
        $rawItems = array_slice($rawItems, 0, 500);

        $noregList = [];
        foreach ($rawItems as $item) {
            $noreg = '';
            if (is_array($item) && isset($item['noregistrasi']) && is_scalar($item['noregistrasi'])) {
                $noreg = trim((string) $item['noregistrasi']);
            } elseif (is_scalar($item)) {
                $noreg = trim((string) $item);
            }
            if ($noreg !== '' && strlen($noreg) <= 64) {
                $noregList[$noreg] = $noreg;
            }
        }

        $resumes = [];
        if (!empty($noregList)) {
            try {
                foreach (array_chunk(array_values($noregList), 100) as $chunk) {
                    $documents = DB::connection('mongodb')
                        ->table('resumeMedis')
                        ->where('profile.kdprofile', $kdProfile)
                        ->where('statusenabled', true)
                        ->whereNull('namatemplate')
                        ->whereIn('registrasi.noregistrasi', $chunk)
                        ->orderBy('created_at', 'desc')
                        ->get();

                    foreach ($documents as $document) {
                        $documentArray = is_object($document) ? (array) $document : (is_array($document) ? $document : []);
                        $registrasiArray = isset($documentArray['registrasi']) && is_array($documentArray['registrasi'])
                            ? $documentArray['registrasi']
                            : (isset($documentArray['registrasi']) && is_object($documentArray['registrasi']) ? (array) $documentArray['registrasi'] : []);
                        $noregValue = $registrasiArray['noregistrasi'] ?? null;
                        $noreg = is_scalar($noregValue) ? trim((string) $noregValue) : '';
                        $idValue = $documentArray['id'] ?? null;
                        $docId = is_scalar($idValue) ? trim((string) $idValue) : '';
                        if ($noreg === '' || $docId === '' || isset($resumes[$noreg])) {
                            continue;
                        }

                        $emrFkValue = $documentArray['emrpasienfk'] ?? null;
                        $resumes[$noreg] = [
                            'emrid' => $docId,
                            'emrpasienfk' => is_scalar($emrFkValue) ? (string) $emrFkValue : '',
                        ];
                    }
                }
            } catch (\Throwable $exception) {
                Log::error('Resume Medis Rawat Inap lookup unavailable', [
                    'error' => $exception->getMessage(),
                ]);
                return $this->respond([], 503, 'Data Resume Medis Rawat Inap tidak dapat diakses saat ini.');
            }
        }

        return $this->respond([
            'collection' => 'resumeMedis',
            'resumes' => (object) $resumes,
        ], 200, 'OK');
    }

    /**
     * Cetak seluruh dokumen utama rekam medis menjadi satu PDF berurutan.
     * Rekam Medis asli tetap memakai tanda tangan standar dan tidak berubah oleh Salinan.
     */
    public function cetakAllRekamMedis(Request $request)
    {
        return $this->renderCombinedRekamMedisPdf($request, false);
    }

    /** Render the separate, explicitly allow-listed Rekam Medis 2 demo flow. */
    public function cetakAllRekamMedis2(Request $request)
    {
        if (!RekamMedis2DemoAccess::allows($request->input('noregistrasi'))) {
            abort(404);
        }

        $this->useRekamMedis2DemoSignatureVariants = true;
        try {
            return $this->cetakAllRekamMedis($request);
        } finally {
            $this->useRekamMedis2DemoSignatureVariants = false;
        }
    }

    /**
     * Cetak Salinan Rekam Medis Lengkap (seluruh dokumen rekam medis yang sama dengan
     * Rekam Medis lengkap) menjadi satu PDF bertanda SALINAN.
     *
     * Tanda tangan yang berasal dari koleksi 18 orang di link (misal operator dr. Hendi
     * yang pada rekam medis biasa memakai gambar tetap dr-hendi.png) diganti dengan satu
     * variasi acak dari 100 variasi tanda tangan milik orang tersebut. Pengaturan ini
     * hanya berlaku selama proses salinan dan tidak mengubah data atau rekam medis awal.
     */
    public function cetakSalinanRekamMedis(Request $request)
    {
        return $this->renderCombinedRekamMedisPdf($request, true);
    }

    /**
     * Nomor SEP untuk nama file PDF rekam medis gabungan.
     *
     * Diutamakan baris pemakaian asuransi yang aktif pada profil ini; bila tidak
     * ditemukan (misalnya baris SEP lama sudah dinonaktifkan saat SEP diperbarui),
     * dipakai nomor SEP lain milik pendaftaran yang sama agar nama file tetap
     * memakai nomor SEP. Baris tanpa nomor SEP yang sebenarnya (kosong atau
     * placeholder '-') tidak dipakai. Mengembalikan '' bila pendaftaran memang
     * tidak memiliki nomor SEP (misalnya pasien umum/non-BPJS).
     */
    private function resolveSepNumberForCombinedPdfFilename($noregistrasifk, $kdProfile)
    {
        $query = DB::table('pemakaianasuransi_t as pa')
            ->where('pa.noregistrasifk', $noregistrasifk)
            ->whereRaw("NULLIF(BTRIM(pa.nosep), '') IS NOT NULL")
            ->whereRaw("BTRIM(pa.nosep) <> '-'")
            ->orderByRaw('pa.tglsep DESC NULLS LAST');

        $sepNumber = (clone $query)
            ->where('pa.kdprofile', $kdProfile)
            ->where('pa.statusenabled', true)
            ->value('pa.nosep');

        if (trim((string) $sepNumber) === '') {
            $sepNumber = $query->value('pa.nosep');
        }

        $sepNumber = trim((string) $sepNumber);
        return $sepNumber === '-' ? '' : $sepNumber;
    }

    /**
     * Susun PDF rekam medis gabungan. Bila $isSalinan bernilai true, tanda tangan dari
     * koleksi 18 orang diambil acak dari 100 variasi orang tersebut dan tiap halaman
     * diberi tanda SALINAN. Daftar dokumen, urutan, dan sumber data tetap sama.
     */
    private function renderCombinedRekamMedisPdf(Request $request, $isSalinan = false)
    {
        if ($isSalinan) {
            DoctorSignatureImage::enableSalinanRandomPool();
            register_shutdown_function(function () {
                DoctorSignatureImage::disableSalinanRandomPool();
            });
        }

        set_time_limit(600);
        $combinedStartedAt = microtime(true);
        $kdProfile = (int) $this->kdProfile;
        if ($kdProfile <= 0) {
            abort(401, 'Sesi profil tidak tersedia. Silakan login kembali.');
        }

        $noregistrasi = trim((string) $request->input('noregistrasi', ''));
        $norecPd = trim((string) $request->input('norec_pd', ''));
        if ($noregistrasi === '' || $norecPd === '') {
            abort(422, 'Nomor registrasi dan data pendaftaran wajib diisi.');
        }

        $registrationQueryStartedAt = microtime(true);
        $registration = DB::table('pasiendaftar_t as pd')
            ->join('pasien_m as ps', 'ps.id', '=', 'pd.nocmfk')
            ->leftJoin('kebangsaan_m as kb', 'kb.id', '=', 'ps.objectkebangsaanfk')
            ->select('pd.norec', 'pd.noregistrasi', 'pd.nocmfk', 'ps.nocm', 'kb.name as bangsa')
            ->where('pd.norec', $norecPd)
            ->where('pd.noregistrasi', $noregistrasi)
            ->where('pd.kdprofile', $kdProfile)
            ->where('pd.statusenabled', true)
            ->where('ps.statusenabled', true)
            ->first();

        if (!$registration) {
            abort(404, 'Data pendaftaran pasien tidak ditemukan.');
        }
        $this->logCombinedPdfStage('registration', $registrationQueryStartedAt, 1);

        $user = trim((string) $request->input('user', ''));
        if ($user === '') {
            $user = (string) ($this->getUsername() ?: '');
        }

        if ($isSalinan) {
            $request->merge(['hide_salinan' => '1']);
        }

        $commonParams = array_merge($request->all(), [
            'noregistrasi' => $registration->noregistrasi,
            'norec_pd' => $registration->norec,
            'user' => $user,
            'kdprofile' => $kdProfile,
            'bangsa' => !empty($registration->bangsa) ? $registration->bangsa : 'WNI',
            'pdf' => 'true',
            'monochrome' => true,
            'combined_pdf' => true,
            'hide_salinan' => $isSalinan ? '1' : '0',
        ]);
        // Add each generated PDF to the merger immediately. This keeps all
        // source PDFs from being retained in memory until every section has
        // finished rendering, which can otherwise stall large combined reports.
        $pdfTempDirectory = storage_path('tmp');
        if (!File::isDirectory($pdfTempDirectory)) {
            File::makeDirectory($pdfTempDirectory, 0775, true, true);
        }
        if (!File::isDirectory($pdfTempDirectory) || !is_writable($pdfTempDirectory)) {
            abort(500, 'Direktori sementara untuk penggabungan PDF tidak tersedia atau tidak dapat ditulisi.');
        }

        // The facade is singleton-bound; keep this request's combined merge isolated
        // from nested radiology merges that use the same package.
        $pdfMerger = new \Webklex\PDFMerger\PDFMerger(App::make('files'));
        $pdfCount = 0;
        $combinedPdfTempPaths = [];
        register_shutdown_function(function () use (&$combinedPdfTempPaths) {
            foreach ($combinedPdfTempPaths as $tempPath) {
                if (is_file($tempPath)) {
                    @unlink($tempPath);
                }
            }
        });

        // Keep the sequence in sync with the requested combined-record order.
        $emrCollections = [
            'SuratPermintaanDirawat',
            'RujukanPasien', // Include the saved referral immediately after SPRI.
            'laporanOperasi',
            'TriagePasienIGD',
            'AsesmenAwalMedisGawatDarurat',
        ];
        foreach ($emrCollections as $collection) {
            $stageStartedAt = microtime(true);
            try {
                $emrDocumentQuery = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $registration->noregistrasi);

                // Match cetakEMR's operation-report query exactly; templates are
                // not patient operation reports and must not trigger a print.
                if ($collection === 'laporanOperasi') {
                    $emrDocumentQuery->whereNull('namatemplate');
                }

                $emrDocument = $emrDocumentQuery
                    ->orderBy('created_at', 'desc')
                    ->first();

                if (!$emrDocument) {
                    $this->logCombinedPdfStage('emr.' . $collection, $stageStartedAt, 0);
                } else {
                    $emrParams = $commonParams;
                    if (isset($emrDocument['emrpasienfk'])) {
                        $emrParams['emrpasienfk'] = $emrDocument['emrpasienfk'];
                    }
                    if (isset($emrDocument['id'])) {
                        $emrParams['id'] = $emrDocument['id'];
                    }

                    $emrPdf = $this->cetakEMR($collection, new Request($emrParams));
                    $this->appendCombinedPdf($pdfMerger, $emrPdf, $collection, $combinedPdfTempPaths);
                    $pdfCount++;
                    $this->logCombinedPdfStage('emr.' . $collection, $stageStartedAt, 1);
                    unset($emrPdf, $emrParams);
                }
            } catch (\MongoDB\Driver\Exception\Exception $exception) {
                \Illuminate\Support\Facades\Log::error(
                    'MongoDB EMR source unavailable while building the combined record PDF.',
                    [
                        'collection' => $collection,
                        'exception' => $exception->getMessage(),
                    ]
                );
                abort(503, 'Data EMR tidak dapat diakses saat ini. Silakan coba kembali setelah koneksi MongoDB pulih.');
            }

            // Place the birth certificate directly after SPRI, including when
            // there is no SPRI document for this registration.
            if ($collection === 'SuratPermintaanDirawat') {
                $pdfCount += $this->appendBirthCertificatesForRegistration(
                    $registration,
                    $commonParams,
                    $pdfMerger,
                    $combinedPdfTempPaths
                );
            }
        }

        // Rekam Medis 2 appends the latest saved Resume once; the legacy combined
        // route and Generate All flow do not enter this branch.
        if ($this->useRekamMedis2DemoSignatureVariants) {
            $resumeStartedAt = microtime(true);
            try {
                $resumeDocument = DB::connection('mongodb')
                    ->table('resumeMedis')
                    ->where('profile.kdprofile', $kdProfile)
                    ->where('statusenabled', true)
                    ->whereNull('namatemplate')
                    ->where('registrasi.noregistrasi', $registration->noregistrasi)
                    ->orderBy('created_at', 'desc')
                    ->first();
            } catch (\MongoDB\Driver\Exception\Exception $exception) {
                Log::error('MongoDB resume source unavailable while building Rekam Medis 2.', [
                    'exception' => $exception->getMessage(),
                ]);
                abort(503, 'Data Resume Medis tidak dapat diakses saat ini. Silakan coba kembali setelah koneksi MongoDB pulih.');
            }

            if ($resumeDocument) {
                $resumeParams = $commonParams;
                if (isset($resumeDocument['emrpasienfk'])) {
                    $resumeParams['emrpasienfk'] = $resumeDocument['emrpasienfk'];
                }
                if (isset($resumeDocument['id'])) {
                    $resumeParams['id'] = $resumeDocument['id'];
                }

                $resumePdf = $this->cetakEMR('resumeMedis', new Request($resumeParams));
                $this->appendCombinedPdf($pdfMerger, $resumePdf, 'Resume medis 2', $combinedPdfTempPaths);
                $pdfCount++;
                unset($resumePdf, $resumeParams);
            }
            $this->logCombinedPdfStage('resume_medis_2', $resumeStartedAt, $resumeDocument ? 1 : 0);
        }

        // Death certificates use the configured SuratKematian jenis surat.
        $deathCertificateStartedAt = microtime(true);
        $deathCertificateCount = 0;
        $jenisSuratKematian = (int) $this->settingFix('SuratKematian');
        if ($jenisSuratKematian > 0) {
            $suratKematian = DB::table('suratketerangan_t')
                ->where('pasiendaftarfk', $registration->norec)
                ->where('kdprofile', $kdProfile)
                ->where('jenissuratfk', $jenisSuratKematian)
                ->where('statusenabled', true)
                ->orderBy('tglsurat', 'desc')
                ->first();

            if ($suratKematian) {
                $deathParams = $commonParams;
                $deathParams['norec'] = $registration->norec;
                $deathParams['norec_sk'] = $suratKematian->norec;
                $deathCertificate = App::make(ReportCtrl::class)->cetakSuratKematian(new Request($deathParams));
                $this->appendCombinedPdf($pdfMerger, $deathCertificate, 'Surat kematian', $combinedPdfTempPaths);
                $pdfCount++;
                $deathCertificateCount++;
                unset($deathCertificate, $deathParams);
            }
        }
        $this->logCombinedPdfStage('death_certificate', $deathCertificateStartedAt, $deathCertificateCount);

        // The all-lab report already contains every eligible lab result in order.
        $labStartedAt = microtime(true);
        $hasLabResults = DB::table('strukorder_t as so')
            ->join('pelayananpasien_t as pp', 'pp.strukorderfk', '=', 'so.norec')
            ->join('hasillaboratorium_t as hh', 'hh.norecpelayanan', '=', 'pp.norec')
            ->where('so.noregistrasifk', $registration->norec)
            ->where('so.kdprofile', $kdProfile)
            ->where('so.keteranganorder', 'Order Laboratorium')
            ->where('so.statusenabled', true)
            ->where('pp.kdprofile', $kdProfile)
            ->where('pp.statusenabled', true)
            ->where('hh.statusenabled', true)
            ->whereColumn('pp.noregistrasifk', 'so.norec_apd')
            ->whereColumn('hh.noregistrasifk', 'pp.noregistrasifk')
            ->exists();
        $labDocumentCount = $hasLabResults ? 1 : 0;

        if ($hasLabResults) {
            $labParams = $commonParams;
            $labResults = App::make(LaboratoriumCtrl::class)->cetakHasilLabManualAll(new Request($labParams));
            $this->appendCombinedPdf($pdfMerger, $labResults, 'Hasil laboratorium', $combinedPdfTempPaths);
            $pdfCount++;
            unset($labResults, $labParams);
        }
        $this->logCombinedPdfStage('laboratory', $labStartedAt, $labDocumentCount);

        // Include each radiology expertise in chronological order, if available.
        // The manual report uses the echo flag only to label echocardiography
        // reports, so identify those from the configured product-detail IDs.
        $radiologyStartedAt = microtime(true);
        $echoDetailJenisProdukIds = array_map(
            'intval',
            preg_split('/\D+/', (string) $this->settingFix('KdDetailJenisProdukEcho'), -1, PREG_SPLIT_NO_EMPTY)
        );
        $radiologyResults = DB::table('hasilradiologi_t as hr')
            ->join('pelayananpasien_t as pp', 'pp.norec', '=', 'hr.pelayananpasienfk')
            ->join('produk_m as pr', 'pr.id', '=', 'pp.produkfk')
            ->join('antrianpasiendiperiksa_t as apd', 'apd.norec', '=', 'pp.noregistrasifk')
            ->join('pasiendaftar_t as pd', 'pd.norec', '=', 'apd.noregistrasifk')
            ->join('strukorder_t as so', 'so.norec', '=', 'pp.strukorderfk')
            ->where('pd.norec', $registration->norec)
            ->where('so.noregistrasifk', $registration->norec)
            ->where('pd.kdprofile', $kdProfile)
            ->where('pd.statusenabled', true)
            ->where('pp.kdprofile', $kdProfile)
            ->where('pp.statusenabled', true)
            ->where('hr.kdprofile', $kdProfile)
            ->where('hr.statusenabled', true)
            ->where('so.kdprofile', $kdProfile)
            ->where('so.keteranganorder', 'Order Radiologi')
            ->where('so.statusenabled', true)
            ->select('hr.norec', 'hr.tanggal', 'pr.objectdetailjenisprodukfk')
            ->distinct()
            ->orderBy('hr.tanggal', 'asc')
            ->orderBy('hr.norec', 'asc')
            ->get();

        if ($radiologyResults->isNotEmpty()) {
            $radiologyController = App::make(RadiologiCtrl::class);
            foreach ($radiologyResults as $radiologyIndex => $radiologyResult) {
                $radiologyItemStartedAt = microtime(true);
                $radiologyParams = $commonParams;
                $radiologyParams['norec'] = $radiologyResult->norec;
                if (in_array((int) $radiologyResult->objectdetailjenisprodukfk, $echoDetailJenisProdukIds, true)) {
                    $radiologyParams['echo'] = 'true';
                } else {
                    unset($radiologyParams['echo']);
                }

                $radiologyPdf = $radiologyController->cetakExpertiseManual(new Request($radiologyParams));
                $this->appendCombinedPdf($pdfMerger, $radiologyPdf, 'Hasil radiologi', $combinedPdfTempPaths);
                $pdfCount++;
                $this->logCombinedPdfStage('radiology.report.' . ($radiologyIndex + 1), $radiologyItemStartedAt, 1);
                unset($radiologyPdf, $radiologyParams);
            }
        }
        $this->logCombinedPdfStage('radiology', $radiologyStartedAt, count($radiologyResults));

        // Billing is deliberately appended after lab and radiology. Use the same
        // standard print template as the standalone billing report, not its
        // separate DOMPDF-only layout.
        $billingStartedAt = microtime(true);
        $newbornSelectionStartedAt = microtime(true);
        $newbornBillingRegistrations = $this->findEligibleNewbornBillingRegistrations($registration, $kdProfile);
        $this->logCombinedPdfStage(
            'newborn_billing_selection',
            $newbornSelectionStartedAt,
            count($newbornBillingRegistrations)
        );
        $billingController = App::make(BillingCtrl::class);
        $billingParams = $commonParams;
        $billingParams['pdf'] = false;
        $billingParams['storage'] = true;
        $billingPdf = $billingController->cetakBilling(new Request($billingParams));
        if (is_object($billingPdf) && method_exists($billingPdf, 'setPaper')) {
            $billingPdf->setPaper('letter', 'portrait');
        }
        $this->appendCombinedPdf($pdfMerger, $billingPdf, 'Billing', $combinedPdfTempPaths);
        $pdfCount++;
        $this->logCombinedPdfStage('billing', $billingStartedAt, 1);
        unset($billingPdf, $billingParams);

        foreach ($newbornBillingRegistrations as $newbornIndex => $newbornBillingRegistration) {
            $newbornBillingStartedAt = microtime(true);
            $newbornBillingParams = $commonParams;
            $newbornBillingParams['noregistrasi'] = $newbornBillingRegistration->noregistrasi;
            $newbornBillingParams['norec_pd'] = $newbornBillingRegistration->norec;
            $newbornBillingParams['pdf'] = false;
            $newbornBillingParams['storage'] = true;
            $newbornBillingPdf = $billingController->cetakBilling(new Request($newbornBillingParams));
            if (is_object($newbornBillingPdf) && method_exists($newbornBillingPdf, 'setPaper')) {
                $newbornBillingPdf->setPaper('letter', 'portrait');
            }
            $this->appendCombinedPdf($pdfMerger, $newbornBillingPdf, 'Billing bayi SHK', $combinedPdfTempPaths);
            $pdfCount++;
            $this->logCombinedPdfStage('newborn_billing.' . ($newbornIndex + 1), $newbornBillingStartedAt, 1);
            unset($newbornBillingPdf, $newbornBillingParams);
        }
        unset($billingController, $newbornBillingRegistrations);

        if ($pdfCount === 0) {
            abort(404, 'Tidak ada dokumen rekam medis yang dapat digabungkan.');
        }

        $mergeStartedAt = microtime(true);
        try {
            $pdfMerger->merge();
            // PDFMerger::output() returns the merged binary data for the HTTP response.
            $mergedPdf = $pdfMerger->output();
        } finally {
            foreach ($combinedPdfTempPaths as $tempPath) {
                if (is_file($tempPath)) {
                    File::delete($tempPath);
                }
            }
            $combinedPdfTempPaths = [];
        }
        $this->logCombinedPdfStage('merge', $mergeStartedAt, $pdfCount);

        if (!is_string($mergedPdf) || strpos($mergedPdf, '%PDF-') !== 0) {
            abort(500, 'Gagal menggabungkan dokumen rekam medis.');
        }

        $this->logCombinedPdfStage('total', $combinedStartedAt, $pdfCount);
        // Nama file memakai nomor SEP pendaftaran ini bila ada; hanya bila
        // pendaftaran tidak memiliki nomor SEP dipakai nomor registrasi.
        $sepNumber = $this->resolveSepNumberForCombinedPdfFilename($registration->norec, $kdProfile);
        $filenameIdentifier = $sepNumber !== ''
            ? $sepNumber
            : 'rekam-medis-' . $registration->noregistrasi;
        $safeFilename = trim(preg_replace('/[^A-Za-z0-9_-]/', '-', $filenameIdentifier), '-');
        if ($safeFilename === '') {
            $safeFilename = 'rekam-medis';
        }
        if ($isSalinan) {
            $safeFilename = 'SALINAN-' . $safeFilename;
            try {
                $mergedPdf = SalinanStampPdf::applyWatermark($mergedPdf, $pdfTempDirectory, $safeFilename);
            } catch (\Throwable $exception) {
                Log::warning('Salinan Rekam Medis watermark fallback to merged PDF without extra stamp.', [
                    'error' => $exception->getMessage(),
                ]);
            }
            return response($mergedPdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $safeFilename . '.pdf"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }
        return response($mergedPdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $safeFilename . '.pdf"',
        ]);
    }

    /** Append active birth certificates associated with the current baby's registration. */
    private function appendBirthCertificatesForRegistration($registration, $commonParams, $pdfMerger, &$combinedPdfTempPaths)
    {
        $startedAt = microtime(true);
        $birthCertificates = DB::table('keteranganlahir_t as kl')
            ->where('kl.nocmfk', $registration->nocmfk)
            ->where('kl.statusenabled', true)
            ->orderBy('kl.created_at', 'asc')
            ->orderBy('kl.norec', 'asc')
            ->get(['kl.norec', 'kl.nocmfk', 'kl.noregistrasifk', 'kl.norm']);

        foreach ($birthCertificates as $index => $birthCertificate) {
            $birthCertificateStartedAt = microtime(true);
            $birthCertificateParams = array_merge($commonParams, [
                'norec' => $birthCertificate->norec,
                'nocmfk' => $birthCertificate->nocmfk,
                'noregis' => $birthCertificate->noregistrasifk ?: $registration->noregistrasi,
                'norm' => $birthCertificate->norm ?: $registration->nocm,
            ]);
            $birthCertificatePdf = App::make(LaporanKeteranganLahirCtrl::class)
                ->cetakKelahiran(new Request($birthCertificateParams));
            $this->appendCombinedPdf(
                $pdfMerger,
                $birthCertificatePdf,
                'Surat keterangan lahir',
                $combinedPdfTempPaths
            );
            $this->logCombinedPdfStage('birth_certificate.' . ($index + 1), $birthCertificateStartedAt, 1);
            unset($birthCertificatePdf, $birthCertificateParams);
        }

        $this->logCombinedPdfStage('birth_certificates', $startedAt, count($birthCertificates));

        return count($birthCertificates);
    }

    /**
     * Find a Perinatology newborn billing for the mother's record using the shared name and discharge day.
     * A billing with a real SEP number is excluded; blank or dash SEP values remain eligible.
     */
    private function findEligibleNewbornBillingRegistrations($motherRegistration, $kdProfile)
    {
        return DB::table('pasiendaftar_t as baby_pd')
            ->join('pasien_m as baby', 'baby.id', '=', 'baby_pd.nocmfk')
            ->join('ruangan_m as baby_ru', 'baby_ru.id', '=', 'baby_pd.objectruanganlastfk')
            ->join('pasiendaftar_t as mother_pd', function ($join) use ($motherRegistration) {
                $join->on('mother_pd.kdprofile', '=', 'baby_pd.kdprofile')
                    ->where('mother_pd.norec', $motherRegistration->norec);
            })
            ->join('pasien_m as mother', 'mother.id', '=', 'mother_pd.nocmfk')
            ->where('mother_pd.kdprofile', $kdProfile)
            ->where('baby_pd.kdprofile', $kdProfile)
            ->where('mother.kdprofile', $kdProfile)
            ->where('baby.kdprofile', $kdProfile)
            ->where('mother_pd.statusenabled', true)
            ->where('baby_pd.statusenabled', true)
            ->where('mother.statusenabled', true)
            ->where('baby.statusenabled', true)
            ->where('baby_ru.namaruangan', 'ilike', '%Perinatologi%')
            ->whereNotNull('mother_pd.tglpulang')
            ->whereNotNull('baby_pd.tglpulang')
            ->whereRaw('DATE(baby_pd.tglpulang) = DATE(mother_pd.tglpulang)')
            ->whereRaw("BTRIM(baby.namapasien) ~* ',[[:space:]]*BY[[:space:]]'")
            ->whereRaw(
                "REGEXP_REPLACE(UPPER(BTRIM(baby.namapasien)), ',[[:space:]]*BY.*$', '') = REGEXP_REPLACE(UPPER(BTRIM(mother.namapasien)), ',[[:space:]]*NY.*$', '')"
            )
            ->whereNotExists(function ($query) {
                $query->select(DB::raw('1'))
                    ->from('pemakaianasuransi_t as baby_sep')
                    ->whereColumn('baby_sep.noregistrasifk', 'baby_pd.norec')
                    ->whereRaw("NULLIF(BTRIM(baby_sep.nosep), '') IS NOT NULL")
                    ->whereRaw("BTRIM(baby_sep.nosep) <> '-'");
            })
            ->select('baby_pd.norec', 'baby_pd.noregistrasi')
            ->distinct()
            ->orderBy('baby_pd.noregistrasi')
            ->get();
    }

    /** Record stage timings without logging patient or registration identifiers. */
    private function logCombinedPdfStage($stage, $startedAt, $documentCount)
    {
        \Illuminate\Support\Facades\Log::info('Combined medical record PDF performance', [
            'stage' => $stage,
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            'document_count' => (int) $documentCount,
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
        ]);
    }

    /** Add a generated PDF response/wrapper to the in-progress merger. */
    private function appendCombinedPdf($pdfMerger, $result, $section, &$combinedPdfTempPaths)
    {
        if (is_object($result) && method_exists($result, 'save') && method_exists($result, 'setPaper')) {
            $tempPath = tempnam(storage_path('tmp'), 'rekam-medis-');
            if ($tempPath === false) {
                abort(500, 'Direktori sementara tidak dapat membuat berkas PDF ' . $section . '.');
            }

            try {
                $result->save($tempPath);
                $header = @file_get_contents($tempPath, false, null, 0, 5);
                if ($header !== '%PDF-') {
                    abort(500, 'Dokumen ' . $section . ' tidak menghasilkan PDF yang valid.');
                }
                $pdfMerger->addPDF($tempPath, 'all');
                $combinedPdfTempPaths[] = $tempPath;
            } catch (\Throwable $exception) {
                File::delete($tempPath);
                throw $exception;
            }

            return;
        }

        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            $content = $result->getContent();
            if (!is_string($content) && method_exists($result, 'sendContent')) {
                ob_start();
                $result->sendContent();
                $content = ob_get_clean();
            }
        } elseif (is_object($result) && method_exists($result, 'output')) {
            $content = $result->output();
        } elseif (is_string($result)) {
            $content = $result;
        } else {
            $content = null;
        }

        if (!is_string($content)) {
            abort(500, 'Gagal mengambil dokumen PDF ' . $section . '.');
        }

        if (strncmp($content, '%PDF-', 5) !== 0) {
            $trimmedContent = ltrim($content);
            if (strncmp($trimmedContent, '%PDF-', 5) === 0) {
                $content = $trimmedContent;
            } else {
                abort(500, 'Dokumen ' . $section . ' tidak menghasilkan PDF yang valid.');
            }
        }

        $tempPath = tempnam(storage_path('tmp'), 'rekam-medis-');
        if ($tempPath === false) {
            abort(500, 'Direktori sementara tidak dapat membuat berkas PDF ' . $section . '.');
        }

        try {
            if (file_put_contents($tempPath, $content) !== strlen($content)) {
                abort(500, 'Gagal menyimpan dokumen PDF ' . $section . ' untuk penggabungan.');
            }
            $header = @file_get_contents($tempPath, false, null, 0, 5);
            if ($header !== '%PDF-') {
                abort(500, 'Dokumen ' . $section . ' tidak menghasilkan PDF yang valid.');
            }
            $pdfMerger->addPDF($tempPath, 'all');
            $combinedPdfTempPaths[] = $tempPath;
        } catch (\Throwable $exception) {
            File::delete($tempPath);
            throw $exception;
        }
    }

    public function cetakResumeRJ(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $tgl = explode(' ', $data['created_at'])[0];
        $waktu = explode(' ', $data['created_at'])[1];
        return view('report.emr.resume-medis-rj', compact('profile', 'data', 'pasien', 'tgl', 'waktu'));
    }

    public function cetakAsesmenAwalKeperRJ(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        return view('report.emr.asesmen-awal-keperawata-rj', compact('profile', 'data', 'pasien'));
    }

    public function cetakAsesmenMedisRJ(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $icd9 = $this->getDiagnosaPasienICD9($pasien['nocm']);
        $icd10 = $this->getDiagnosaPasienICD10($pasien['nocm']);
        $profile = $this->profile();

        return view('report.emr.asesmen-medis-rj', compact('profile', 'data', 'pasien', 'icd9', 'icd10'));
    }

    public function cetakHasilPemeriksaanMCU(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.hasil-pemeriksaan-mcu', compact('profile', 'data', 'pasien'));
    }

    public function cetakPolaNafasTidakEfektif(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.pola-nafas-tidak-efektif', compact('profile', 'data', 'pasien'));
    }
    public function cetakPengkajianDokterRi(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.pengkajian-dokter-ri', compact('profile', 'data', 'pasien'));
    }

    public function cetakFormulirSkriningIGD(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.formulir-skrining-igd', compact('profile', 'data', 'pasien'));
    }

    // public function cetakResumeMedis(Request $request)
    // {
    //     $datas = $this->init($request);
    //     $data =  $datas['datas'];
    //     $pasien = $datas['pasien'];
    //     $profile = $this->profile();

    //     return view('report.emr.resume-medis-lk',compact('profile','data','pasien'));
    // }

    public function cetakFormulirPermintaanKonselingGizi(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.formulir-permintaan-konseling-gizi', compact('profile', 'data', 'pasien'));
    }

    public function cetakAsesmenKeperawatanIGD(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $hari = $this->dateLocalID('l', $data['waktuPemeriksaan']) . ' / ' . date('d-m-Y', strtotime($data['waktuPemeriksaan']));
        // $tidakanIGD = $data['details']
        return view('report.emr.asesmen-keperawatan-igd', compact('profile', 'data', 'pasien', 'hari'));
    }
    public function cetakLembarBantuPengamatanMenyusui(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        return view('report.emr.lembar-bantu-pengamatan-menyusui', compact('profile', 'data', 'pasien'));
    }


    public function cetakFormulirKriteriaMasukICU(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $collection = $request['collection'];

        $dataQR = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['dokterBertugas']['label']) ? $data['dokterBertugas']['label'] : ''],
            5,
            130
        );

        // return response()->json($data);

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.formulir-kriteria-masuk-icu', [
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'qrcode' => $dataQR['qrcode_base64'],
            'registrasi' => $data['registrasi'],
            'data' => $data,
        ]);
        return $pdf->stream();

    }

    public function cetakFormulirKriteriaMasukHCU(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $collection = $request['collection'];

        $dataQR = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['pegawai']['label']) ? $data['pegawai']['label'] : ''],
            5,
            130
        );

        // return response()->json($data);

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.formulir-kriteria-masuk-hcu', [
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'qrcode' => $dataQR['qrcode_base64'],
            'registrasi' => $data['registrasi'],
            'data' => $data,
        ]);
        return $pdf->stream();

    }

    public function cetakFormulirKriteriaMasukICCU(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $collection = $request['collection'];

        $dataQR = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['dokter']['label']) ? $data['dokter']['label'] : ''],
            5,
            130
        );

        // return response()->json($data);

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.formulir-kriteria-masuk-iccu', [
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'qrcode' => $dataQR['qrcode_base64'],
            'registrasi' => $data['registrasi'],
            'data' => $data,
        ]);
        return $pdf->stream();
    }

    public function cetakPengkajianTingkatKeparahanStroke(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();
        $collection = $request['collection'];

        $dataQR = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['pegawaiPemberiSkorMasukRs']['label']) ? $data['pegawaiPemberiSkorMasukRs']['label'] : ''],
            5,
            110
        );

        $dataQR2 = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['pegawaiPemberiSkorPerubahanKondisi']['label']) ? $data['pegawaiPemberiSkorPerubahanKondisi']['label'] : ''],
            5,
            110
        );

        $dataQR3 = $this->generateDataQR(
            $data,
            $collection,
            'dokumen.signature',
            ['a' => '0'],
            ['dpjp' => isset($data['pegawaiPemberiSkorDischarge']['label']) ? $data['pegawaiPemberiSkorDischarge']['label'] : ''],
            5,
            110
        );

        // return response()->json($data);

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.PengkajianTingkatKeparahanStroke', [
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'qrcode' => $dataQR['qrcode_base64'],
            'qrcode2' => $dataQR2['qrcode_base64'],
            'qrcode3' => $dataQR3['qrcode_base64'],
            'registrasi' => $data['registrasi'],
            'data' => $data,
        ]);
        return $pdf->stream();

    }

    public function cetakCPPT(Request $r)
    {
        // Get data CPPT
        $cppt = DB::connection('mongodb')
            ->table('CPPTDetail')
            ->where('kdprofile', $this->kdProfile)
            ->where('statusenabled', true);

        if (isset($r['from']) && $r['from'] == 'CPPT') {
            $data = DB::connection('mongodb')
                ->table('CatatanPerkembanganPasienTerintegrasi')
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('pasien.nocmfk', $r['nocmfk'])
                ->first();

            if (isset($r['emrpasienfk']) && $r['emrpasienfk'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'false') {
                $cppt = $cppt->where('emrpasienfk', '=', $r['emrpasienfk']);
            }
            if (isset($r['norec_pd']) && $r['norec_pd'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'false') {
                $cppt = $cppt->where('norec_pd', '=', $r['norec_pd']);
            }
            if (isset($r['nocmfk']) && $r['nocmfk'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'true') {
                $cppt = $cppt->where('nocmfk', '=', $r['nocmfk']);
            }
        } else {
            if (isset($r['emrpasienfk']) && $r['emrpasienfk'] != '') {
                $cppt = $cppt->where('emrpasienfk', '=', $r['emrpasienfk']);
            }
            if (isset($r['norec_pd']) && $r['norec_pd'] != '') {
                $cppt = $cppt->where('norec_pd', '=', $r['norec_pd']);
            }
        }
        if (isset($r['flag']) && $r['flag'] != '') {
            $flag = '';
            switch ($r['flag']) {
                case 'dokter':
                    $flag = 'dokter';
                    break;
                case 'perawat':
                    $flag = 'perawat';
                    break;
                case 'fisiotherapy':
                    $flag = 'perawat';
                    break;
                case 'kebidanan':
                    $flag = 'perawat';
                    break;
                default:
                    $flag = 'semua';
                    break;
            }
            if ($flag != 'semua') {
                $cppt = $cppt->where('flag', '=', $flag);
            }
        }
        $cppt = $cppt->get();
        $data['details'] = $cppt;
        if ($data['details']->isEmpty()) {
            echo '
                <script language="javascript">
                    window.alert("Tidak ada data.");
                    window.close()
                </script>';
            die;
        }
        $dataawal = DB::connection('mongodb')
            ->table('CatatanPerkembanganPasienTerintegrasi')
            ->where('profile.kdprofile', $this->kdProfile)
            ->where('statusenabled', true)
            ->where('pasien.nocmfk', $r['nocmfk'])
            ->first();

        $header_use = "head-emr";
        $registrasi = PasienDaftar::where('noregistrasi', '=', $dataawal['registrasi']['noregistrasi'])->first();
        $profile = $this->profile();
        // $pasien = Pasien::where('id', '=', $registrasi->nocmfk)->first();
        $pasien = $dataawal['pasien'];
        $registrasi = $dataawal['registrasi'];
        $cekWargaNegaraWNA = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.CatatanPerkembanganPasienTerintegrasi', [
            'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'registrasi' => $registrasi,
            'data' => $data,
            'header_use' => $header_use,
        ]);
        return view('report.emr.CatatanPerkembanganPasienTerintegrasi', [
            'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
            'profile' => $profile,
            'identitas' => $pasien,
            'pasien' => $pasien,
            'registrasi' => $registrasi,
            'data' => $data,
            'header_use' => $header_use,
        ]);
    }

    public function cetakCPPTKlaim(Request $r)
    {
        // Get data CPPT
        $exp = explode(',', $r['arr']);
        $expx = array_slice($exp, 0, -1);
        // var_dump($expx);
        $cppt = DB::connection('mongodb')
            ->table('CPPTDetail')
            ->where('kdprofile', $this->kdProfile)
            ->where('statusenabled', true)
            ->whereIn('uuid', $expx)
            ->get();

        $data = DB::connection('mongodb')
            ->table('CatatanPerkembanganPasienTerintegrasi')
            ->where('profile.kdprofile', $this->kdProfile)
            ->where('statusenabled', true)
            ->where('pasien.nocmfk', $r['nocmfk'])
            ->where('registrasi.norec_pd', $r['norec_pd'])
            ->first();

        $data['details'] = $cppt;
        if ($data['details']->isEmpty()) {
            echo '
                <script language="javascript">
                    window.alert("Tidak ada data.");
                    window.close()
                </script>';
            die;
        }

        $registrasi = PasienDaftar::where('noregistrasi', '=', $data['registrasi']['noregistrasi'])->first();
        $profile = $this->profile();
        $pasien = DB::table('pasien_m as ps')
            ->join('jeniskelamin_m as jk', 'jk.id', '=', 'ps.objectjeniskelaminfk')
            ->join('pasiendaftar_t as pd', 'pd.nocmfk', '=', 'ps.id')
            ->join('ruangan_m as ru', 'pd.objectruanganlastfk', '=', 'ru.id')
            ->where('ps.id', '=', $registrasi->nocmfk)
            ->where('pd.norec', '=', $registrasi->norec)
            ->select('ps.*', 'jk.jeniskelamin', 'ru.namaruangan')
            ->first();
        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.CatatanPerkembanganPasienTerintegrasiKlaim', [
            'profile' => $profile,
            'pasien' => $pasien,
            'data' => $data,
        ]);

        $fileName = 'cppt_' . $data['registrasi']['noregistrasi'] . '.pdf';

        $cek = DB::table('monitoringdokklaim_t')->where('filename', '=', $fileName)->first();

        if (empty($cek)) {
            $dataInsert = array(
                "norec" => Uuid::uuid4(),
                "kdprofile" => $this->kdProfile,
                "statusenabled" => true,
                "filename" => $fileName,
                "filepath" => 'dokumen_klaim/' . $data['registrasi']['noregistrasi'] . "/" . $fileName,
                "nocmfk" => $registrasi->nocmfk,
                "tglregistrasi" => $registrasi->tglregistrasi,
                "noregistrasifk" => $registrasi->norec,
                "documentklaimfk" => 8,
            );


            DB::table('monitoringdokklaim_t')->insert($dataInsert);
        }

        $zipDirectory = storage_path('app/public/dokumen_klaim/' . $data['registrasi']['noregistrasi']);
        if (!file_exists($zipDirectory)) {
            mkdir($zipDirectory, 0755, true);
        }
        $zipFilePath = $zipDirectory . '/' . $fileName;
        $pdf->save($zipFilePath);

        if (file_exists($zipFilePath)) {
            echo '
                    <script language="javascript">
                        window.alert("Berhasil Disimpan.");
                        window.close()
                    </script>';

            die;
        } else {
            echo '
                    <script language="javascript">
                        window.alert("Gagal Disimpan.");
                        window.close()
                    </script>';

            die;
        }

        // return view('report.emr.CatatanPerkembanganPasienTerintegrasiKlaim', [
        //     'profile' => $profile,
        //     'pasien' => $pasien,
        //     'data' => $data,
        // ]);

    }

    public function halamanLaporanOperasiPeriode(Request $request)
    {
        return view('report.emr.laporan-operasi-periode', [
            'token' => $request->input('token')
                ?: $request->header('token')
                ?: $request->bearerToken(),
            'tglAwal' => $request->input('tglAwal', ''),
            'tglAkhir' => $request->input('tglAkhir', ''),
        ]);
    }

    public function cetakLaporanOperasiPeriode(Request $request)
    {
        $validated = $request->validate([
            'tglAwal' => 'required|date_format:Y-m-d',
            'tglAkhir' => 'required|date_format:Y-m-d|after_or_equal:tglAwal',
        ]);

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $tglAwal = Carbon::createFromFormat('Y-m-d', $validated['tglAwal'], $timezone)->startOfDay();
        $tglAkhir = Carbon::createFromFormat('Y-m-d', $validated['tglAkhir'], $timezone)->endOfDay();

        // Dates from the EMR form are usually JSON ISO strings (UTC), while older
        // records may contain local "Y-m-d H:i:s" strings. Scan a one-day buffer,
        // then compare in the hospital timezone so both formats are included.
        $scanStart = $tglAwal->copy()->subDay()->format('Y-m-d');
        $scanEnd = $tglAkhir->copy()->addDay()->format('Y-m-d');
        $candidates = DB::connection('mongodb')
            ->table('laporanOperasi')
            ->where('profile.kdprofile', $this->kdProfile)
            ->where('statusenabled', true)
            ->whereNull('namatemplate')
            ->where('tglOperasi', '>=', $scanStart)
            ->where('tglOperasi', '<', $scanEnd)
            ->get();

        $parseOperationDate = function ($rawDate) use ($timezone) {
            if ($rawDate instanceof \MongoDB\BSON\UTCDateTime) {
                return Carbon::instance($rawDate->toDateTime())->setTimezone($timezone);
            }
            if ($rawDate instanceof \DateTimeInterface) {
                return Carbon::instance($rawDate)->setTimezone($timezone);
            }

            return Carbon::parse($rawDate, $timezone)->setTimezone($timezone);
        };
        $laporanOperasi = $candidates->filter(function ($report) use ($parseOperationDate, $tglAwal, $tglAkhir) {
            $rawDate = data_get($report, 'tglOperasi');
            if (empty($rawDate)) {
                return false;
            }

            try {
                $operationDate = $parseOperationDate($rawDate);
            } catch (\Throwable $exception) {
                return false;
            }

            return $operationDate->greaterThanOrEqualTo($tglAwal)
                && $operationDate->lessThanOrEqualTo($tglAkhir);
        })->sortBy(function ($report) use ($parseOperationDate) {
            return $parseOperationDate(data_get($report, 'tglOperasi'))->getTimestamp();
        })->values();

        if ($laporanOperasi->isEmpty()) {
            abort(404, 'Tidak ada laporan operasi pada periode yang dipilih.');
        }

        $noregistrasiList = $laporanOperasi
            ->map(function ($report) {
                return data_get($report, 'registrasi.noregistrasi');
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $attachmentsByPage = collect();
        if (!empty($noregistrasiList)) {
            $attachmentsByPage = EmrDokumen::select(
                'noregistrasi',
                'halaman',
                'file',
                'objectberkaspasien',
                'nama'
            )
                ->where('objectberkaspasien', 50)
                ->whereIn('noregistrasi', $noregistrasiList)
                ->get()
                ->groupBy(function ($attachment) {
                    return $attachment->noregistrasi . '|' . $attachment->halaman;
                });
        }

        $nextPageByRegistration = [];
        foreach ($laporanOperasi as $index => $report) {
            $noregistrasi = data_get($report, 'registrasi.noregistrasi');
            $registrationKey = $noregistrasi ?: 'report-' . $index;
            $nextPageByRegistration[$registrationKey] = ($nextPageByRegistration[$registrationKey] ?? 0) + 1;

            $pageNumber = isset($report['index_tabs']) ? (int) $report['index_tabs'] : 0;
            if ($pageNumber < 1) {
                $pageNumber = $nextPageByRegistration[$registrationKey];
            }

            $attachmentKey = ($noregistrasi ?: '') . '|' . $pageNumber;
            $report['fotopendukung'] = $attachmentsByPage->get($attachmentKey, collect())->values();
            $laporanOperasi[$index] = $report;
        }

        $firstReport = $laporanOperasi->first();
        $pdf = App::make('dompdf.wrapper');
        $pdf->setOptions(['isRemoteEnabled' => false]);
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadView('report.emr.LaporanOperasi', [
            'profile' => $this->profile(),
            'pasien' => data_get($firstReport, 'pasien', []),
            'registrasi' => data_get($firstReport, 'registrasi', []),
            'data' => $laporanOperasi,
            'monochrome' => true,
        ]);

        return $pdf->stream('laporan-operasi-periode.pdf');
    }

    public function cetakEMR($collection, Request $r)
    {
        $monochrome = filter_var($r->input('monochrome', false), FILTER_VALIDATE_BOOLEAN);
        $combinedPdf = filter_var($r->input('combined_pdf', false), FILTER_VALIDATE_BOOLEAN);
        $resumeDoctorSignatureImage = null;
        $resumeDoctorSignaturePlacement = null;

        // Resolve every report to the same profile/registration row used by
        // billing, preferring the exact norec_pd passed by the combined report.
        if (isset($r['noregistrasi']) && $r['noregistrasi'] != "") {
            $registrationQuery = PasienDaftar::where('kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('noregistrasi', '=', $r['noregistrasi']);
            if (!empty($r['norec_pd'])) {
                $registrationQuery->where('norec', $r['norec_pd']);
            }
            $registrasi = $registrationQuery->first();
        } else {
            $dataawal = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('emrpasienfk', $r['emrpasienfk'])
                ->first();

            if (empty($dataawal)) {
                abort(404, 'Data EMR tidak ditemukan.');
            }
            $registrationQuery = PasienDaftar::where('kdprofile', $this->kdProfile)
                ->where('statusenabled', true);
            if (!empty($dataawal['registrasi']['norec_pd'])) {
                $registrationQuery->where('norec', $dataawal['registrasi']['norec_pd']);
            } else {
                $registrationQuery->where('noregistrasi', $dataawal['registrasi']['noregistrasi'] ?? '');
            }
            $registrasi = $registrationQuery->first();
            if ($registrasi) {
                $r['noregistrasi'] = $registrasi->noregistrasi;
                $r['norec_pd'] = $registrasi->norec;
            }
        }

        if (!$registrasi) {
            abort(404, 'Data pendaftaran pasien tidak ditemukan.');
        }

        // List collection dengan tampilan landscape
        $collection_landscape = [
            'FormulirCatataPemberianObatKemoterapi',
        ];

        $qrcode2 = '';
        $qrcode3 = '';
        $qrcode4 = '';
        $triageQr = null;
        $tte = '';
        $tte2 = '';
        $tte3 = '';
        $dataQR2 = '';
        $qrcodeAdmission = '';
        if ($collection == 'FormulirBuktiPelayananCanggih' || $collection == 'FormulirKedokteranFisikDanRehabilitasi') {
            $pasien = Pasien::where('id', '=', $registrasi->nocmfk)->first();
            if ($pasien && !empty($pasien->nobpjs)) {
                $qrcode2 = base64_encode(QrCode::format('svg')->size(45)->generate((string) $pasien->nobpjs));
                // $qrcode2 = QrCode::format('svg')->size(45)->generate((string) $pasien->nobpjs);

                // return $qrcode2;
            } elseif ($pasien && !empty($pasien->nocm)) {
                $qrcode2 = base64_encode(QrCode::format('svg')->size(45)->generate((string) $pasien->nocm));
            } else {
                $qrcode2 = '';
            }
        } else {
            $qrcode2 = '';
        }

        $dataEMR2 = '';

        if ($collection == 'RingkasanKeluar') {
            if (isset($r['noregistrasi'])) {
                $data['dpjpcadangan'] = '';
                $asuransi = DB::table('pasiendaftar_t as pd')
                    ->leftjoin('pemakaianasuransi_t as pa', 'pa.noregistrasifk', '=', 'pd.norec')
                    ->select(
                        'pd.norec as norec_pd',
                        'pa.nosep',
                    )
                    ->where('pd.noregistrasi', '=', $r['noregistrasi'])
                    ->first();

                // if(!empty($asuransi->nosep != null)){
                //     $objetoRequest = new \Illuminate\Http\Request();
                //     $objetoRequest['url'] = "SEP/" . $asuransi->nosep;
                //     $objetoRequest['method'] = "GET";
                //     $objetoRequest['data'] = null;
                //     $cariSEP =  $this->bridgingBPJSCtrl->bpjsTools($objetoRequest, true);
                //     $responseSEPVc = json_decode(json_encode($cariSEP, false));
                //     $responseSEP = $responseSEPVc->response;
                //     $data['dpjpcadangan'] = $responseSEP->dpjp->nmDPJP;
                // }



                $dataEMR2 = DB::connection('mongodb')
                    ->table('AsesmenFisioterapi')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR2 = $dataEMR2->orderBy('created_at', 'desc');
                // }

                $dataEMR2 = $dataEMR2->first();

                if (!empty($dataEMR2))
                    $r['emrpasienfk'] = $dataEMR2['emrpasienfk'];
                else
                    $r['emrpasienfk'] = null;
            }
            // start generate parameter kebutuhan save dokumen

            // dd($dataEMR2);
            if ($dataEMR2 != null && ($registrasi->objectruanganlastfk == 215 || $registrasi->objectruanganlastfk == 411)) {
                $data = DB::connection('mongodb')
                    ->table('AsesmenFisioterapi')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $r['emrpasienfk'])
                    ->first();


                if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                    $data = $data->where('id', $r['id']);
                }

                if (!isset($data['keluhanUtama']) || empty($data['keluhanUtama'])) {
                    $fallbackData = DB::connection('mongodb')
                        ->table('RingkasanKeluar')
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->first();

                    // Jika data RingkasanKeluar ditemukan dan memiliki TAKondisiSaatMasuk
                    if ($fallbackData !== null && isset($fallbackData['TAKondisiSaatMasuk'])) {
                        // Gabungkan data: pertahankan semua dari AsesmenFisioterapi, tapi ganti keluhanUtama
                        $data['keluhanUtama'] = $fallbackData['TAKondisiSaatMasuk'];
                    }
                }
                // dd($data);

                // $dataEMR3 = DB::connection('mongodb')
                //     ->table('AsesmenAwalKeperawatanPasienRawatJalanNurse')
                //     ->where('profile.kdprofile', $this->kdProfile)
                //     ->where('statusenabled', true)
                //     ->where('registrasi.noregistrasi', $r['noregistrasi']);

                // // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                // $dataEMR3 = $dataEMR3->orderBy('created_at', 'desc');
                // // }

                // // $dataEMR3 = $dataEMR3->first();
                // if($dataEMR3 == null){
                //     // $dataEMR3 = DB::connection('mongodb')
                //     $dataEMR3 = DB::connection('mongodb')
                //         ->table('RingkasanKeluar')
                //         ->where('profile.kdprofile', $this->kdProfile)
                //         ->where('statusenabled', true)
                //         ->where('registrasi.noregistrasi', $r['noregistrasi']);
                // }
                // $dataEMR3 = $dataEMR3->first();
                $dataEMR3 = DB::connection('mongodb')
                    ->table('AsesmenAwalKeperawatanPasienRawatJalanNurse')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $r['noregistrasi'])
                    ->orderBy('created_at', 'desc')
                    ->first();

                if ($dataEMR3 === null) {
                    $dataEMR3 = DB::connection('mongodb')
                        ->table('RingkasanKeluar')
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->first();
                }

                $dataN = DB::connection('mongodb')
                    ->table('AsesmenAwalKeperawatanPasienRawatJalanNurse')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $dataEMR3['emrpasienfk'])
                    ->first();
                if ($dataN === null) {
                    $dataN = DB::connection('mongodb')
                        ->table('RingkasanKeluar')
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->first();
                }


                $dataEMR4 = DB::connection('mongodb')
                    ->table('CatatanPerkembanganPasienTerintegrasi')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR4 = $dataEMR4->orderBy('created_at', 'desc');
                // }

                $dataEMR4 = $dataEMR4->first();

                if ($dataEMR4 != null) {
                    $dataY = DB::connection('mongodb')
                        ->table('CPPTDetail')
                        // ->where('profile.kdprofile', $this->kdProfile)
                        // ->where('statusenabled', true)
                        ->where('flag', 'perawat')
                        // ->where('ruangan', 'POLI FISIOTERAPI')
                        ->where('emrpasienfk', $dataEMR4['emrpasienfk']);

                    $dataY = $dataY->first();
                }
                // dd($data);
                $data['riwayatkeluar'] = null;
                $data['TADiagnosisPrimer'] = null;
                $data['TAKondisiSaatMasuk'] = $data['keluhanUtama'];
                // $data['TAKondisiSaatMasuk'] = isset($data['TAKondisiSaatMasuk']) ? $data['TAKondisiSaatMasuk'] : $data['keluhanUtama'];
                // if($data['TAKondisiSaatMasuk'] != null){
                //     $data['TAKondisiSaatMasuk'] = $data['TAKondisiSaatMasuk'];
                // }else{
                //     $data['TAKondisiSaatMasuk'] = $data['keluhanUtama'];
                // }
                // $data['anamnesis'] = $dataEMR4 != null ? $dataY['S'] : null ;
                $data['anamnesis'] = $data['keluhanUtama'];
                $data['tekananDarah'] = isset($dataN['tekananDarahObgyn']) ? $dataN['tekananDarahObgyn'] : $dataN['tekananDarah'];
                $data['nadi'] = isset($dataN['nadiObgyn']) ? $dataN['nadiObgyn'] : $dataN['nadi'];
                $data['nafas'] = isset($dataN['nafasObgyn']) ? $dataN['nafasObgyn'] : $dataN['nafas'];
                $data['celcius'] = isset($dataN['celciusObgyn']) ? $dataN['celciusObgyn'] : $dataN['celcius'];
                $data['gcse'] = $dataN['gcse'];
                $data['gcsv'] = $dataN['gcsv'];
                $data['gcsm'] = $dataN['gcsm'];
                $data['riwayatkeluar'] = 'Membaik';
                $data['registrasi']['dokter'] = 'dr. COKORDA GDE BAYU BASKARA PUTRA, Sp.KFR';
                $data['intruksi'] = !empty($data['intervensi']) ? $data['intervensi'] : (!empty($dataY) ? $dataY['P'] : '-');
                $data['pemeriksaanfisik'] = !empty($data['pemeriksaanFisik']) ? $data['pemeriksaanFisik'] : (!empty($dataY) ? $dataY['O'] : '-');
                $data['diagnosisFisioterapi'] = !empty($data['diagnosisFisioterapi']) ? $data['diagnosisFisioterapi'] : (!empty($dataY) ? $dataY['A'] : '-');

                if (isset($responseSEP)) {
                    $data['dpjpcadangan'] = $responseSEP->dpjp->nmDPJP;
                } else {
                    $data['dpjpcadangan'] = '-';
                }
                $data['kesanUmum'] = 1;

            } else {
                // dd('Halo di sini');

                if ($registrasi->objectruanganlastfk != 322) {
                    $dataEMR = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->whereNotNull('dpjpUtama');
                } else {
                    $dataEMR = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi']);
                }

                // ->where('registrasi.objecruanganfk', $registrasi->objectruanganlastfk);

                $dataEMR = $dataEMR->orderBy('registrasi.tglregistrasi', 'asc');

                $dataEMR = $dataEMR->first();

                if (!empty($dataEMR))
                    $r['emrpasienfk'] = $dataEMR['emrpasienfk'];

                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('emrpasienfk', $r['emrpasienfk']);


                if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                    $data = $data->where('id', $r['id']);
                }

                $data = $data->first();

                if ($data != null) {

                    if ($data['TADiagnosisPrimer'] == '') {
                        $dataEMRx = DB::connection('mongodb')
                            ->table('AsesmenMedisRawatJalan')
                            ->where('profile.kdprofile', $this->kdProfile)
                            ->where('statusenabled', true)
                            ->where('registrasi.noregistrasi', $r['noregistrasi']);

                        $dataEMRx = $dataEMRx->orderBy('created_at', 'asc');

                        $dataEMRx = $dataEMRx->first();

                        if (!empty($dataEMRx))
                            $r['emrpasienfk'] = $dataEMRx['emrpasienfk'];

                        $datay = DB::connection('mongodb')
                            ->table('AsesmenMedisRawatJalan')
                            ->where('emrpasienfk', $r['emrpasienfk']);


                        if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                            $datay = $datay->where('id', $r['id']);
                        }

                        $datay = $datay->first();

                        if ($datay != null) {
                            // $data['TADiagnosisPrimer'] = $datay['diagnosaIcd10'];
                            $data['TADiagnosisPrimer'] = $datay['TADiagnosa'];
                        } else {
                            $dataEMRd = DB::connection('mongodb')
                                ->table('CPPTDetail')
                                ->where('nocmfk', $registrasi->nocmfk)
                                ->where('created_at', '>=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 00:00:00')
                                ->where('created_at', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                                ->where('flag', 'dokter')
                                ->where('statusenabled', true);

                            $dataEMRd = $dataEMRd->orderBy('created_at', 'asc');

                            $dataEMRd = $dataEMRd->first();


                            if (!empty($dataEMRd))
                                $r['emrpasienfk'] = $dataEMRd['emrpasienfk'];

                            $datae = DB::connection('mongodb')
                                ->table('CPPTDetail')
                                ->where('emrpasienfk', $r['emrpasienfk'])
                                ->where('flag', 'dokter');


                            if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                                $datae = $datae->where('id', $r['id']);
                            }

                            $datae = $datae->first();

                            if ($datae != null) {
                                $data['TADiagnosisPrimer'] = $datae['A'];
                                $data['intruksi'] = $datae['P'];
                            }
                        }
                    }

                    if ($registrasi->objectruanganlastfk == 245) {
                        $dataEMRa = DB::connection('mongodb')
                            ->table('CatatanKegiatanRadioterapi')
                            ->where('profile.kdprofile', $this->kdProfile)
                            ->where('statusenabled', true)
                            ->where('registrasi.noregistrasi', $r['noregistrasi'])
                            ->whereNotNull('telkananDarah');

                        $dataEMRa = $dataEMRa->orderBy('created_at', 'asc');

                        $dataEMRa = $dataEMRa->first();

                        if (!empty($dataEMRa))
                            $r['emrpasienfk'] = $dataEMRa['emrpasienfk'];

                        $datab = DB::connection('mongodb')
                            ->table('CatatanKegiatanRadioterapi')
                            ->where('emrpasienfk', $r['emrpasienfk']);


                        if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                            $datab = $datab->where('id', $r['id']);
                        }

                        $datab = $datab->first();


                        $dataEMRb = DB::connection('mongodb')
                            ->table('CatatanKegiatanRadioterapi')
                            ->where('profile.kdprofile', $this->kdProfile)
                            ->where('statusenabled', true)
                            ->where('registrasi.noregistrasi', $r['noregistrasi']);

                        $dataEMRb = $dataEMRb->orderBy('created_at', 'desc');

                        $dataEMRb = $dataEMRb->first();

                        if (!empty($dataEMRb))
                            $r['emrpasienfk'] = $dataEMRb['emrpasienfk'];

                        $datac = DB::connection('mongodb')
                            ->table('CatatanKegiatanRadioterapi')
                            ->where('emrpasienfk', $r['emrpasienfk']);


                        if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                            $datac = $datac->where('id', $r['id']);
                        }

                        $datac = $datac->first();

                        $data['tekananDarah'] = !empty($data['tekananDarah']) && $data['tekananDarah'] != '-' ? $data['tekananDarah'] : (!empty($datab['tekananDarah']) ? $datab['tekananDarah'] : '-');
                        $data['nadi'] = !empty($data['nadi']) && $data['nadi'] != '-' ? $data['nadi'] : (!empty($datab['pr']) ? $datab['pr'] : (!empty($datab['nadi']) ? $datab['nadi'] : '-'));
                        $data['nafas'] = !empty($data['nafas']) && $data['nafas'] != '-' ? $data['nafas'] : (!empty($datab['rr']) ? $datab['rr'] : (!empty($datab['nafas']) ? $datab['nafas'] : '-'));
                        $data['celcius'] = !empty($data['celcius']) && $data['celcius'] != '-' ? $data['celcius'] : (!empty($datab['suhu']) ? $datab['suhu'] : (!empty($datab['celcius']) ? $datab['celcius'] : '-'));
                        $data['gcse'] = !empty($data['gcse']) && $data['gcse'] != '-' ? $data['gcse'] : (!empty($datab['gcse']) ? $datab['gcse'] : '-');
                        $data['gcsv'] = !empty($data['gcsv']) && $data['gcsv'] != '-' ? $data['gcsv'] : (!empty($datab['gcsv']) ? $datab['gcsv'] : '-');
                        $data['gcsm'] = !empty($data['gcsm']) && $data['gcsm'] != '-' ? $data['gcsm'] : (!empty($datab['gcsm']) ? $datab['gcsm'] : '-');
                        $data['intruksi'] = !empty($data['intruksi']) && $data['intruksi'] != '-' ? $data['intruksi'] : (!empty($data['intruksi']) ? ($data['intruksi'] != '-' ? $data['intruksi'] : $datac['details'][0]['tindakan']) : $datac['details'][0]['tindakan']);
                    }
                }

                $data['diagnosisFisioterapi'] = null;
                $data['keluhanUtama'] = !empty($data['TAKondisiSaatMasuk']) ? $data['TAKondisiSaatMasuk'] : null;
                if (isset($responseSEP)) {
                    $data['dpjpcadangan'] = $responseSEP->dpjp->nmDPJP;
                } else {
                    $data['dpjpcadangan'] = '-';
                }


                if ($dataEMR == null) {
                    $dataEMR = DB::connection('mongodb')
                        ->table('CPPTDetail')
                        ->where('nocmfk', $registrasi->nocmfk)
                        ->where('created_at', '>=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 00:00:00')
                        ->where('created_at', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                        ->where('statusenabled', true);

                    if ($registrasi->objectruanganlastfk == 215 || $registrasi->objectruanganlastfk == 411) {
                        $dataEMR = $dataEMR->where('flag', 'perawat');
                    } else {
                        $dataEMR = $dataEMR->where('flag', 'dokter');
                    }

                    $dataEMR = $dataEMR->orderBy('created_at', 'asc');

                    $dataEMR = $dataEMR->first();


                    if (!empty($dataEMR))
                        $r['emrpasienfk'] = $dataEMR['emrpasienfk'];

                    $data = DB::connection('mongodb')
                        ->table('CPPTDetail')
                        ->where('emrpasienfk', $r['emrpasienfk']);

                    if ($registrasi->objectruanganlastfk == 215 || $registrasi->objectruanganlastfk == 411) {
                        $data = $data->where('flag', 'perawat');
                    } else {
                        $data = $data->where('flag', 'dokter');
                    }

                    if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                        $data = $data->where('id', $r['id']);
                    }

                    $data = $data->first();

                    $dataN = DB::connection('mongodb')
                        ->table('CatatanPerkembanganPasienTerintegrasi')
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $data['emrpasienfk']);

                    $dataN = $dataN->first();

                    // dd($dataN);

                    $pasien = Pasien::where('id', '=', $registrasi->nocmfk)->first();
                    $dokter = DB::table('pasiendaftar_t as pd')
                        ->join('pegawai_m as pg', 'pg.id', '=', 'pd.objectpegawaifk')
                        ->where('noregistrasi', '=', $registrasi->noregistrasi)
                        ->first();


                    $data['diagnosisFisioterapi'] = null;
                    $data['keluhanUtama'] = null;
                    $data['TADiagnosisPrimer'] = $data['A'];
                    $data['registrasi']['namaruangan'] = '-';
                    $data['registrasi']['dokter'] = $dokter->namalengkap;
                    $data['registrasi']['tglregistrasi'] = $registrasi->tglregistrasi;
                    $data['registrasi']['tglpulang'] = $registrasi->tglpulang;
                    $data['pasien']['tgllahir'] = $pasien->tgllahir;
                    if ($pasien->objectjeniskelaminfk == 1) {
                        $data['pasien']['jeniskelamin'] = 'Laki-Laki';
                    } else {
                        $data['pasien']['jeniskelamin'] = 'Perempuan';
                    }
                    $data['pasien']['namapasien'] = $pasien->namapasien;
                    $data['pasien']['nocm'] = $pasien->nocm;
                    $data['riwayatkeluar'] = 'Membaik';
                    $data['anamnesis'] = $data['S'];
                    $data['pemeriksaanfisik'] = $data['O'];
                    $data['intruksi'] = $data['P'];
                    $data['tekananDarah'] = $dataN['tekananDarah'];
                    $data['nadi'] = $dataN['nadi'];
                    $data['nafas'] = $dataN['nafas'];
                    $data['celcius'] = $dataN['celcius'];
                    $data['gcse'] = !empty($dataN['gcse']) ? $dataN['gcse'] : '4';
                    $data['gcsv'] = !empty($dataN['gcsv']) ? $dataN['gcsv'] : '5';
                    $data['gcsm'] = !empty($dataN['gcsm']) ? $dataN['gcsm'] : '6';


                    if (isset($responseSEP)) {
                        $data['dpjpcadangan'] = $responseSEP->dpjp->nmDPJP;
                    } else {
                        $data['dpjpcadangan'] = '-';
                    }


                }
                $dokter = DB::table('pasiendaftar_t as pd')
                    ->join('pegawai_m as pg', 'pg.id', '=', 'pd.objectpegawaifk')
                    ->where('noregistrasi', '=', $registrasi->noregistrasi)
                    ->first();
                if (!empty($dokter)) {
                    $data['registrasi']['dokter'] = $dokter->namalengkap;
                }
                $data['kesanUmum'] = 1;

            }
        } else if ($collection == 'JadwalKunjunganRehabDanFisio') {
            if (isset($r['noregistrasi'])) {
                $dataEMR = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                    ->where('pasien.nocmfk', $registrasi->nocmfk);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->first();

                if (!empty($dataEMR)) {
                    $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                    $r['id'] = $dataEMR['id'];
                } else {
                    $r['emrpasienfk'] = null;
                }

                if ($dataEMR == null) {
                    $dataEMR = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.tglregistrasi', '>', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                        ->where('pasien.nocmfk', $registrasi->nocmfk);

                    // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                    $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                    // }

                    $dataEMR = $dataEMR->first();

                    if (!empty($dataEMR)) {
                        $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                        $r['id'] = $dataEMR['id'];
                    } else {
                        $r['emrpasienfk'] = null;
                    }
                }



                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $r['emrpasienfk']);


                if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                    $data = $data->where('id', $r['id']);
                }

                $data = $data->first();


                $data['registrasi']['tglregistrasi'] = $registrasi->tglregistrasi;


                // dd($registrasi);

            }
        } else if ($collection == 'PenjadwalanRadioterapi') {
            if (isset($r['noregistrasi'])) {

                if (date('Y-m-d', strtotime($registrasi->tglregistrasi)) >= '2025-01-23') {
                    $dataEMR = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        // ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)).' 23:59:59')
                        ->where('pasien.nocmfk', $registrasi->nocmfk)
                        ->where('created_at', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59');

                    // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                    $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                    // }

                    $dataEMR = $dataEMR->first();

                    // dd($dataEMR);

                    if (!empty($dataEMR)) {
                        $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                        $r['id'] = $dataEMR['id'];
                    } else {
                        $r['emrpasienfk'] = null;
                    }

                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $r['emrpasienfk']);


                    if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                        $data = $data->where('id', $r['id']);
                    }

                    $data = $data->first();

                    $data['registrasi']['tglregistrasi'] = $registrasi->tglregistrasi;
                }

                // dd($registrasi);

            }
        } else if ($collection == 'LembarHasilTindakanUjiFungsiProsedurKFR') {
            if (isset($r['noregistrasi'])) {
                $dataEMR = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                    ->where('pasien.nocmfk', $registrasi->nocmfk);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->first();

                if (!empty($dataEMR)) {
                    $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                    $r['id'] = $dataEMR['id'];
                } else {
                    $r['emrpasienfk'] = null;
                }
            }

            // dd($r['emrpasienfk']);

            $data = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('emrpasienfk', $r['emrpasienfk']);


            if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                $data = $data->where('id', $r['id']);
            }

            $data = $data->first();
        } else if ($collection == 'LembarHasilTindakanUjiFungsiRehabilitasiMedik') {
            if (isset($r['noregistrasi'])) {

                $dataEMR = DB::connection('mongodb')
                    ->table('LembarHasilTindakanUjiFungsiProsedurKFR')
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                    ->where('pasien.nocmfk', $registrasi->nocmfk);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->first();

                if ($dataEMR == null) {
                    $dataEMR = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                        ->where('pasien.nocmfk', $registrasi->nocmfk);

                    // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                    $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                    // }

                    $dataEMR = $dataEMR->first();

                    if (!empty($dataEMR)) {
                        $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                        $r['id'] = $dataEMR['id'];
                    } else {
                        $r['emrpasienfk'] = null;
                    }

                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $r['emrpasienfk']);


                    if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                        $data = $data->where('id', $r['id']);
                    }

                    $data = $data->first();
                }


            }

            // dd($r['emrpasienfk']);
        } else if ($collection == 'FormulirKedokteranFisikDanRehabilitasi') {
            if (isset($r['noregistrasi'])) {
                $dataEMR = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.tglregistrasi', '<=', date('Y-m-d', strtotime($registrasi->tglregistrasi)) . ' 23:59:59')
                    ->where('pasien.nocmfk', $registrasi->nocmfk);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->first();

                // dd($dataEMR);


                if (!empty($dataEMR)) {
                    $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                    $r['id'] = $dataEMR['id'];
                } else {
                    $r['emrpasienfk'] = null;
                }
            }

            // dd($r['emrpasienfk']);

            $data = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('emrpasienfk', $r['emrpasienfk']);


            if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                $data = $data->where('id', $r['id']);
            }

            $data = $data->first();
        } else if ($collection == 'laporanOperasi') {
            if (isset($r['noregistrasi'])) {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->whereNull('namatemplate')
                    ->where('registrasi.noregistrasi', $r['noregistrasi'])
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($data as $key => $dat) {
                    $halaman = $key + 1;

                    $dat['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 50)
                        ->where('noregistrasi', $r['noregistrasi'])
                        ->where('halaman', $halaman)
                        ->get();

                    $data[$key] = $dat;
                }

            } else {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->whereNull('namatemplate')
                    ->where('emrpasienfk', $r['emrpasienfk'])
                    ->orderBy('created_at', 'asc')
                    ->get();
                foreach ($data as $key => $dt) {
                    $halaman = $key + 1;

                    $dt['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 50)
                        ->where('noregistrasi', $data[0]['registrasi']['noregistrasi'])
                        ->where('halaman', $halaman)
                        ->get();

                    $data[$key] = $dt;
                }
            }

            if (count($data) == 0) {
                echo '
                    <script language="javascript">
                        window.alert("Tidak ada data.");
                        window.close()
                    </script>';
                die;
            }

            $profile = $this->profile();
            // The Mongo collection is lower-camel-case, while the Blade filename
            // is capitalized on Linux filesystems.
            $blade = $collection === 'laporanOperasi'
                ? 'report.emr.LaporanOperasi'
                : 'report.emr.' . $collection;
            $pdf = App::make('dompdf.wrapper');
            if ($monochrome) {
                $pdf->setOptions(['isRemoteEnabled' => false]);
            }
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadView($blade, [
                'profile' => $profile,
                'pasien' => $data[0]['pasien'],
                'registrasi' => $data[0]['registrasi'],
                'data' => $data,
                'monochrome' => $monochrome,
            ]);
            return $combinedPdf ? $pdf : $pdf->stream();
        } else {
            if (isset($r['noregistrasi'])) {
                $dataEMR = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->first();

                if (!empty($dataEMR))
                    $r['emrpasienfk'] = $dataEMR['emrpasienfk'];
                else
                    $r['emrpasienfk'] = null;
            }

            // dd($r['emrpasienfk']);

            if ($r['emrpasienfk'] != null) {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $r['emrpasienfk']);


                if (isset($r['id']) && $r['id'] != '' && $r['id'] != null && $r['id'] != 'null') {
                    $data = $data->where('id', $r['id']);
                }

                $data = $data->first();

                if (isset($r['emrid']) && $r['emrid'] != 'null' && $r['emrid'] != null) {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('id', $r['emrid']);

                    $data = $data->first();
                }
            } else {
                $data = null;
            }
        }
        if ($collection == 'AsesmenAwalMedisGawatDarurat') {
            $dataQuery = DB::connection('mongodb')
                ->table('AsesmenAwalMedisGawatDarurat')
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('registrasi.noregistrasi', $r['noregistrasi']);
            if (isset($r['id']) && $r['id'] !== '' && $r['id'] !== 'null') {
                $dataQuery->where('id', $r['id']);
            } else {
                $dataQuery->orderBy('created_at', 'desc');
            }
            $data = $dataQuery->first();
            $dataDOOD = DB::table('antrianpasiendiperiksa_t as apd')
                ->join('pasiendaftar_t as pd', 'apd.noregistrasifk', '=', 'pd.norec')
                ->leftjoin('pegawai_m as dod', 'pd.objectpegawaifk_dod', '=', 'dod.id')
                ->select(
                    'dod.namalengkap as dod',
                )
                ->where('pd.noregistrasi', '=', $r['noregistrasi'])
                ->first();

            // $data['registrasi']['dokter'] = $dataDOOD['dod'];
            $data['registrasi']['dokter'] = $dataDOOD ? $dataDOOD->dod : null;
        }

        if ($collection == 'CatatanPerkembanganPasienTerintegrasi') {
            $cppt = DB::connection('mongodb')
                ->table('CPPTDetail')
                // ->where('norec_pd', $r['norec_pd'])
                // ->where('nocmfk', $nocmfk)
                ->where('kdprofile', $this->kdProfile)
                ->where('statusenabled', true);
            if (isset($r['from']) && $r['from'] == 'CPPT') {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('pasien.nocmfk', $r['nocmfk'])
                    ->first();

                if (isset($r['emrpasienfk']) && $r['emrpasienfk'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'false') {
                    $cppt = $cppt->where('emrpasienfk', '=', $r['emrpasienfk']);
                }
                if (isset($r['norec_pd']) && $r['norec_pd'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'false') {
                    $cppt = $cppt->where('norec_pd', '=', $r['norec_pd']);
                }
                if (isset($r['nocmfk']) && $r['nocmfk'] != '' && isset($r['allPeriode']) && $r['allPeriode'] == 'true') {
                    $cppt = $cppt->where('nocmfk', '=', $r['nocmfk']);
                }
            } else {
                if (isset($r['emrpasienfk']) && $r['emrpasienfk'] != '') {
                    $cppt = $cppt->where('emrpasienfk', '=', $r['emrpasienfk']);
                }
                if (isset($r['norec_pd']) && $r['norec_pd'] != '') {
                    $cppt = $cppt->where('norec_pd', '=', $r['norec_pd']);
                }
            }
            if (isset($r['flag']) && $r['flag'] != '') {
                $flag = '';
                switch ($r['flag']) {
                    case 'dokter':
                        $flag = 'dokter';
                        break;
                    case 'perawat':
                        $flag = 'perawat';
                        break;
                    case 'fisiotherapy':
                        $flag = 'perawat';
                        break;
                    case 'kebidanan':
                        $flag = 'perawat';
                        break;
                    default:
                        $flag = 'semua';
                        break;
                }
                if ($flag != 'semua') {
                    $cppt = $cppt->where('flag', '=', $flag);
                }
            }
            $cppt = $cppt->get();
            $data['details'] = $cppt;
            if ($data['details']->isEmpty()) {
                echo '
                    <script language="javascript">
                        window.alert("Tidak ada data.");
                        window.close()
                    </script>';
                die;
            }
        }

        if($collection == 'SuratKeteranganGawatDarurat'){
            $data = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('registrasi.noregistrasi', $r['noregistrasi'])
                ->first();

            $SEP_DATE = DB::table('pemakaianasuransi_t as pa')
                ->select('pa.tglsep')
                ->where('pa.noregistrasifk', $data['registrasi']['norec_pd'])
                ->first();
            $data['tanggal'] = $SEP_DATE->tglsep;

        }
        if ($collection == 'SuratPermintaanDirawat') {
            $dataQuery = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('registrasi.noregistrasi', $r['noregistrasi']);
            if (isset($r['id']) && $r['id'] !== '' && $r['id'] !== 'null') {
                $dataQuery->where('id', $r['id']);
            } else {
                $dataQuery->orderBy('created_at', 'desc');
            }
            $data = $dataQuery->first();

            // Billing prints PasienDaftar.tglregistrasi as Tgl Masuk. Align only
            // this in-memory report payload with that date; never update the
            // stored MongoDB SPRI document during printing.
            $billingEntryTimestamp = !empty($registrasi->tglregistrasi)
                ? strtotime($registrasi->tglregistrasi)
                : false;
            if (!empty($data) && $billingEntryTimestamp !== false) {
                $billingEntryDate = date('Y-m-d', $billingEntryTimestamp);
                foreach (['tanggalTindakan', 'tanggalRawatInap', 'tanggal', 'tanggalAdmission', 'tglPembuatan'] as $dateField) {
                    $data[$dateField] = $billingEntryDate;
                }
            }
        }
        if (empty($data)) {
            echo '
            <script language="javascript">
                window.alert("Tidak ada data.");
                window.close()
            </script>';
            die;
        }
        if ($collection === 'TriagePasienIGD') {
            $triageStaff = $data['CBPetugas'] ?? '';
            if (is_array($triageStaff)) {
                $triageStaff = $triageStaff['label'] ?? '';
            } elseif (is_object($triageStaff)) {
                $triageStaff = $triageStaff->label ?? '';
            }
            $triageStaff = is_scalar($triageStaff) ? trim((string) $triageStaff) : '';

            if ($triageStaff !== '') {
                $triageQrCode = new Png($triageStaff);
                $triageQrCode->setMargin(2);
                $triageQrCode->setSize(100);
                $triageQrCode->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
                $triageQr = base64_encode((new PngWriter())->write($triageQrCode)->getString());
            }
        }

        // if($collection = 'AsesmenAwalMedisGawatDarurat'){
        //     $dataAsmedIGD = DB::connection('mongodb')
        //         ->table('AsesmenAwalMedisGawatDarurat')
        //         ->where('profile.kdprofile', $this->kdProfile)
        //         ->where('statusenabled', true)
        //         ->where('registrasi.noregistrasi', $r['noregistrasi'])
        //         ->first();
        //     $dataDOOD = DB::table('antrianpasiendiperiksa_t as apd')
        //     ->join('pasiendaftar_t as pd', 'apd.noregistrasifk', '=', 'pd.norec')
        //     ->leftjoin('pegawai_m as dod', 'pd.objectpegawaifk_dod', '=', 'dod.id')
        //     ->select(
        //         'dod.namalengkap as dod',
        //     )
        //     ->where('pd.noregistrasi', '=', $r['noregistrasi'])
        //     ->first();

        //     // $data['registrasi']['dokter'] = $dataDOOD['dod'];
        //     $data['registrasi']['dokter'] = $dataDOOD->dod;
        // }

        // Resume Medis stores a registration snapshot in Mongo, but saveEMR() deliberately
        // leaves that snapshot untouched on edits. Use the current SQL registration for
        // dates so the printout reflects the same registration record as billing.
        if ($collection === 'resumeMedis' && !empty($data) && !empty($registrasi)) {
            $data = ResumeMedisReportData::withAuthoritativeRegistrationDates($data, $registrasi);

            // Procedures are stored in normalized SQL tables as well as in the
            // resume snapshot. Merge SQL rows every time so a stale/incomplete
            // Mongo detail row cannot hide a database action such as "Eksisi".
            // Scope to this registration/profile and use the detail row's direct APD
            // reference, as the other diagnosis reports do. Some legacy rows have a
            // valid detail-to-APD link but an incomplete DTP parent relationship.
            $procedureQuery = DB::table('pasiendaftar_t as pd')
                ->join('antrianpasiendiperiksa_t as apd', 'apd.noregistrasifk', '=', 'pd.norec')
                ->join('detaildiagnosatindakanpasien_t as ddt', 'ddt.noregistrasifk', '=', 'apd.norec')
                ->leftJoin('diagnosatindakan_m as dt', 'dt.id', '=', 'ddt.objectdiagnosatindakanfk')
                ->leftJoin('diagnosatindakan_m as dt_rm', 'dt_rm.id', '=', 'ddt.objectdiagnosatindakanrmfk')
                ->leftJoin('diagnosatindakan_m as dt_klaim', 'dt_klaim.id', '=', 'ddt.objectdiagnosatindakanklaimfk')
                ->select(
                    'ddt.keterangantindakan',
                    DB::raw('COALESCE(dt.kddiagnosatindakan, dt_rm.kddiagnosatindakan, dt_klaim.kddiagnosatindakan) as kddiagnosatindakan'),
                    DB::raw('COALESCE(dt.namadiagnosatindakan, dt_rm.namadiagnosatindakan, dt_klaim.namadiagnosatindakan) as namadiagnosatindakan')
                )
                ->where('pd.norec', $registrasi->norec)
                ->where('pd.kdprofile', $this->kdProfile);

            // The hospitalization can span multiple APD/room rows. Include every
            // procedure attached to this exact registration, not only the one APD
            // cached in an older Mongo resume snapshot.
            $procedureRows = $procedureQuery
                ->orderBy('ddt.tglinputdiagnosa', 'asc')
                ->get();

            $data['detailTindakan'] = ResumeMedisReportData::mergeProcedureRows(
                $data['detailTindakan'] ?? [],
                $procedureRows
            );
        }

        if ($collection === 'resumeMedis' && !empty($data)) {
            $resumeDoctorName = data_get($data, 'registrasi.dokter', '');
            $resumeDoctorName = is_scalar($resumeDoctorName) ? trim((string) $resumeDoctorName) : '';
            $resumeDoctorId = isset($registrasi) && is_object($registrasi)
                ? ($registrasi->objectpegawaifk ?? null)
                : null;
            if (empty($resumeDoctorId)) {
                $resumeDoctorId = data_get($data, 'registrasi.objectpegawaifk');
            }
            $resumeDoctorSignatureSource = null;

            try {
                if (is_numeric($resumeDoctorId) && (int) $resumeDoctorId > 0) {
                    $doctorSignatureRecord = DB::connection('mongodb')
                        ->table('TandaTangan')
                        ->where('pegawaifk', (int) $resumeDoctorId)
                        ->where('statusenabled', true)
                        ->where('kdprofile', (int) $this->kdProfile)
                        ->first();
                    $resumeDoctorSignatureSource = data_get($doctorSignatureRecord, 'ttd');
                }

                if ((!is_string($resumeDoctorSignatureSource) || trim($resumeDoctorSignatureSource) === '')
                    && $resumeDoctorName !== '') {
                    $doctorSignatureRecord = DB::connection('mongodb')
                        ->table('TandaTangan')
                        ->where('namaLengkap', $resumeDoctorName)
                        ->where('statusenabled', true)
                        ->where('kdprofile', (int) $this->kdProfile)
                        ->first();
                    $resumeDoctorSignatureSource = data_get($doctorSignatureRecord, 'ttd');
                }
            } catch (\Throwable $exception) {
                // Keep the resume printable when the optional signature store is unavailable.
            }

            if (!is_string($resumeDoctorSignatureSource) || trim($resumeDoctorSignatureSource) === '') {
                $resumeDoctorSignatureSource = data_get($data, 'TTDDokter');
            }
            // Resume memakai tanda tangan acak dari 100 variasi milik dokter
            // yang bersangkutan (pool public/img/doctor-signatures-v2). Bila
            // dokter tidak ada dalam pool, dipakai tanda tangan aslinya
            // (store TandaTangan / TTDDokter / scan standar) sebagai fallback.
            $resumeDoctorSignatureImage = DoctorSignatureVariantImage::forName($resumeDoctorName);
            $usingResumeSignatureVariant = !empty($resumeDoctorSignatureImage);

            if (empty($resumeDoctorSignatureImage)) {
                $resumeDoctorSignatureImage = $this->embedResumeDoctorSignature(
                    $resumeDoctorSignatureSource,
                    $resumeDoctorName
                );
            }
            if (!empty($resumeDoctorSignatureImage)) {
                $resumeDoctorSignaturePlacement = $usingResumeSignatureVariant
                    ? $this->randomResumeDoctorSignaturePlacementOnQr($resumeDoctorSignatureImage, $resumeDoctorName)
                    : $this->randomResumeDoctorSignaturePlacement($resumeDoctorSignatureImage);
            }
        }

        // BEST PRACTICE nya masuk DB, shorted hasil ErrorCorrection buat QRCode nya,
        // Simple IO ga support 1000 char

        $dataQR = [
            "nocm" => isset($data['pasien']['nocm']) ? $data['pasien']['nocm'] : '',
            // "namaruangan" => isset($data['registrasi']['namaruangan']) ? $data['registrasi']['namaruangan'] : '',
            "namaruangan" => $data['registrasi']['namaruangan'],
            "dpjp" => $data['registrasi']['dokter'],
            // "tglberkunjung" => isset(date($data['registrasi']['tglregistrasi'])) ? date("Y-m-d", strtotime($data['registrasi']['tglregistrasi'])) : '',
            "tglberkunjung" => date("Y-m-d", strtotime($data['registrasi']['tglregistrasi'])),
            "tglpulang" => date("Y-m-d", strtotime($data['registrasi']['tglpulang'])),
            // "tglpulang" => isset(($data['registrasi']['tglpulang'])) ? date("Y-m-d", strtotime($data['registrasi']['tglpulang'])) : '',
            "created_at" => date("Y-m-d", strtotime($data['created_at'])),
            // "created_at" => isset(($data['created_at'])) ? date("Y-m-d", strtotime($data['created_at'])) : '',
            "type" => $collection,
        ];
        // $dataQR = [
        //     "nocm" => isset($data['pasien']['nocm']) ? $data['pasien']['nocm'] : '',
        //     "namaruangan" => isset($data['registrasi']['namaruangan']) ? $data['registrasi']['namaruangan'] : '',
        //     "dpjp" => $data['registrasi']['dokter'],
        //     "tglberkunjung" => isset($data['registrasi']['tglregistrasi']) ? date("Y-m-d", strtotime($data['registrasi']['tglregistrasi'])) : '',
        //     "tglpulang" => isset($data['registrasi']['tglpulang']) ? date("Y-m-d", strtotime($data['registrasi']['tglpulang'])) : '',
        //     "created_at" => isset($data['created_at']) ? date("Y-m-d", strtotime($data['created_at'])) : '',
        //     "type" => $collection,
        // ];

        $stringQR = $collection . ';' . $data['_id'];
        // $stringQR = $collection . ';' . (isset($data['_id']) ? $data['_id'] : '');


        $encryptQR = base64_encode($stringQR);
        // return $encryptQR;

        // Prevent link to encoded
        $iswna = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        $pasien = $dataQR;
        $pasien['tte'] = route('dokumen.signature') . '?key=' . $encryptQR . '&a=' . $iswna;

        $pasien['tglkontrol'] = isset($data['tglperjanjian']) ? date('d', strtotime($data['tglperjanjian'])) . ' ' . $this->dateLocalID('F ', $data['tglperjanjian']) . ' ' . date('Y', strtotime($data['tglperjanjian'])) : '';
        $pasien['dateNow'] = date('d') . ' ' . $this->dateLocalID('F ', date('Y-m-d')) . ' ' . date('Y');
        $pasien["tgllahir"] = $data['pasien']['tgllahir'];
        // $pasien["tgllahir"] = isset($data['pasien']['tgllahir']) ? $data['pasien']['tgllahir'] : '';
        $pasien["jeniskelamin"] = $data['pasien']['jeniskelamin'];
        // $pasien["jeniskelamin"] = isset($data['pasien']['jeniskelamin']) ? $data['pasien']['jeniskelamin'] : '';
        $pasien['namapasien'] = $data['pasien']['namapasien'];
        // $pasien['namapasien'] = isset($data['pasien']['namapasien']) ? $data['pasien']['namapasien'] : '';
        // return $pasien;
        $sonograph = [];
        $qrcodeSono = null;

        if (isset($data['sonographer']) && is_array($data['sonographer']) && array_key_exists('label', $data['sonographer'])) {
            $sonograph = [
                'ttdSono' => $data['sonographer']['label'],
            ];
            $qrcodeSono = base64_encode(QrCode::format('svg')->size(75)->generate($sonograph['ttdSono']));
        } else {
            $qrcodeSono = null;
        }
        $canvasPNG = new Png($pasien['tte']);
        $canvasPNG->setMargin(5);
        $canvasPNG->setSize($collection === 'resumeMedis' ? 140 : 130);

        $canvasPNG->setErrorCorrectionLevel($collection === 'resumeMedis'
            ? new ErrorCorrectionLevelHigh
            : new ErrorCorrectionLevelLow);
        $writer = new PngWriter();
        $resultBarcode = $writer->write($canvasPNG);

        // Encode to base64 for display
        $qrcode = base64_encode($resultBarcode->getString());
        // return $base64QrCode;
        // return str_replace('=','',$pasien['tte']);
        // return QrCode::format('png')->generate("http://rsudbali.local/ejasdgjkadhjasgdasgjdjkasajskdhkasjdhjaskhdjkahkjadhasdkjashdasjkhdkjashdkjashdjkashdkjashdjkashdkjahsjdkhaskjdhasjkdhaskjdhasjkhdkjashdjaskhdasgdasgas");
        // $qrcode = base64_encode(QrCode::format('svg')->size(75)->generate($pasien['tte']));
        // return $pasien;
        $identitas = $pasien;
        $profile = $this->profile();
        $header_use = "head-emr";
        if (\View::exists('report.emr.' . $collection)) {
            $blade = 'report.emr.' . $collection;
        } else {
            $blade = 'report.emr.FormulirDokterPenanggungJawabPelayananDef';
        }
        $listEMR_Get_ExternalData = [
            'SuratKeteranganSakit',
            'SuratKeteranganSehat',
            'SuratKeteranganDiagnosa',
            'SuratKeteranganSehatJiwa',
            'SuratKeteranganNarkoba',
            'SuratKeteranganHasilPemeriksaanMata',
            'HasilPemeriksaanMCU',
            'MedicalReport',
            'HasilPemeriksaanSpirometri',
            'SuratKeteranganRekomendasiPsikologi',
            'SuratKeteranganDisabilitas',
            'HasilPemeriksaanBodyplethy',
            'HasilPemeriksaanDLCOBodyplethy',
            'SuratKeteranganDalamMasaPerawatan',
            'SuratKeteranganGawatDarurat',
            'SuratPermintaanDirawat',
            'SuratKeteranganDirawat',
            'TransThoracaEchoBayi',
            'OnBoardMeeting',
            'LembarHasilTindakanUjiFungsiProsedurKFR',
            'SuratKeteranganSehatParu',
            'FormulirBuktiPelayananCanggih',
            'FormulirCatataPemberianObatKemoterapi'
        ];

        $cekWargaNegaraWNA = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        if ($r['pdf'] == 'true') {

            if ($collection == "CatatanInformasidanEdukasiTerintegrasi") {
                $data['resmetode'] = $this->getMetodeEdukasi();
            } else if (in_array($collection, $listEMR_Get_ExternalData)) {
                $reportDisplay = $this->legalityCheck($data, 1);
                $reportDisplay2 = $this->legalityCheck($data, 2);

                if (isset($reportDisplay)) {
                    $data['nip'] = DB::table('pegawai_m')
                        ->select('nip')
                        ->where('namaexternal', 'DOKTER')
                        ->where('namalengkap', $reportDisplay)
                        ->first();

                    $data['nip2'] = DB::table('pegawai_m')
                        ->select('nip')
                        ->where('namaexternal', 'DOKTER')
                        ->where('namalengkap', $reportDisplay2)
                        ->first();

                    $data['nosip'] = DB::table('pegawai_m')
                        ->select('nosip')
                        ->where('namaexternal', 'DOKTER')
                        ->where('namalengkap', $reportDisplay)
                        ->first();

                    $data['noskp'] = DB::table('pegawai_m')
                        ->select('noskp')
                        ->where('namaexternal', 'DOKTER')
                        ->where('namalengkap', $reportDisplay)
                        ->first();

                    $data['nosippk'] = DB::table('pegawai_m')
                        ->select('nosippk')
                        ->where('namaexternal', 'PSIKOLOG KLINIS AHLI PERTAMA')
                        ->where('namalengkap', $reportDisplay)
                        ->first();

                    $data['nipppk'] = DB::table('pegawai_m')
                        ->select('nipppk')
                        ->where('namaexternal', 'DOKTER')
                        ->where('namalengkap', $reportDisplay)
                        ->first();
                } else {
                    $data['nip'] = null;
                    $data['nip2'] = null;
                    $data['nosip'] = null;
                    $data['noskp'] = null;
                    $data['nosippk'] = null;
                    $data['nipppk'] = null;
                }
            }

            if (isset($r['r_penunjang'])) {
                $data['r_penunjang'] = $r['r_penunjang'];
            }

            if (isset($data) && !isset($data['TAKondisiSaatMasuk']) || $data['TAKondisiSaatMasuk'] == "") {
                $data['TAKondisiSaatMasuk'] = $data['anamnesis'] ?? '';
            }

            if ($collection == 'PencampuranSediaanKemoterapi') {
                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper([0, 0, 700, 1000], 'landscape');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono
                ]);
                return $pdf->stream();
            } else if ($collection == 'SuratPermintaanDirawat') {
                $admissionName = trim((string) ($data['user_input']['namalengkap'] ?? ''));
                $admissionQrCode = new Png($admissionName !== '' ? $admissionName : '-');
                $admissionQrCode->setMargin(5);
                $admissionQrCode->setSize(130);
                $admissionQrCode->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
                $admissionQrWriter = new PngWriter();
                $qrcodeAdmission = base64_encode($admissionQrWriter->write($admissionQrCode)->getString());

                $data['tgllahir'] = DB::table('pasien_m')
                    ->select('tgllahir')
                    ->where('nocm', $data['pasien']['nocm'])
                    ->first();

                // $data['nosep'] = DB::table('pemakaianasuransi_t')
                // ->select('nosep')
                // ->where('noregistrasifk',  $data['registrasi']['norec_pd'])
                // ->first();

                $doctorName = is_array($data['DDDokter'] ?? null)
                    ? ($data['DDDokter']['label'] ?? '')
                    : '';
                $doctorSignaturePath = DoctorSignatureImage::forName($doctorName);
                $admissionSignatureRotation = random_int(-20, 20);
                $admissionSignatureScale = random_int(100, 130) / 100;

                $pdf = App::make('dompdf.wrapper');
                if ($monochrome) {
                    $pdf->setOptions(['isRemoteEnabled' => false]);
                }
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'doctorSignaturePath' => $doctorSignaturePath,
                    'admissionSignatureRotation' => $admissionSignatureRotation,
                    'admissionSignatureScale' => $admissionSignatureScale,
                    'admission' => $qrcodeAdmission,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                    'monochrome' => $monochrome,
                ]);
                return $combinedPdf ? $pdf : $pdf->stream();
            } else if ($collection == 'JadwalKunjunganRehabDanFisio' || $collection == 'PenjadwalanRadioterapi') {
                foreach ($data['details'] as $key => $d) {
                    $stringQR1 = $d['parafDokter']['label'];
                    $stringQR2 = $d['parafPegawai']['label'];
                    $canvasPNG = new Png($stringQR1);
                    $canvasPNG->setSize(120);
                    $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
                    $canvasPNG2 = new Png($stringQR2);
                    $canvasPNG2->setSize(120);
                    $canvasPNG2->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
                    $writer = new PngWriter();
                    $resultBarcode = $writer->write($canvasPNG);
                    $qrcode1 = base64_encode($resultBarcode->getString());
                    $resultBarcode2 = $writer->write($canvasPNG2);
                    $qrcode2 = base64_encode($resultBarcode2->getString());
                    $data['details'][$key]['QR_ParafDokter'] = $qrcode1;
                    $data['details'][$key]['QR_ParafPegawai'] = $qrcode2;
                }

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                ]);
                return $pdf->stream();
            } else if ($collection == 'FormulirKriteriaTrombolisis') {
                $dataQR2 = $this->generateDataQR(
                    $data,
                    'FormulirKriteriaTrombolisis',
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterPelaksana']['label']) ? $data['dokterPelaksana']['label'] : ''],
                    5,
                    130
                );

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono
                ]);
                return $pdf->stream();
            } else if ($collection == 'FormulirKriteriaMasukStrokeCorner') {
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterPemeriksa']['label']) ? $data['dokterPemeriksa']['label'] : ''],
                    5,
                    130
                );

                $dataQR3 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterDPJP']['label']) ? $data['dokterDPJP']['label'] : ''],
                    5,
                    130
                );

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'qrcode2' => $dataQR3['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono
                ]);
                return $pdf->stream();
            } else if ($collection == 'RujukanPasien') {
                // The referral template is always rendered in monochrome, including standalone prints.
                $monochrome = true;
                $referralDoctor = data_get($data, 'dokterYangMerawat');
                $referralDoctorName = is_array($referralDoctor)
                    ? ($referralDoctor['label'] ?? '')
                    : (is_object($referralDoctor) ? ($referralDoctor->label ?? '') : '');
                $referralDoctorId = is_array($referralDoctor)
                    ? ($referralDoctor['value'] ?? $referralDoctor['id'] ?? null)
                    : (is_object($referralDoctor) ? ($referralDoctor->value ?? $referralDoctor->id ?? null) : null);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => $referralDoctorName],
                    5,
                    130
                );

                // Dr. Yanuar and Dr. Peri Hidayat use their configured bundled aliases.
                // Other doctors use their registered master signature first, then a saved or bundled image.
                $referralSignatureAlias = DoctorSignatureImage::referralAliasFor($referralDoctorName);
                $signatureDoctorName = $referralSignatureAlias ?: $referralDoctorName;
                $doctorSignatureSource = $referralSignatureAlias !== null
                    ? DoctorSignatureImage::forName($signatureDoctorName)
                    : null;
                try {
                    if ($referralSignatureAlias === null
                        && is_numeric($referralDoctorId)
                        && (int) $referralDoctorId > 0) {
                        $doctorSignatureRecord = DB::connection('mongodb')
                            ->table('TandaTangan')
                            ->where('pegawaifk', (int) $referralDoctorId)
                            ->where('statusenabled', true)
                            ->where('kdprofile', (int) $this->kdProfile)
                            ->first();
                        $doctorSignatureSource = data_get($doctorSignatureRecord, 'ttd');
                    }

                    if ((!is_string($doctorSignatureSource) || trim($doctorSignatureSource) === '')
                        && is_string($signatureDoctorName)
                        && trim($signatureDoctorName) !== '') {
                        $signatureByName = DB::connection('mongodb')
                            ->table('TandaTangan')
                            ->where('namaLengkap', trim($signatureDoctorName))
                            ->where('statusenabled', true)
                            ->where('kdprofile', (int) $this->kdProfile)
                            ->first();
                        $doctorSignatureSource = data_get($signatureByName, 'ttd');
                    }
                } catch (\Throwable $exception) {
                    // Keep the report printable if MongoDB signature storage is unavailable.
                    $doctorSignatureSource = null;
                }

                if (!is_string($doctorSignatureSource) || trim($doctorSignatureSource) === '') {
                    $savedDoctorSignature = $referralSignatureAlias === null
                        ? data_get($data, 'TTDDokter')
                        : null;
                    $doctorSignatureSource = is_string($savedDoctorSignature) && trim($savedDoctorSignature) !== ''
                        ? $savedDoctorSignature
                        : DoctorSignatureImage::forName($signatureDoctorName);
                }

                if (DoctorSignatureImage::isSalinanRandomPoolEnabled()) {
                    $salinanSignaturePath = DoctorSignatureImage::randomSalinanPathForName($signatureDoctorName);
                    if ($salinanSignaturePath !== null) {
                        $doctorSignatureSource = $salinanSignaturePath;
                    }
                }

                $referralSignatureRotation = random_int(-20, 20);
                $referralSignatureScale = random_int(100, 130) / 100;

                $pdf = App::make('dompdf.wrapper');
                $pdf->setOptions(['isRemoteEnabled' => false]);
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'doctorSignatureSource' => $doctorSignatureSource,
                    'referralSignatureRotation' => $referralSignatureRotation,
                    'referralSignatureScale' => $referralSignatureScale,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                    'monochrome' => $monochrome,
                ]);
                return $combinedPdf ? $pdf : $pdf->stream();
            } else if ($collection == 'SuratPemakaianAmbulance') {
                // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature-petugas',
                    ['a' => '0'],
                    ['dpjp' => isset($data['namaPetugasPengirim']['label']) ? $data['namaPetugasPengirim']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );
                $dataQR3 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature-petugas',
                    ['a' => '0'],
                    ['dpjp' => isset($data['namaPetugasPenerima']['label']) ? $data['namaPetugasPenerima']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );
                if (isset($data['KeluargaPasien']) && $data['KeluargaPasien'] != '') {
                    $qrcode3 = base64_encode(QrCode::format('svg')->size(80)->generate($data['KeluargaPasien']));
                }
                if (isset($data['SopirAmbulance']) && $data['SopirAmbulance'] != '') {
                    $qrcode4 = base64_encode(QrCode::format('svg')->size(80)->generate($data['SopirAmbulance']));
                }

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'qrcode2' => $dataQR3['qrcode_base64'],
                    'qrcode3' => $qrcode3 ?? null,
                    'qrcode4' => $qrcode4 ?? null,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                // dd($data);
                return $pdf->stream();
            } else if ($collection == 'AsesmenAwalMedisGawatDarurat') {
                // dd($data);
                // if (isset($data['user_input'])){
                //     $qrcode = base64_encode(QrCode::format('svg')->size(80)->generate($data['user_input']['namalengkap']));
                // }
                if (isset($data['registrasi']['dokter'])) {
                    $qrcode = base64_encode(QrCode::format('svg')->size(80)->generate($data['registrasi']['dokter']));
                }
                // dd($data);
                $pdf = App::make('dompdf.wrapper');
                if ($monochrome) {
                    $pdf->setOptions(['isRemoteEnabled' => false]);
                }
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $qrcode ?? null,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'monochrome' => $monochrome,
                ]);
                // dd($data);
                return $combinedPdf ? $pdf : $pdf->stream();
            } else if ($collection == 'FormulirTransferPasienIntraRS') {
                // // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature-petugas',
                    ['a' => '0'],
                    ['dpjp' => isset($data['disetujuiPerawat']['label']) ? $data['disetujuiPerawat']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );
                if (isset($data['disetujui']) && $data['disetujui'] != '') {
                    $qrcode2 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['disetujui'])) ?? '';
                }
                if (isset($data['diterimaPerawat']['label']) && $data['diterimaPerawat']['label'] != '') {
                    $qrcode3 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['diterimaPerawat']['label'])) ?? '';
                }
                if (isset($data['petugasRegistrasi']) && $data['petugasRegistrasi']['label'] != '') {
                    $qrcode4 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['petugasRegistrasi']['label'])) ?? '';
                }
                $data2 = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $r['emrpasienfk'])
                    ->orderBy('index_tabs')
                    ->get();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'qrcode2' => $qrcode2 ?? null,
                    'qrcode3' => $qrcode3 ?? null,
                    'qrcode4' => $qrcode4 ?? null,
                    'registrasi' => $data['registrasi'],
                    'datas' => $data2,
                ]);
                // // dd($data);
                // return $pdf->stream();
                // $data2 = DB::connection('mongodb')
                //             ->table($collection)
                //             ->where('profile.kdprofile', $this->kdProfile)
                //             ->where('statusenabled', true)
                //             ->where('emrpasienfk', $r['emrpasienfk'])
                //             ->orderBy('index_tabs')
                //             ->get();

                // // Create an array to store all processed data
                // $allData = [];

                // foreach ($data2 as $data) {
                //     $dataQR2 = $this->generateDataQR(
                //         $data,
                //         $collection,
                //         'dokumen.signature-petugas',
                //         ['a' => '0'],
                //         ['dpjp' => isset($data['disetujuiPerawat']['label']) ? $data['disetujuiPerawat']['label'] : $data['registrasi']['dokter']],
                //         5,
                //         130
                //     );

                //     $qrcode2 = null;
                //     $qrcode3 = null;
                //     $qrcode4 = null;

                //     if (isset($data['disetujui']) && $data['disetujui'] != '') {
                //         $qrcode2 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['disetujui'])) ?? '';
                //     }
                //     if (isset($data['diterimaPerawat']['label']) && $data['diterimaPerawat']['label'] != '') {
                //         $qrcode3 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['diterimaPerawat']['label'])) ?? '';
                //     }
                //     if (isset($data['petugasRegistrasi']) && $data['petugasRegistrasi']['label'] != '') {
                //         $qrcode4 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['petugasRegistrasi']['label'])) ?? '';
                //     }

                //     // Store processed data for this record
                //     $allData[] = [
                //         'datas' => $data,
                //         'qrcode' => $dataQR2['qrcode_base64'],
                //         'qrcode2' => $qrcode2,
                //         'qrcode3' => $qrcode3,
                //         'qrcode4' => $qrcode4
                //     ];
                // }

                // // Now you can either:
                // // 1. Generate a single PDF with all records (if your view supports it)
                // // 2. Generate separate PDFs for each record
                // // 3. Return the processed data for other uses

                // // Example for option 1 (single PDF with all data):
                // $pdf = App::make('dompdf.wrapper');
                // $pdf->setPaper('A4', 'portrait');
                // $pdf->loadView($blade, [
                //     'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                //     'profile' => $profile,
                //     'identitas' => $pasien,
                //     'pasien' => $pasien,
                //     'datas' => $allData, // Pass all processed data to the view
                //     'registrasi' => $data2->first()['registrasi'] ?? null // Or you might want to handle this differently
                // ]);

                return $pdf->stream();
            } else if ($collection == 'CatatanPemindahanPasienAntarRS') {
                // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterYangMerawat']['label']) ? $data['dokterYangMerawat']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );
                if (isset($data['namaPJ']) && $data['namaPJ'] != '') {
                    $qrcode2 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['namaPJ'])) ?? '';
                }
                if (isset($data['perawatDiserahkan']['label']) && $data['perawatDiserahkan']['label'] != '') {
                    $qrcode3 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['perawatDiserahkan']['label'])) ?? '';
                }
                if (isset($data['perawatDiterima']['label']) && $data['perawatDiterima']['label'] != '') {
                    $qrcode4 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['perawatDiterima']['label'])) ?? '';
                }
                if (isset($data['wardClerk_dibukukan']['label']) && $data['wardClerk_dibukukan']['label'] != '') {
                    $qrcode5 = base64_encode(QrCode::format('svg')->margin(5)->size(120)->generate($data['wardClerk_dibukukan']['label'])) ?? '';
                }

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'qrcode2' => $qrcode2,
                    'qrcode3' => $qrcode3 ?? '',
                    'qrcode4' => $qrcode4 ?? '',
                    'qrcode5' => $qrcode5 ?? '',
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'SuratKeteranganHamil') {
                // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['DDDokter']['label']) ? $data['DDDokter']['label'] : $data['registrasi']['dokter']],
                    2,
                    100
                );

                $data['nip'] = DB::table('pegawai_m')
                    ->select('nip')
                    ->where('namaexternal', 'DOKTER')
                    ->where('reportdisplay', $data['DDDokter']['label'])
                    ->first();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('F4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'SuratKeteranganGawatDarurat') {


                $data['tgllahir'] = DB::table('pasien_m')
                    ->select('tgllahir')
                    ->where('nocm', $data['pasien']['nocm'])
                    ->first();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PenunjangKhususObgyn') {
                if (isset($r['noregistrasi'])) {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->orderBy('created_at', 'asc')
                        ->first();

                    $dataQR2 = $this->generateDataQR(
                        $data,
                        $collection,
                        'dokumen.signature',
                        ['a' => '0'],
                        ['dpjp' => isset($data['DDDokter']['label']) ? $data['DDDokter']['label'] : $data['registrasi']['dokter']],
                        2,
                        100
                    );

                    $data['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 53)
                        ->where('noregistrasi', $data['registrasi']['noregistrasi'])
                        ->get();

                    // dd($data);
                    $pdf = App::make('dompdf.wrapper');
                    $pdf->setPaper('A4', 'portrait');
                    $pdf->loadView($blade, [
                        'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                        'profile' => $profile,
                        'identitas' => $pasien,
                        'pasien' => $pasien,
                        'qrcode' => $dataQR2['qrcode_base64'],
                        'registrasi' => $data['registrasi'],
                        'data' => $data,
                        'fotopendukung' => $data['fotopendukung'],
                    ]);
                    return $pdf->stream();
                } else {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $r['emrpasienfk'])
                        ->orderBy('created_at', 'asc')
                        ->get();

                    $data['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 53)
                        ->where('noregistrasi', $data['registrasi']['noregistrasi'])
                        ->get();

                }
                dd($data);
                // dd($blade);

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    // 'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'FormMonitoringTranfusiDarah') {
                // dd($data);
                // dd($blade);

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    // 'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'IntervensiDanAsesmenUlangNyeri') {
                // dd($data);
                // dd($blade);

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper([0, 0, 1000, 1500], 'landscape');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    // 'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'KomitePencegahanPengendalianInfeksi') {
                if (isset($r['noregistrasi'])) {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->orderBy('created_at', 'asc')
                        ->first();


                    $data['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 52)
                        ->where('noregistrasi', $data['registrasi']['noregistrasi'])
                        ->get();

                    // dd($data);

                    $pdf = App::make('dompdf.wrapper');
                    $pdf->setPaper([0, 0, 1000, 1500], 'landscape');
                    $pdf->loadView($blade, [
                        'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                        'profile' => $profile,
                        'identitas' => $pasien,
                        'pasien' => $pasien,
                        // 'qrcode' => $dataQR2['qrcode_base64'],
                        'registrasi' => $data['registrasi'],
                        'data' => $data,
                        'fotopendukung' => $data['fotopendukung'],
                    ]);
                    return $pdf->stream();


                } else {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $r['emrpasienfk'])
                        ->orderBy('created_at', 'asc')
                        ->get();

                    $data['fotopendukung'] = EmrDokumen::select('file', 'objectberkaspasien', 'nama')
                        ->where('objectberkaspasien', 52)
                        ->where('noregistrasi', $data['registrasi']['noregistrasi'])
                        ->get();

                }
                // dd($data);
                // dd($blade);

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper([0, 0, 1000, 1500], 'landscape');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    // 'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PerkiraanBiaya') {
                // dd($data);

                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['DokterMeminta']['label']) ? $data['DokterMeminta']['label'] : $data['registrasi']['dokter']],
                    2,
                    80
                );
                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    // 'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PersetujuanTindakanKedokteran' || $collection == 'SuratPenggunaanObatKhususKronis' || $collection == 'FormulirAsuhanKeperawatanDanObservasiPasienHemodialisa' || $collection == 'PersetujuanTindakanKedokteranAnestesi' || $collection == 'PersetujuanTindakanKedokteranMasukRuangIntensif' || $collection == 'PersetujuanTindakanKedokteranPembedahanUmum' || $collection == 'PersetujuanTindakanKedokteranTransfusiDarah' || $collection == 'FormulirTransferPasienIntraRS') {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->whereNull('namatemplate')
                    ->where('emrpasienfk', $r['emrpasienfk'])
                    ->orderBy('index_tabs')
                    ->get();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'pasien' => $pasien,
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PenolakanTindakanKedokteran') {
                $data = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('emrpasienfk', $r['emrpasienfk'])
                    ->get();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'pasien' => $pasien,
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PeresepanHemodialisisRI') {

                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterYM']['label']) ? $data['dokterYM']['label'] : $data['registrasi']['dokter']],
                    2,
                    100
                );

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'PeresepanHemodialisisRJ') {

                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['dokterParaf']['label']) ? $data['dokterParaf']['label'] : $data['registrasi']['dokter']],
                    1,
                    80
                );

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'SuratKeteranganDirawatOpname') {

                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['DDDokter']['label']) ? $data['DDDokter']['label'] : $data['registrasi']['dokter']],
                    1,
                    150
                );

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'RingkasanPulang') {
                // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['DokterPenanggungJawab']['label']) ? $data['DokterPenanggungJawab']['label'] : $data['registrasi']['dokter']],
                    2,
                    100
                );

                // $data['nip'] = DB::table('pegawai_m')
                //     ->select('nip')
                //     ->where('namaexternal', 'DOKTER')
                //     ->where('reportdisplay', $data['DokterPenanggungJawab']['label'])
                //     ->first();
                $reportDisplay = is_array($data['DokterPenanggungJawab']) && isset($data['DokterPenanggungJawab']['label'])
                    ? $data['DokterPenanggungJawab']['label']
                    : $data['DokterPenanggungJawab'];

                $data['nip'] = DB::table('pegawai_m')
                    ->select('nip')
                    ->where('namaexternal', 'DOKTER')
                    ->where('reportdisplay', $reportDisplay)
                    ->first();

                $reg = DB::table('pasiendaftar_t')
                    ->where('noregistrasi', '=', $r['noregistrasi'])
                    ->first();

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'qrcode' => $dataQR2['qrcode_base64'],
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'reg' => $reg,
                ]);
                return $pdf->stream();
            } else if ($collection == 'SuratPermintaanPenggunaanObatKhususKemoterapi') {
                // dd($data);
                $dataQR2 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['wakilDirektur']['label']) ? $data['wakilDirektur']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );

                $dataQR3 = $this->generateDataQR(
                    $data,
                    $collection,
                    'dokumen.signature',
                    ['a' => '0'],
                    ['dpjp' => isset($data['konsultan']['label']) ? $data['konsultan']['label'] : $data['registrasi']['dokter']],
                    5,
                    130
                );

                $qrcode2 = $dataQR2['qrcode_base64'];
                $qrcode3 = $dataQR3['qrcode_base64'];

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'qrcode2' => $qrcode2,
                    'qrcode3' => $qrcode3,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                ]);
                return $pdf->stream();
            } else if ($collection == 'FormulirAsuhanDanKeperawatanPasienKemoterapiRawatJalan') {
                // Jangan
                // Initialize PDFMerger
                $pdfAsli = PDFMerger::init();

                // Generate First PDF (Portrait)
                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdfContent = $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                ])->output();

                // Generate Second PDF (Landscape)
                $pdf2 = App::make('dompdf.wrapper');
                $pdf2->setPaper([0, 0, 700, 1000], 'landscape');
                $pdf2Content = $pdf2->loadView($blade . '2', [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                ])->output();

                // Generate Third PDF (Potrait)
                $pdf3 = App::make('dompdf.wrapper');
                $pdf3->setPaper('A4', 'portrait');
                $pdf3Content = $pdf3->loadView($blade . '3', [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                ])->output();


                // Ensure PDF content is not empty
                if (empty($pdfContent) || empty($pdf2Content) || empty($pdf3Content)) {
                    return response()->json(['error' => 'Failed to generate PDFs.'], 500);
                }

                // Create temporary files
                $pdf1Path = tempnam(sys_get_temp_dir(), 'pdf1_') . '.pdf';
                $pdf2Path = tempnam(sys_get_temp_dir(), 'pdf2_') . '.pdf';
                $pdf3Path = tempnam(sys_get_temp_dir(), 'pdf3_') . '.pdf';

                // Write PDFs to temporary files
                File::put($pdf1Path, $pdfContent);
                File::put($pdf2Path, $pdf2Content);
                File::put($pdf3Path, $pdf3Content);

                // Ensure files exist and are valid before merging
                if (!File::exists($pdf1Path) || !File::exists($pdf2Path) || !File::exists($pdf3Path) || File::size($pdf1Path) === 0 || File::size($pdf2Path) === 0 || File::size($pdf3Path) === 0) {
                    return response()->json(['error' => 'PDF files were not saved correctly.'], 500);
                }

                // Merge PDFs
                $pdfAsli->addPDF($pdf1Path, 'all');
                $pdfAsli->addPDF($pdf2Path, 'all');
                $pdfAsli->addPDF($pdf3Path, 'all');
                $pdfAsli->merge();

                // Delete temporary files after merging
                File::delete($pdf1Path);
                File::delete($pdf2Path);
                File::delete($pdf3Path);

                // Return the merged PDF as a response
                return response($pdfAsli->stream());
            } else if ($collection == 'AsesmenMedisRawatJalan') {
                $data2 = DB::connection('mongodb')
                    ->table('#ResumeEMR')
                    ->where('noemr', $data['noemr'])
                    ->where('table', $collection)
                    ->first();

                $ruangan = '';
                if (isset($r['ruangan'])) {
                    $ruangan = $r['ruangan'];
                } else {
                    // $ruangan = $data['registrasi']['namaruangan'];
                    $ruangan = $data2['ruangan']; // Pengisian berdasarkan ruangan penginputan asmed
                }

                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'data2' => $data2,
                    'ruangan' => $ruangan,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                    'qrcode2' => $qrcode2,
                ]);
                return $pdf->stream();
            } else if ($collection == 'AsesmenMedisRawatInap') {
                $ruangan = '';
                if (isset($r['noregistrasi'])) {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                        ->orderBy('created_at', 'asc');
                } else {
                    $data = DB::connection('mongodb')
                        ->table($collection)
                        ->where('profile.kdprofile', $this->kdProfile)
                        ->where('statusenabled', true)
                        ->where('emrpasienfk', $r['emrpasienfk'])
                        ->orderBy('created_at', 'asc');
                }

                if (isset($r['emrid']) && $r['emrid'] != 'undefined' && $r['emrid'] != 'null') {
                    $data = $data->where('id', $r['emrid']);
                }

                if (isset($r['ruangan'])) {
                    $ruangan = $r['ruangan'];
                }

                $data = $data->get();
                $pdf = App::make('dompdf.wrapper');
                $pdf->setPaper('A4', 'portrait');
                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'registrasi' => $data[0]['registrasi'],
                    'data' => $data,
                    // 'data2' => $data2,
                    'ruangan' => $ruangan,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                    'qrcode2' => $qrcode2,
                ]);
                return $pdf->stream();
            } else {
                // return $qrcode2;
                $pdf = App::make('dompdf.wrapper');
                if ($monochrome) {
                    $pdf->setOptions(['isRemoteEnabled' => false]);
                }

                // Set paper size
                if ($collection == 'FormulirCatataPemberianObatKemoterapi') {
                    $pdf->setPaper('A2', 'landscape');
                } else if (in_array($collection, $collection_landscape)) {
                    $pdf->setPaper('A4', 'landscape');
                } else {
                    $pdf->setPaper('A4', 'portrait');
                }

                $pdf->loadView($blade, [
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'identitas' => $pasien,
                    'pasien' => $pasien,
                    'tte' => $qrcode,
                    'registrasi' => $data['registrasi'],
                    'data' => $data,
                    'header_use' => $header_use,
                    'ttdSono' => $qrcodeSono,
                    'qrcode2' => $qrcode2 ?? null,
                    'triageQr' => $triageQr,
                    'monochrome' => $monochrome,
                    'doctorSignatureImage' => $resumeDoctorSignatureImage,
                    'resumeDoctorSignaturePlacement' => $resumeDoctorSignaturePlacement,
                ]);

                if ($collection === 'resumeMedis') {
                    $imageOnlyPdf = RasterizedPdf::convertContents($pdf->output());
                    return $combinedPdf ? $imageOnlyPdf : response($imageOnlyPdf, 200, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="resume-medis.pdf"',
                    ]);
                }

                if ($collection == 'CatatanPerkembanganPasienTerintegrasi') {
                    return view($blade, [
                        'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                        'profile' => $profile,
                        'identitas' => $pasien,
                        'pasien' => $pasien,
                        'tte' => $qrcode,
                        'registrasi' => $data['registrasi'],
                        'data' => $data,
                        'header_use' => $header_use,
                        'ttdSono' => $qrcodeSono,
                        'qrcode2' => $qrcode2,
                    ]);
                }

                return $combinedPdf ? $pdf : $pdf->stream();
            }
        }


        $res['storage'] = false;
        if ($res['storage'] == false) {
            $data['tgllahir'] = DB::table('pasien_m')->select('tgllahir')
                ->where('nocm', $data['pasien']['nocm'])
                ->first();
            $reg = DB::table('pasiendaftar_t')
                ->where('noregistrasi', '=', $r['noregistrasi'])
                ->first();


            $res['storage'] = true;
            $pdf = App::make('dompdf.wrapper');
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadView($blade, [
                'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                'profile' => $profile,
                'identitas' => $pasien,
                'pasien' => $pasien,
                'tte' => $qrcode,
                'registrasi' => $data['registrasi'],
                'reg' => $reg,
                'data' => $data,
                'qrcode2' => $qrcode2,
                'qrcode3' => $qrcode3,
                'qrcode4' => $qrcode4,
                'qrcode' => $qrcode,
                'dataQR2' => $dataQR2,
                'header_use' => $header_use,
                'ttdSono' => $qrcodeSono,
                'admission' => $qrcodeAdmission
            ]);
            return $pdf;
        }

        $registrasi = $data['registrasi'];
        return view($blade, compact('profile', 'data', 'pasien', 'identitas', 'registrasi', 'header_use', 'qrcode','qrcode2','tte', 'qrcodeSono'));
    }

    /** Embed a validated PNG/JPEG signature, falling back to the bundled local doctor image. */
    private function embedResumeDoctorSignature($source, $doctorName)
    {
        if (is_string($source)) {
            $source = trim($source);
            $imagePayload = null;
            if (preg_match('~^data:image/(?:png|jpe?g);base64,([A-Za-z0-9+/=\\s]+)$~i', $source, $matches)) {
                $imagePayload = preg_replace('/\\s+/', '', $matches[1]);
            } elseif (preg_match('~^[A-Za-z0-9+/=\\s]+$~', $source)) {
                $imagePayload = preg_replace('/\\s+/', '', $source);
            }

            if (is_string($imagePayload) && $imagePayload !== '' && function_exists('getimagesizefromstring')) {
                $imageBytes = base64_decode($imagePayload, true);
                $imageInfo = is_string($imageBytes) ? @getimagesizefromstring($imageBytes) : false;
                $mimeType = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';

                if (in_array($mimeType, ['image/png', 'image/jpeg'], true)) {
                    return 'data:' . $mimeType . ';base64,' . base64_encode($imageBytes);
                }
            }
        }

        $signaturePath = DoctorSignatureImage::forName($doctorName);
        return ReportImageDataUri::fromPath($signaturePath);
    }

    /** Cover the QR with a centered demo signature variant; selected signer sizes may be reduced. */
    private function randomResumeDoctorSignaturePlacementOnQr($signatureDataUri, $signerName)
    {
        $imageSeparator = strpos($signatureDataUri, ',');
        $imagePayload = $imageSeparator === false ? '' : substr($signatureDataUri, $imageSeparator + 1);
        $imageBytes = base64_decode($imagePayload, true);
        $imageInfo = is_string($imageBytes) && function_exists('getimagesizefromstring')
            ? @getimagesizefromstring($imageBytes)
            : false;
        $aspectRatio = is_array($imageInfo) && !empty($imageInfo[0]) && !empty($imageInfo[1])
            ? $imageInfo[0] / $imageInfo[1]
            : 1.75;

        $qrSize = 105;
        $targetArea = $qrSize * $qrSize * (random_int(28, 32) / 100);
        $signatureWidth = sqrt($targetArea * $aspectRatio);
        $signatureHeight = sqrt($targetArea / $aspectRatio);
        $fitScale = min(1, 100 / $signatureWidth, 100 / $signatureHeight);
        $signerScale = DoctorSignatureVariantImage::displayScaleForName($signerName);
        $signatureWidth = round($signatureWidth * $fitScale * $signerScale, 2);
        $signatureHeight = round($signatureHeight * $fitScale * $signerScale, 2);
        $rotation = random_int(-5, 5);

        // Only 30% of the signature overlaps the barcode (QR) at its right
        // edge; the remaining 70% sits beside it (layout overflow is visible).
        $overlapWidth = $signatureWidth * 0.30;
        $left = $qrSize - $overlapWidth;
        $top = ($qrSize - $signatureHeight) / 2 + random_int(-2, 2);

        return [
            'left' => round($left, 2),
            'top' => round(max(0, min($qrSize - $signatureHeight, $top)), 2),
            'width' => $signatureWidth,
            'height' => $signatureHeight,
            'rotation' => $rotation,
        ];
    }

    /** Place a larger randomized signature shifted 30% right so it overlaps the fixed QR/barcode. */
    private function randomResumeDoctorSignaturePlacement($signatureDataUri)
    {
        $imageSeparator = strpos($signatureDataUri, ',');
        $imagePayload = $imageSeparator === false ? '' : substr($signatureDataUri, $imageSeparator + 1);
        $imageBytes = base64_decode($imagePayload, true);
        $imageInfo = is_string($imageBytes) && function_exists('getimagesizefromstring')
            ? @getimagesizefromstring($imageBytes)
            : false;
        $aspectRatio = is_array($imageInfo) && !empty($imageInfo[0]) && !empty($imageInfo[1])
            ? $imageInfo[0] / $imageInfo[1]
            : 1.75;

        $qrSize = 105;
        $qrLeft = 0;
        $targetArea = $qrSize * $qrSize * 0.24 * (random_int(90, 110) / 100);
        $signatureScale = 1.5;
        $signatureWidth = sqrt($targetArea * $aspectRatio) * $signatureScale;
        $signatureHeight = sqrt($targetArea / $aspectRatio) * $signatureScale;
        $fitScale = min(1, 112.5 / $signatureWidth, 82.5 / $signatureHeight);
        $signatureWidth = round($signatureWidth * $fitScale, 2);
        $signatureHeight = round($signatureHeight * $fitScale, 2);

        $rotation = random_int(-8, 8);
        $rotationRadians = deg2rad($rotation);
        $rotatedWidth = abs($signatureWidth * cos($rotationRadians))
            + abs($signatureHeight * sin($rotationRadians));
        // Only 30% of the signature overlaps the barcode (QR) at its right
        // edge; the remaining 70% sits beside it (layout overflow is visible).
        $overlapWidth = $rotatedWidth * 0.30;
        $signatureLeft = round($qrLeft + $qrSize - $overlapWidth, 2);

        return [
            'left' => $signatureLeft,
            'top' => round(($qrSize - $signatureHeight) / 2 + random_int(-8, 8), 2),
            'width' => $signatureWidth,
            'height' => $signatureHeight,
            'rotation' => $rotation,
        ];
    }

    public function cetakEMR2($collection, Request $r)
    {
        // start generate parameter kebutuhan save dokumen

        if (isset($r['noregistrasi']) && $r['noregistrasi'] != "") {
            $registrasi = PasienDaftar::where('noregistrasi', '=', $r['noregistrasi'])->first();
        } else {
            $dataawal = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('emrpasienfk', $r['emrpasienfk'])
                ->first();

            $registrasi = PasienDaftar::where('noregistrasi', '=', $dataawal['registrasi']['noregistrasi'])->first();
            $r['noregistrasi'] = $registrasi->noregistrasi;
        }

        $pasien = Pasien::where('id', '=', $registrasi->nocmfk)->first();

        // List collection dengan tampilan landscape
        $collection_landscape = [
            'FormulirCatataPemberianObatKemoterapi',
        ];

        $qrcode2 = '';
        $qrcode3 = '';
        $qrcode4 = '';
        $tte2 = '';
        $tte3 = '';
        $dataQR2 = '';
        $qrcodeAdmission = '';
        if ($collection == 'FormulirBuktiPelayananCanggih' || $collection == 'FormulirKedokteranFisikDanRehabilitasi') {
            $pasien = Pasien::where('id', '=', $registrasi->nocmfk)->first();
            if ($pasien && !empty($pasien->nobpjs)) {
                // $qrcode2 = base64_encode(QrCode::format('svg')->size(45)->generate((string) $pasien->nobpjs));
                $qrcode2 = base64_encode(QrCode::format('svg')->size(45)->generate((string) $pasien->nobpjs));
            } elseif ($pasien && !empty($pasien->nocm)) {
                $qrcode2 = base64_encode(QrCode::format('svg')->size(45)->generate((string) $pasien->nocm));
            } else {
                $qrcode2 = '';
            }
        } else {
            $qrcode2 = '';
        }

        $dataEMR2 = '';

        if ($collection == 'RingkasanKeluar') {
            if (isset($r['noregistrasi'])) {



                $dataEMR = DB::connection('mongodb')
                    ->table($collection)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                $dataEMR = $dataEMR->orderBy('created_at', 'desc');
                // }

                $dataEMR = $dataEMR->get();

                // dd(count($dataEMR));

                if (!empty($dataEMR)){
                    for($i = 0; $i < count($dataEMR); $i++){
                            if ($dataEMR[$i]['registrasi']['objectruanganfk'] == 215 || $dataEMR[$i]['registrasi']['objectruanganfk'] == 411) {

                                $dataEMR1 = DB::connection('mongodb')
                                    ->table('AsesmenFisioterapi')
                                    ->where('profile.kdprofile', $this->kdProfile)
                                    ->where('statusenabled', true)
                                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                                $dataEMR1 = $dataEMR1->orderBy('created_at', 'desc');
                                // }

                                $dataEMR1 = $dataEMR1->first();

                                $data = DB::connection('mongodb')
                                    ->table('AsesmenFisioterapi')
                                    ->where('profile.kdprofile', $this->kdProfile)
                                    ->where('statusenabled', true)
                                    ->where('emrpasienfk', $dataEMR1['emrpasienfk'])
                                    ->first();

                                if (!isset($data['keluhanUtama']) || empty($data['keluhanUtama'])) {
                                    $fallbackData = DB::connection('mongodb')
                                        ->table('RingkasanKeluar')
                                        ->where('profile.kdprofile', $this->kdProfile)
                                        ->where('statusenabled', true)
                                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                                        ->first();

                                    // Jika data RingkasanKeluar ditemukan dan memiliki TAKondisiSaatMasuk
                                    if ($fallbackData !== null && isset($fallbackData['TAKondisiSaatMasuk'])) {
                                        // Gabungkan data: pertahankan semua dari AsesmenFisioterapi, tapi ganti keluhanUtama
                                        $data['keluhanUtama'] = $fallbackData['TAKondisiSaatMasuk'];
                                    }
                                }
                                // dd($data);

                                $dataEMR3 = DB::connection('mongodb')
                                    ->table('AsesmenAwalKeperawatanPasienRawatJalanNurse')
                                    ->where('profile.kdprofile', $this->kdProfile)
                                    ->where('statusenabled', true)
                                    ->where('registrasi.noregistrasi', $r['noregistrasi'])
                                    ->orderBy('created_at', 'desc')
                                    ->first();

                                if ($dataEMR3 === null) {
                                    $dataEMR3 = DB::connection('mongodb')
                                        ->table('RingkasanKeluar')
                                        ->where('profile.kdprofile', $this->kdProfile)
                                        ->where('statusenabled', true)
                                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                                        ->first();
                                }

                                $dataN = DB::connection('mongodb')
                                    ->table('AsesmenAwalKeperawatanPasienRawatJalanNurse')
                                    ->where('profile.kdprofile', $this->kdProfile)
                                    ->where('statusenabled', true)
                                    ->where('emrpasienfk', $dataEMR3['emrpasienfk'])
                                    ->first();
                                if ($dataN === null) {
                                    $dataN = DB::connection('mongodb')
                                        ->table('RingkasanKeluar')
                                        ->where('profile.kdprofile', $this->kdProfile)
                                        ->where('statusenabled', true)
                                        ->where('registrasi.noregistrasi', $r['noregistrasi'])
                                        ->first();
                                }


                                $dataEMR4 = DB::connection('mongodb')
                                    ->table('CatatanPerkembanganPasienTerintegrasi')
                                    ->where('profile.kdprofile', $this->kdProfile)
                                    ->where('statusenabled', true)
                                    ->where('registrasi.noregistrasi', $r['noregistrasi']);

                                // if ($collection == 'JadwalKunjunganRehabDanFisio') {
                                $dataEMR4 = $dataEMR4->orderBy('created_at', 'desc');
                                // }

                                $dataEMR4 = $dataEMR4->first();

                                if ($dataEMR4 != null) {
                                    $dataY = DB::connection('mongodb')
                                        ->table('CPPTDetail')
                                        // ->where('profile.kdprofile', $this->kdProfile)
                                        // ->where('statusenabled', true)
                                        ->where('flag', 'perawat')
                                        // ->where('ruangan', 'POLI FISIOTERAPI')
                                        ->where('emrpasienfk', $dataEMR4['emrpasienfk']);

                                    $dataY = $dataY->first();
                                }
                                // dd($data);
                                $data['riwayatkeluar'] = null;
                                $data['TADiagnosisPrimer'] = null;
                                $data['TAKondisiSaatMasuk'] = $data['keluhanUtama'];
                                // $data['TAKondisiSaatMasuk'] = isset($data['TAKondisiSaatMasuk']) ? $data['TAKondisiSaatMasuk'] : $data['keluhanUtama'];
                                // if($data['TAKondisiSaatMasuk'] != null){
                                //     $data['TAKondisiSaatMasuk'] = $data['TAKondisiSaatMasuk'];
                                // }else{
                                //     $data['TAKondisiSaatMasuk'] = $data['keluhanUtama'];
                                // }
                                // $data['anamnesis'] = $dataEMR4 != null ? $dataY['S'] : null ;
                                $data['anamnesis'] = $data['keluhanUtama'];
                                $data['tekananDarah'] = isset($dataN['tekananDarahObgyn']) ? $dataN['tekananDarahObgyn'] : $dataN['tekananDarah'];
                                $data['nadi'] = isset($dataN['nadiObgyn']) ? $dataN['nadiObgyn'] : $dataN['nadi'];
                                $data['nafas'] = isset($dataN['nafasObgyn']) ? $dataN['nafasObgyn'] : $dataN['nafas'];
                                $data['celcius'] = isset($dataN['celciusObgyn']) ? $dataN['celciusObgyn'] : $dataN['celcius'];
                                $data['gcse'] = $dataN['gcse'];
                                $data['gcsv'] = $dataN['gcsv'];
                                $data['gcsm'] = $dataN['gcsm'];
                                $data['riwayatkeluar'] = 'Membaik';
                                $data['registrasi']['dokter'] = 'dr. COKORDA GDE BAYU BASKARA PUTRA, Sp.KFR';
                                $data['intruksi'] = !empty($data['intervensi']) ? $data['intervensi'] : (!empty($dataY) ? $dataY['P'] : '-');
                                $data['pemeriksaanfisik'] = !empty($data['pemeriksaanFisik']) ? $data['pemeriksaanFisik'] : (!empty($dataY) ? $dataY['O'] : '-');
                                $data['diagnosisFisioterapi'] = !empty($data['diagnosisFisioterapi']) ? $data['diagnosisFisioterapi'] : (!empty($dataY) ? $dataY['A'] : '-');

                                if (isset($responseSEP)) {
                                    $data['dpjpcadangan'] = $responseSEP->dpjp->nmDPJP;
                                } else {
                                    $data['dpjpcadangan'] = '-';
                                }
                                $data['kesanUmum'] = 1;

                                $datas[] = $data;

                        } else{
                            $data = DB::connection('mongodb')
                            ->table($collection)
                            ->where('profile.kdprofile', $this->kdProfile)
                            ->where('statusenabled', true)
                            ->where('emrpasienfk', $dataEMR[$i]['emrpasienfk'])
                            ->first();

                            $datas[] = $data;
                        }
                    }
                }

                // dd($datas);
            }




        }

        if (empty($data)) {
            echo '
            <script language="javascript">
                window.alert("Tidak ada data.");
                window.close()
            </script>';
            die;
        }


        $cekWargaNegaraWNA = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;

        $stringQR = $collection . ';' . $dataEMR[0]['_id'];

        // $encryptQR = base64_encode($stringQR);
        // $stringQR = $dataQR['nocm'] . ';' . $dataQR['inisial'] . ';' . $dataQR['namaruangan'] . ';' .
        // $dataQR['dpjp'] . ';' . $dataQR['tglberkunjung'] . ';' . $dataQR['tglpulang'] . ';' . $dataQR['type'];

        $encryptQR = base64_encode($stringQR);

        $iswna = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        $tte = route('dokumen.signature') . '?key=' . $encryptQR . '&a=' . $iswna;

        $profile = $this->profile();

        $canvasPNG = new Png($tte);
        $canvasPNG->setMargin(5);
        $canvasPNG->setSize(130);

        $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
        $writer = new PngWriter();
        $resultBarcode = $writer->write($canvasPNG);

        // Encode to base64 for display
        $qrcode = base64_encode($resultBarcode->getString());


        // $canvasPNG = new Png($pasien['tte']);
        // $canvasPNG->setMargin(5);
        // $canvasPNG->setSize(130);

        // $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
        // $writer = new PngWriter();
        // $resultBarcode = $writer->write($canvasPNG);

        // $qrcode = base64_encode($resultBarcode->getString());

        $identitas = $pasien;
        $profile = $this->profile();
        $header_use = "head-emr";
        $blade = 'report.emr.' . $collection.'2';

        // dd($datas);
        $res['storage'] = false;
        if ($res['storage'] == false) {
            $data['tgllahir'] = DB::table('pasien_m')->select('tgllahir')
                ->where('nocm', $data['pasien']['nocm'])
                ->first();
            $reg = DB::table('pasiendaftar_t')
                ->where('noregistrasi', '=', $r['noregistrasi'])
                ->first();


            $res['storage'] = true;
            $pdf = App::make('dompdf.wrapper');
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadView($blade, [
                'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                'profile' => $profile,
                'identitas' => $pasien,
                'pasien' => $pasien,
                'tte' => $qrcode,
                'registrasi' => $registrasi,
                'reg' => $reg,
                'data' => $datas,
                'dataQR2' => $dataQR2,
                'header_use' => $header_use,
            ]);
            return $pdf;
        }
    }

    public function cetakEMRDetail($collection, Request $r)
    {
        // start generate parameter kebutuhan save dokumen
        if (isset($r['noregistrasi'])) {
            $dataEMR = DB::connection('mongodb')
                ->table($collection)
                ->where('profile.kdprofile', $this->kdProfile)
                ->where('statusenabled', true)
                ->where('registrasi.noregistrasi', $r['noregistrasi']);

            if (isset($r['objectpegawaifk']) && $r['objectpegawaifk'] != 'undefined' && $r['objectpegawaifk'] != 'null') {
                $dataEMR = $dataEMR->where('registrasi.objectpegawaifk', $r['objectpegawaifk']);
            }
            //
            $dataEMR = $dataEMR->get();

            if (!empty($dataEMR)) {
                $r['id'] = $dataEMR[0]['id'];
            } else {
                $r['id'] = null;
            }
        }
        // start generate parameter kebutuhan save dokumen
        $data = DB::connection('mongodb')
            ->table($collection)
            ->where('profile.kdprofile', $this->kdProfile)
            ->where('statusenabled', true)
            ->where('id', $r['id'])
            ->first();
        // dd($data['registrasi']);

        if (empty($data)) {
            echo '
            <script language="javascript">
                window.alert("Tidak ada data.");
                window.close()
            </script>';
            die;
        }

        if (!$data['registrasi']['objectpegawaifk']) {
            return $this->respond('null', 400, 'DPJP belum diketahui, Silahkan simpan ulang');
        }

        $exp = explode(' ', $data['pasien']['namapasien']);
        $alfa = '';

        $dataQR = [
            "nocm" => $data['pasien']['nocm'],
            "namaruangan" => $data['registrasi']['namaruangan'],
            "dpjp" => $data['registrasi']['dokter'],
            "tglberkunjung" => date("Y-m-d", strtotime($data['registrasi']['tglregistrasi'])),
            "tglpulang" => date("Y-m-d", strtotime($data['registrasi']['tglpulang'])),
            "type" => $collection,
        ];
        $stringQR = $collection . ';' . $data['_id'];

        // $encryptQR = base64_encode($stringQR);
        // $stringQR = $dataQR['nocm'] . ';' . $dataQR['inisial'] . ';' . $dataQR['namaruangan'] . ';' .
        // $dataQR['dpjp'] . ';' . $dataQR['tglberkunjung'] . ';' . $dataQR['tglpulang'] . ';' . $dataQR['type'];

        $encryptQR = base64_encode($stringQR);

        $iswna = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        $pasien = $dataQR;
        $pasien['tte'] = route('dokumen.signature') . '?key=' . $encryptQR . '&a=' . $iswna;

        $pasien['tglkontrol'] = isset($data['tglperjanjian']) ? date('d', strtotime($data['tglperjanjian'])) . ' ' . $this->dateLocalID('F ', $data['tglperjanjian']) . ' ' . date('Y', strtotime($data['tglperjanjian'])) : '';
        $pasien['dateNow'] = date('d') . ' ' . $this->dateLocalID('F ', date('Y-m-d')) . ' ' . date('Y');
        $pasien["tgllahir"] = $data['pasien']['tgllahir'];
        $pasien["jeniskelamin"] = $data['pasien']['jeniskelamin'];
        $pasien['namapasien'] = $data['pasien']['namapasien'];
        $sonograph = [];
        $qrcodeSono = null;

        if (isset($data['sonographer']) && is_array($data['sonographer']) && array_key_exists('label', $data['sonographer'])) {
            $sonograph = [
                'ttdSono' => $data['sonographer']['label'],
            ];
            $qrcodeSono = base64_encode(QrCode::format('svg')->size(75)->generate($sonograph['ttdSono']));
        } else {
            $qrcodeSono = null;
        }
        $canvasPNG = new Png($pasien['tte']);
        $canvasPNG->setMargin(5);
        $canvasPNG->setSize(130);

        $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
        $writer = new PngWriter();
        $resultBarcode = $writer->write($canvasPNG);

        // Encode to base64 for display
        $qrcode = base64_encode($resultBarcode->getString());

        $identitas = $pasien;
        $profile = $this->profile();
        $header_use = "head-emr";
        $blade = 'report.emr.' . $collection;

        // List emr untuk menambahkan index NIP, SIP, dll untuk pegawai/dokter
        $listEMR_Get_ExternalData = [
            'SuratKeteranganSakit',
            'SuratKeteranganSehat',
            'SuratKeteranganDiagnosa',
            'SuratKeteranganSehatJiwa',
            'SuratKeteranganNarkoba',
            'SuratKeteranganHasilPemeriksaanMata',
            'HasilPemeriksaanMCU',
            'MedicalReport',
            'HasilPemeriksaanSpirometri',
            'SuratKeteranganRekomendasiPsikologi',
            'SuratKeteranganDisabilitas',
            'HasilPemeriksaanBodyplethy',
            'HasilPemeriksaanDLCOBodyplethy',
            'TransThoracaEchoBayi',
            'TransThoracaEchoDewasa',
            'LowerExtermityDuplexUltrasoundUSGDoppler',
            'CarotidDuplexUltrasound',
            'FormulirHasilPemeriksaanEkg',
            'PemeriksaanTHT',
            'PemeriksaanKardiotokografi',
            'PemeriksaanObstetri',
            'PemeriksaanGynekologi',
            'PemeriksaanFetal',
            'PemeriksaanEkgMcu',
            'PemeriksaanEkgInterna',
            'PemeriksaanEkgParu',
            'FormulirCatataPemberianObatKemoterapi'
        ];

        $cekWargaNegaraWNA = ($r !== null && isset($r['wna'])) ? $r['wna'] : false;
        if ($r['pdf'] == 'true') {
            if ($collection == "CatatanInformasidanEdukasiTerintegrasi") {
                $data['resmetode'] = $this->getMetodeEdukasi();
            } else if (in_array($collection, $listEMR_Get_ExternalData)) {
                $reportDisplay = $this->legalityCheck($data, '');

                $data['nip'] = DB::table('pegawai_m')
                    ->select('nip')
                    ->where('namaexternal', 'DOKTER')
                    ->where('reportdisplay', $reportDisplay)
                    ->first();

                $data['nosip'] = DB::table('pegawai_m')
                    ->select('nosip')
                    ->where('namaexternal', 'DOKTER')
                    ->where('reportdisplay', $reportDisplay)
                    ->first();
            }

            $pdf = App::make('dompdf.wrapper');
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadView($blade, [
                'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                'profile' => $profile,
                'identitas' => $pasien,
                'pasien' => $pasien,
                'tte' => $qrcode,
                'registrasi' => $data['registrasi'],
                'data' => $data,
                'header_use' => $header_use,
                'ttdSono' => $qrcodeSono
            ]);
            return $pdf->stream();
        }

        if (isset($r['storage']) && $r['storage']) {
            $pdf = App::make('dompdf.wrapper');
            $pdf->loadView(
                'report.emr.' . $collection,
                array(
                    'cekWargaNegaraWNA' => $cekWargaNegaraWNA,
                    'profile' => $profile,
                    'data' => $data,
                    'pasien' => $pasien,
                    'identitas' => $pasien,
                    'registrasi' => $data['registrasi'],
                    'tte' => $qrcode,
                    'header_use' => $header_use . "-dom",
                    'qrcodeSono' => $qrcodeSono,
                    'ttdSono' => $qrcodeSono
                )
            );
            return $pdf;
        }

        $registrasi = $data['registrasi'];
        return view('report.emr.' . $collection, compact('profile', 'data', 'pasien', 'identitas', 'registrasi', 'header_use', 'qrcode', 'qrcodeSono'));
    }
    public function cetakRencanaKontrol(Request $r)
    {

        $profile = $this->profile();
        $kdProfile = $this->kdProfile;
        $print = false;
        $pageWidth = 950;
        $norec_pd = $r['norec_pd'];
        $noregistrasi = $r['noregistrasi'];
        $nokontrol = '';
        $tglkontrol = '';
        $res['pdf'] = true;
        // start generate parameter kebutuhan save dokumen

        $registrasi = PasienDaftar::where('noregistrasi', '=', $noregistrasi)->first();

        $query = DB::table('antrianpasienregistrasi_t as apr')
            ->select(
                'rk.*',
                'pg.namalengkap as namadokter',
                'pasien.nocm',
                'ruang.reportdisplay as poli',
                DB::raw("coalesce(pasien.namapasien, apr.namapasien) as namapasien"),
                DB::raw("ru.namaruangan as ruangankontrol"),
                'apr.noantrianpoli',
                'apr.norec as norec_apr',
                'pasien.tgllahir',
                'jk.jeniskelamin',
                'ruang.namaruangan',
                'dokter.namalengkap',
                'apr.noreservasi',
                'apr.tanggalreservasi',
                'apr.type',
                'apr.tipepasien',
                'apr.jenis',
                'apr.tglinput',
                'kp.kelompokpasien',
                'kbs.name as kebangsaan',
                'apr.jam as jamreservasi',
                'pasien.nobpjs',
                'pa.nosurat',
                'pa.nosep',
                'pa.diagawal_nama',
                'pd.tglregistrasi',
                'pd.nocmfk',
                'pd.norec as norec_pd',
                DB::raw("pd.tglregistrasi - INTERVAL '1 DAY' as tgldef"),
                DB::raw("to_char(pd.tglregistrasi,'yyyy-mm-dd') as tglkontrol"),
                DB::raw("TO_CHAR(age(pasien.tgllahir), 'YY Thn MM Bln DD Hr') as umur")
            )
            ->leftJoin('riwayatkontrol_t as rk', 'apr.norec', 'rk.antrianpasienregistrasifk')
            ->leftJoin('pasiendaftar_t as pd', 'pd.nocmfk', 'apr.nocmfk')
            ->leftJoin('pasiendaftar_t as pd1', 'pd1.antrianpasienregistrasifk', 'apr.norec')
            ->leftJoin('pasien_m as pasien', 'pasien.id', 'apr.nocmfk')
            ->leftJoin('pegawai_m as dokter', 'dokter.id', 'apr.objectpegawaifk')
            ->leftJoin('pegawai_m as pg', 'pg.id', 'pd.objectpegawaifk')
            ->join('ruangan_m as ruang', 'ruang.id', 'pd.objectruanganlastfk')
            ->join('ruangan_m as ru', 'ru.id', 'rk.objectruanganfk')
            ->leftJoin('jeniskelamin_m as jk', 'jk.id', 'pasien.objectjeniskelaminfk')
            ->leftJoin('kebangsaan_m as kbs', 'kbs.id', 'pasien.objectkebangsaanfk')
            ->leftJoin('kelompokpasien_m as kp', 'kp.id', 'apr.objectkelompokpasienfk')
            ->leftJoin('pemakaianasuransi_t as pa', function ($join) {
                $join->on('pa.noregistrasifk', '=', 'pd.norec');
            })
            ->where('apr.kdprofile', $this->kdProfile)
            ->where('apr.statusenabled', true)
            ->where('pd.noregistrasi', $noregistrasi)
            ->groupBy(
                'rk.norec',
                'rk.nocmfk',
                'rk.objectpegawaifk',
                'rk.objectruanganfk',
                'rk.kdprofile',
                'rk.nosurat',
                'rk.typekontrol',
                'rk.tglkontrol',
                'rk.tglentry',
                'rk.nosepasal',
                'rk.isterbitsep',
                'rk.nokartu',
                'rk.jenispelayanan',
                'rk.terapi',
                'rk.catatan',
                'rk.diagnosaakhir',
                'rk.indikasikontrol',
                'rk.updated_at',
                'rk.nobukti',
                'rk.created_at',
                'kp.kelompokpasien',
                'pg.namalengkap',
                'ruang.reportdisplay',
                'pasien.namapasien',
                'apr.jam',
                'pasien.tgllahir',
                'jk.jeniskelamin',
                'ruang.namaruangan',
                'dokter.namalengkap',
                'apr.noantrianpoli',
                'apr.norec',
                'kbs.name',
                'apr.noreservasi',
                'apr.tanggalreservasi',
                'apr.type',
                'apr.tipepasien',
                'apr.jenis',
                'apr.namapasien',
                'pasien.nocm',
                'ru.namaruangan',
                'apr.tglinput',
                'pasien.nobpjs',
                'pa.diagawal_nama',
                'pa.nosurat',
                'pa.nosep',
                'pd.tglregistrasi',
                'pd.nocmfk',
                'pd.norec',
                DB::raw("pd.tglregistrasi - INTERVAL '1 DAY'"),
                DB::raw("to_char(pd.tglregistrasi,'yyyy-mm-dd')"),
                DB::raw("TO_CHAR(age(pasien.tgllahir), 'YY thn MM Bulan DD Hari')")
            )
            ->orderBy('rk.tglentry', 'desc')
            ->orderBy('apr.tanggalreservasi', 'desc');

        $query = $query->get();

        $objetoRequests = new \Illuminate\Http\Request();
        $objetoRequests['url'] = "SEP/" . $query[0]->nosep;
        $objetoRequests['method'] = "GET";
        $objetoRequests['data'] = null;
        $cariSEP = $this->bridgingBPJSCtrl->bpjsTools($objetoRequests, true);
        $responseSEPVc = json_decode(json_encode($cariSEP, false));

        $res['diagnosa'] = $responseSEPVc->response->diagnosa;
        $res['dpjp'] = $responseSEPVc->response->dpjp->nmDPJP;


        // if($tglentry){
        //     $tglkontrol = $tglentry[0]->tglregistrasi;
        // } else{
        if ($query[0]->nobpjs != null) {

            $objetoRequest = new \Illuminate\Http\Request();
            $objetoRequest['url'] = "RencanaKontrol/ListRencanaKontrol/Bulan/" . date('m', strtotime($query[0]->tglentry)) . "/Tahun/" . date('Y', strtotime($query[0]->tglentry)) . "/Nokartu/" . $query[0]->nobpjs . "/filter/2";

            $objetoRequest['method'] = "GET";
            $objetoRequest['data'] = null;
            $cariSPRI = $this->bridgingBPJSCtrl->bpjsTools($objetoRequest, true);
            $responseSPRIVc = json_decode(json_encode($cariSPRI, false));

            // dd($responseSPRIVc);

            if (isset($responseSPRIVc->metaData)) {
                // dd('Halo');
                for ($q = 0; $q < count($responseSPRIVc->response->list); $q++) {
                    $element = $responseSPRIVc->response->list[$q];
                    if ($element->tglRencanaKontrol == $query[0]->tglkontrol) {
                        $nokontrol = $element->noSuratKontrol;
                        $tglkontrol = $element->tglTerbitKontrol;
                        // dd($tglkontrol);
                    }
                }
            }

        }

        if ($tglkontrol == '') {
            $nocmfk = $query[0]->nocmfk;
            $tglregistrasi = $query[0]->tglregistrasi;

            $tglentry = DB::select(DB::raw("select to_char(tglregistrasi,'yyyy-mm-dd') tglregistrasi from pasiendaftar_t
                where nocmfk = '$nocmfk'
                and statusenabled = true
                and tglregistrasi::date < '$tglregistrasi'::date
                order by tglregistrasi desc limit 1"));

            if ($tglentry) {
                $tglkontrol = $tglentry[0]->tglregistrasi;
            }
        }
        // }



        $qrcode = base64_encode(QrCode::format('svg')->size(200)->errorCorrection('H')->generate("https://simrsbm-test.baliprov.go.id/service/cetak-rencana-kontrol-klaim-poli?norec_pd=" . $query[0]->norec_pd));

        // var_dump($query);

        $res['data'] = $query;
        $res['nokontrol'] = $nokontrol;
        $res['tglkontrol'] = $tglkontrol;
        // dd($res['tglkontrol']);

        $res['qrcode'] = $qrcode;
        $blade = 'report.registrasi.rencana-kontrol';
        // $qrcode = base64_encode(QrCode::format('svg')->size(45)->generate($res['sep']->peserta->noKartu));
        if ($res['pdf'] == 'true') {
            $pdf = App::make('dompdf.wrapper');
            $pdf->setpaper('A4', 'landscape');
            $pdf->loadView(
                $blade,
                array(
                    'profile' => $profile,
                    'pageWidth' => $pageWidth,
                    'res' => $res,
                    'pdf' => true,
                )
            );
            return $pdf;
        }
        if (isset($r['storage'])) {
            $res['storage'] = true;
            $pdf = App::make('dompdf.wrapper');
            $pdf->setpaper('A4', 'landscape');
            // $pdf->setpaper([0, 0, 841.89, 423.15]);
            $pdf->loadView(
                $blade,
                array(
                    'profile' => $profile,
                    'pageWidth' => $pageWidth,
                    'res' => $res,
                    'pdf' => true
                )
            );
            return $pdf;
        }
        $pdf = false;
        return view($blade, compact('profile', 'pageWidth', 'res', 'pdf'));
    }
    public function cetakRencanaKontrolPoli(Request $r)
    {

        $profile = $this->profile();
        $kdProfile = $this->kdProfile;
        $print = false;
        $pageWidth = 950;
        $norec_pd = $r['norec_pd'];
        $nobukti = $r['nobukti'];
        $nokontrol = '';
        $tglkontrol = '';
        $res['pdf'] = true;
        // start generate parameter kebutuhan save dokumen

        $registrasi = PasienDaftar::where('norec', '=', $norec_pd)->first();

        $query = DB::table('antrianpasienregistrasi_t as apr')
            ->select(
                'rk.*',
                'pg.namalengkap',
                'pasien.nocm',
                'ruang.reportdisplay as poli',
                DB::raw("coalesce(pasien.namapasien, apr.namapasien) as namapasien"),
                DB::raw("ru.namaruangan as ruangankontrol"),
                'apr.noantrianpoli',
                'apr.norec as norec_apr',
                'pasien.tgllahir',
                'jk.jeniskelamin',
                'ruang.namaruangan',
                'dokter.namalengkap as namadokter',
                'apr.noreservasi',
                DB::raw("to_char(apr.tanggalreservasi,'yyyy-mm-dd') as tanggalreservasi"),
                'apr.type',
                'apr.tipepasien',
                'apr.jenis',
                'apr.tglinput',
                'kp.kelompokpasien',
                'kbs.name as kebangsaan',
                'apr.jam as jamreservasi',
                'pasien.nobpjs',
                'pa.nosurat',
                'pa.nosep',
                'pa.diagawal_nama',
                'pd.tglregistrasi',
                'pd.objectkelompokpasienlastfk',
                'pd.nocmfk',
                'pd.norec as norec_pd',
                DB::raw("pd.tglregistrasi - INTERVAL '1 DAY' as tgldef"),
                DB::raw("to_char(pd.tglregistrasi,'yyyy-mm-dd') as tglkontrol"),
                DB::raw("TO_CHAR(age(pasien.tgllahir), 'YY Thn MM Bln DD Hr') as umur")
            )
            ->leftJoin('riwayatkontrol_t as rk', 'apr.norec', 'rk.antrianpasienregistrasifk')
            ->leftJoin('pasiendaftar_t as pd', 'pd.nocmfk', 'apr.nocmfk')
            ->leftJoin('pasiendaftar_t as pd1', 'pd1.antrianpasienregistrasifk', 'apr.norec')
            ->leftJoin('pasien_m as pasien', 'pasien.id', 'apr.nocmfk')
            ->leftJoin('pegawai_m as dokter', 'dokter.id', 'apr.objectpegawaifk')
            ->leftJoin('pegawai_m as pg', 'pg.id', 'pd.objectpegawaifk')
            ->join('ruangan_m as ruang', 'ruang.id', 'pd.objectruanganlastfk')
            ->join('ruangan_m as ru', 'ru.id', 'rk.objectruanganfk')
            ->leftJoin('jeniskelamin_m as jk', 'jk.id', 'pasien.objectjeniskelaminfk')
            ->leftJoin('kebangsaan_m as kbs', 'kbs.id', 'pasien.objectkebangsaanfk')
            ->leftJoin('kelompokpasien_m as kp', 'kp.id', 'apr.objectkelompokpasienfk')
            ->leftJoin('pemakaianasuransi_t as pa', function ($join) {
                $join->on('pa.nosep', '=', 'rk.nosepasal');
            })
            ->where('apr.kdprofile', $this->kdProfile)
            ->where('apr.statusenabled', true)
            ->where('rk.nobukti', $nobukti)
            ->groupBy(
                'rk.norec',
                'rk.nocmfk',
                'rk.objectpegawaifk',
                'rk.objectruanganfk',
                'rk.kdprofile',
                'rk.nosurat',
                'rk.typekontrol',
                'rk.tglkontrol',
                'rk.tglentry',
                'rk.nosepasal',
                'rk.isterbitsep',
                'rk.nokartu',
                'rk.jenispelayanan',
                'rk.terapi',
                'rk.catatan',
                'rk.diagnosaakhir',
                'rk.indikasikontrol',
                'rk.updated_at',
                'rk.nobukti',
                'rk.created_at',
                'kp.kelompokpasien',
                'pg.namalengkap',
                'ruang.reportdisplay',
                'pasien.namapasien',
                'apr.jam',
                'pasien.tgllahir',
                'jk.jeniskelamin',
                'ruang.namaruangan',
                'dokter.namalengkap',
                'apr.noantrianpoli',
                'apr.norec',
                'kbs.name',
                'apr.noreservasi',
                'apr.tanggalreservasi',
                'apr.type',
                'apr.tipepasien',
                'apr.jenis',
                'apr.namapasien',
                'pasien.nocm',
                'ru.namaruangan',
                'apr.tglinput',
                'pasien.nobpjs',
                'pa.diagawal_nama',
                'pa.nosurat',
                'pa.nosep',
                'pd.tglregistrasi',
                'pd.objectkelompokpasienlastfk',
                'pd.nocmfk',
                'pd.norec',
                DB::raw("pd.tglregistrasi - INTERVAL '1 DAY'"),
                DB::raw("to_char(pd.tglregistrasi,'yyyy-mm-dd')"),
                DB::raw("TO_CHAR(age(pasien.tgllahir), 'YY thn MM Bulan DD Hari')")
            )
            ->orderBy('rk.tglentry', 'desc')
            ->orderBy('apr.tanggalreservasi', 'desc');

        $query = $query->get();

        // dd($query[0]);

        if ($query[0]->objectkelompokpasienlastfk == 2) {
            $objetoRequests = new \Illuminate\Http\Request();
            $objetoRequests['url'] = "SEP/" . $query[0]->nosep;
            $objetoRequests['method'] = "GET";
            $objetoRequests['data'] = null;
            $cariSEP = $this->bridgingBPJSCtrl->bpjsTools($objetoRequests, true);
            $responseSEPVc = json_decode(json_encode($cariSEP, false));
            // dd($responseSEPVc);
            if (empty($responseSEPVc->response)) {
                echo '
                <script language="javascript">
                    window.alert("Terjadi kesalahan");
                    window.close()
                </script>';
                die;
            }

            $res['diagnosa'] = $responseSEPVc->response->diagnosa;
            $res['dpjp'] = $responseSEPVc->response->dpjp->nmDPJP;
        }


        // if($tglentry){
        //     $tglkontrol = $tglentry[0]->tglregistrasi;
        // } else{
        if ($query[0]->nobpjs != null) {

            $objetoRequest = new \Illuminate\Http\Request();
            $objetoRequest['url'] = "RencanaKontrol/ListRencanaKontrol/Bulan/" . date('m', strtotime($query[0]->tglentry)) . "/Tahun/" . date('Y', strtotime($query[0]->tglentry)) . "/Nokartu/" . $query[0]->nobpjs . "/filter/2";

            $objetoRequest['method'] = "GET";
            $objetoRequest['data'] = null;
            $cariSPRI = $this->bridgingBPJSCtrl->bpjsTools($objetoRequest, true);
            $responseSPRIVc = json_decode(json_encode($cariSPRI, false));

            // dd($responseSPRIVc);

            if (isset($responseSPRIVc->metaData)) {
                // dd('Halo');
                for ($q = 0; $q < count($responseSPRIVc->response->list); $q++) {
                    $element = $responseSPRIVc->response->list[$q];
                    if ($element->tglRencanaKontrol == $query[0]->tglkontrol) {
                        $nokontrol = $element->noSuratKontrol;
                        $tglkontrol = $element->tglTerbitKontrol;
                        // dd($tglkontrol);
                    }
                }
            }

        }

        if ($tglkontrol == '') {
            $nocmfk = $query[0]->nocmfk;
            $tglregistrasi = $query[0]->tglregistrasi;

            $tglentry = DB::select(DB::raw("select to_char(tglregistrasi,'yyyy-mm-dd') tglregistrasi from pasiendaftar_t
                where nocmfk = '$nocmfk'
                and statusenabled = true
                and tglregistrasi::date < '$tglregistrasi'::date
                order by tglregistrasi desc limit 1"));

            if ($tglentry) {
                $tglkontrol = $tglentry[0]->tglregistrasi;
            }
        }
        // }



        $qrcode = base64_encode(QrCode::format('svg')->size(200)->errorCorrection('H')->generate("https://simrsbm-test.baliprov.go.id/service/cetak-rencana-kontrol-klaim-poli?norec_pd=" . $query[0]->norec_pd));

        // var_dump($query);

        $res['data'] = $query;
        $res['nokontrol'] = $nokontrol;
        $res['tglkontrol'] = $tglkontrol;
        // dd($res['tglkontrol']);

        $res['qrcode'] = $qrcode;
        $blade = 'report.registrasi.rencana-kontrol-poli';
        // $qrcode = base64_encode(QrCode::format('svg')->size(45)->generate($res['sep']->peserta->noKartu));
        if ($res['pdf'] == 'true') {
            $pdf = App::make('dompdf.wrapper');
            $pdf->setpaper('A4', 'landscape');
            $pdf->loadView(
                $blade,
                array(
                    'profile' => $profile,
                    'pageWidth' => $pageWidth,
                    'res' => $res,
                    'pdf' => true,
                )
            );
            return $pdf->stream();
        }
        if (isset($r['storage'])) {
            $res['storage'] = true;
            $pdf = App::make('dompdf.wrapper');
            $pdf->setpaper('A4', 'landscape');
            // $pdf->setpaper([0, 0, 841.89, 423.15]);
            $pdf->loadView(
                $blade,
                array(
                    'profile' => $profile,
                    'pageWidth' => $pageWidth,
                    'res' => $res,
                    'pdf' => true
                )
            );
            return $pdf->stream();
        }
        $pdf = false;
        return view($blade, compact('profile', 'pageWidth', 'res', 'pdf'));
    }
    public function cetakSuratKontrol(Request $request)
    {
        $noreg = $request['noregistrasi'];
        $norec = $request['norec'];
        $profile = DB::table('profile_m')->where('kdprofile', $this->kdProfile)->first();
        $kdJenisSurat = (int) $this->settingFix('SuratKeteranganKontrol', $profile->id);

        $pageWidth = 950;

        $identitas = collect(DB::select("
            SELECT
            sk.*,
            pg2.namalengkap as namapembuat,
            jp.jenispegawai as jabatan,
            pm.namapasien,
            pm.nocm,
            pm.noidentitas,
            pm.tempatlahir,
            pm.tgllahir,
            jk.jeniskelamin,
            pd.tglregistrasi,
            al.alamatlengkap,
            pj.pekerjaan,
            pg.namalengkap as dokterdpjp,
            pg.nosip
            FROM suratketerangan_t sk
            INNER JOIN pasiendaftar_t pd on pd.norec = sk.pasiendaftarfk
            INNER JOIN pasien_m pm on pm.id = pd.nocmfk
            LEFT JOIN jeniskelamin_m jk on pm.objectjeniskelaminfk = jk.id
            LEFT JOIN pekerjaan_m pj on pj.id = pm.objectpekerjaanfk
            LEFT JOIN alamat_m al on pm.id = al.nocmfk
            LEFT JOIN pegawai_m pg on pg.id = sk.dokterfk
            LEFT JOIN pegawai_m pg2 on pg2.id = sk.pegawaifk
            LEFT JOIN jenispegawai_m jp on jp.id = pg2.objectjenispegawaifk
            WHERE pd.noregistrasi = '$noreg'
            AND sk.norec = '$norec'
            AND jenissuratfk = '$kdJenisSurat'
            order by sk.tglsurat desc
        "))->first();

        $dataImg = DB::connection('mongodb')
            ->table('TandaTangan')
            ->where('pegawaifk', (int) $identitas->dokterfk)
            ->where('statusenabled', true)
            ->where('kdprofile', (int) $this->kdProfile)
            ->first();

        $img = null;
        if (!empty($dataImg)) {
            $img = $dataImg['ttd'];
        }

        $dataReport = array(
            'namaprofile' => $profile->namalengkap,
            'alamat' => $profile->alamatlengkap,
            'identitas' => $identitas,
            'ttdimg' => $img
        );
        if ($request['pdf']) {
            $pdf = App::make('dompdf.wrapper');
            $pdf->loadView(
                'report.emr.suratketerangankontrol',
                array(
                    'dataReport' => $dataReport,
                    'pageWidth' => $pageWidth,
                    'profile' => $profile,
                    'res' => array(
                        'pdf' => true
                    ),
                )
            );
            return $pdf->stream();
        }
        return view(
            'report.emr.suratketerangankontrol',
            compact('dataReport', 'pageWidth', 'profile')
        );
    }
    public static function getUmurna($tgllahir, $tglregis)
    {
        $data = DB::select(DB::raw("
            SELECT
            EXTRACT (YEAR FROM AGE('$tglregis', '$tgllahir' )) || ' Tahun ' as thnumur,
            EXTRACT (MONTH  FROM AGE('$tglregis', '$tgllahir' )) || ' Bulan ' as blnumur,
            EXTRACT (DAY  FROM  AGE('$tglregis', '$tgllahir' )) || ' Hari' as hrumur
        "));
        $res['umurtahun'] = $data[0]->thnumur;
        $res['umurbulan'] = $data[0]->blnumur;
        $res['umurhari'] = $data[0]->hrumur;
        return $res;
    }

    public function cetakSPRI(Request $request)
    {
        $req = $request->all();

        $profile = collect(DB::select("
            select * from profile_m where id = $this->kdProfile limit 1
            "))->first();

        $dataImg = DB::connection('mongodb')
            ->table('TandaTangan')
            ->where('pegawaifk', (int) $req['iddok'])
            ->where('statusenabled', true)
            ->where('kdprofile', (int) $this->kdProfile)
            ->first();

        $img = null;
        if (!empty($dataImg)) {
            $img = $dataImg['ttd'];
        }

        $pageWidth = 950;
        $dataReport = array(
            'datas' => $req,
            'ttdimg' => $img
        );
        $pdf = App::make('dompdf.wrapper');

        $pdf->loadView(
            'report.registrasi.cetak-skdp',
            array(
                'dataReport' => $dataReport,
                'pageWidth' => $pageWidth,
                'profile' => $profile,
                'res' => array(
                    'pdf' => true
                ),
            )
        );

        return $pdf->stream();
        // return view('report.registrasi.cetak-skdp',
        //     compact('dataReport', 'pageWidth','profile'));
    }

    public function cetakResumeMedis(Request $request)
    {

        $profile = DB::table('profile_m')->where('kdprofile', $this->kdProfile)->first();

        $pageWidth = 950;

        $dataReport = array(
            'namaprofile' => $profile->namalengkap,
            'alamat' => $profile->alamatlengkap,
        );

        if ($request['pdf']) {
            $pdf = App::make('dompdf.wrapper');
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadView(
                'report.emr.resumemedis',
                array(
                    'dataReport' => $dataReport,
                    'pageWidth' => $pageWidth,
                    'profile' => $profile,
                    'res' => array(
                        'pdf' => true
                    ),
                )
            );
            return $pdf->stream();
        }
        return view(
            'report.emr.resumemedis',
            compact('dataReport', 'pageWidth', 'profile')
        );
    }

    public function cetakRujukan(Request $request)
    {
        $req = $request->all();

        $profile = collect(DB::select("
            select * from profile_m where id = $this->kdProfile limit 1
            "))->first();



        $pageWidth = 950;
        $dataReport = array(
            'datas' => $req,
        );
        $dataReport['datas']['namappkRumahSakit'] = $this->settingFix('BPJS_namaPPKRujukan');

        $pdf = App::make('dompdf.wrapper');

        $pdf->loadView(
            'report.registrasi.cetak-rujukan',
            array(
                'dataReport' => $dataReport,
                'pageWidth' => $pageWidth,
                'profile' => $profile,
                'res' => array(
                    'pdf' => true
                ),
            )
        );

        return $pdf->stream();
    }


    public function getResep(Request $request)
    {
        $tindakanResep = DB::table('pelayananpasien_t as pp')
            ->join('antrianpasiendiperiksa_t as apd', 'apd.norec', '=', 'pp.noregistrasifk')
            ->join('produk_m as prd', 'prd.id', '=', 'pp.produkfk')
            ->join('ruangan_m as ru', 'ru.id', '=', 'apd.objectruanganfk')
            ->join('strukresep_t as sr', function ($join) {
                $join->on('sr.norec', '=', 'pp.strukresepfk')
                    ->whereNull('sr.orderfk');
            })
            ->select(
                'prd.namaproduk',
                'pp.tglpelayanan',
                'ru.namaruangan',
                'pp.strukresepfk',
                'pp.jumlah',
                DB::raw("
                (
                    (pp.hargasatuan  - case when pp.hargadiscount is null then 0 else pp.hargadiscount end)
                     * pp.jumlah)
                + (case when pp.jasa is not null then pp.jasa else 0 end)

                 as total
                 ,'Selesai' as status")
            )
            ->distinct()
            ->whereNull('pp.strukorderfk')
            ->where('pp.statusenabled', true)
            ->where('pp.kdprofile', $this->kdProfile)
            ->where('apd.noregistrasifk', $request['norec_pd'])
            ->orderByDesc('pp.tglpelayanan')
            ->get();

        $set = json_decode($this->settingFix('kelompokTransaksiOrderResep'));
        $orderResep = DB::table('orderpelayanan_t as op')
            ->join('strukorder_t as so', 'so.norec', '=', 'op.strukorderfk')
            ->join('produk_m as prd', 'prd.id', '=', 'op.objectprodukfk')
            ->join('ruangan_m as ru', 'ru.id', '=', 'op.objectruanganfk')
            ->select(
                'prd.namaproduk',
                'so.tglorder as tglpelayanan',
                'ru.namaruangan',
                'so.norec as strukresepfk',
                'op.jumlah',
                DB::raw("

                    (
                        (op.hargasatuan  - case when op.hargadiscount is null then 0 else op.hargadiscount end)
                         * op.jumlah)

                     as total
                     ,'Pending' as status")
            )
            ->distinct()
            ->where('so.statusenabled', true)
            ->where('so.kdprofile', $this->kdProfile)
            ->where('so.noregistrasifk', $request['norec_pd'])
            ->where('so.objectkelompoktransaksifk', $set->objectkelompoktransaksifk)
            ->where('so.statusorder', $this->settingFix('statusMenungguApotik'))
            ->orderByDesc('so.tglorder')
            ->get();

        $resep = [];
        foreach ($tindakanResep as $items) {
            if ($items->strukresepfk == null) {
                $tindakan[] = $items;
            } else {
                $resep[] = $items;
            }
        }
        foreach ($orderResep as $items) {
            $resep[] = $items;
        }

        return $this->respond($resep);
    }

    public function getMetodeEdukasi()
    {
        $data["metode"] = [
            "Diskusi",
            "Audio Visual",
            "Demonstrasi",
            "Lembar Balik",
            "Ceramah",
            "Booklet",
            "Praktek Langsung",
            "Leaflet"
        ];
        $data["response"] = [
            "Tidak respon sama sekali (tidak ada antusiasme dan keinginan belajar)",
            "Tidak paham (ingin belajar tapi kesulitan mengerti)",
            "Paham hal yang di ajarkan, tapi tidak bisa menjelaskan sendiri",
            "Dapat menjelaskan apa yang telah diajarkan, tapi harus dibantu edukator",
            "Dapat menjelaskan apa yang di ajarkan tanpa dibantu"
        ];
        return $data;
    }

    public function cetakFormulirTranstorachaEchoBayi(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        // $sonograph = $datas['sonographer'];
        $profile = $this->profile();

        // dd(compact('profile', 'data', 'pasien'));

        return view('report.emr.formulir-transtoracha-echo-bayi', compact('profile', 'data', 'pasien'));
    }

    public function cetakFormulirTranstorachaEchoDewasa(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        // $sonograph = $datas['sonographer'];
        $profile = $this->profile();

        // dd(compact('profile', 'data', 'pasien'));

        return view('report.emr.formulir-transtoracha-echo-dewasa', compact('profile', 'data', 'pasien'));
    }

    public function cetakFormulirLowerExtermityDuplexUltrasoundUSGDoppler(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        // $sonograph = $datas['sonographer'];
        $profile = $this->profile();

        // dd(compact('profile', 'data', 'pasien'));

        return view('report.emr.formulir-LowerExtermityDuplexUltrasoundUSGDoppler', compact('profile', 'data', 'pasien'));
    }

    public function cetakFormulirCarotidDuplexUltrasound(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        // dd(compact('profile', 'data', 'pasien'));

        return view('report.emr.formulir-carotid-duplex-ultrasound', compact('profile', 'data', 'pasien'));
    }

    public function cetakFormulirHasilPemeriksaanEkg(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $profile = $this->profile();

        // dd(compact('profile', 'data', 'pasien'));

        return view('report.emr.formulir-hasil-pemeriksaan-ekg', compact('profile', 'data', 'pasien'));
    }

    public function cektakFormulirBuktiPelayananCanggih(Request $request)
    {
        $datas = $this->init($request);
        $data = $datas['datas'];
        $pasien = $datas['pasien'];
        $collection = $request['collection'];

        $dataQR = [
            "nocm" => isset($data['pasien']['nocm']) ? $data['pasien']['nocm'] : '',
            "namaruangan" => $data['registrasi']['namaruangan'],
            "dpjp" => $data['registrasi']['dokter'],
            "tglberkunjung" => date("Y-m-d", strtotime($data['jamKunjungan'])),
            "tglpulang" => date("Y-m-d", strtotime($data['jamSelesai'])),
            "created_at" => date("Y-m-d", strtotime($data['created_at'])),
            "type" => $collection,
        ];
        $stringQR = $collection . ';' . $data['_id'];
        $encryptQR = base64_encode($stringQR);

        // Prevent link to encoded
        $iswna = ($request !== null && isset($request['wna'])) ? $request['wna'] : false;
        $pasien = $dataQR;
        $pasien['tte'] = route('dokumen.signature') . '?key=' . $encryptQR . '&a=' . $iswna;

        $profile = $this->profile();

        $canvasPNG = new Png($pasien['tte']);
        $canvasPNG->setMargin(5);
        $canvasPNG->setSize(130);

        $canvasPNG->setErrorCorrectionLevel(new ErrorCorrectionLevelLow);
        $writer = new PngWriter();
        $resultBarcode = $writer->write($canvasPNG);

        // Encode to base64 for display
        $qrcode = base64_encode($resultBarcode->getString());

        return view('report.emr.formulir-bukti-pelayanan-canggih', compact('profile', 'data', 'pasien', 'qrcode'));
    }

    public function generateAllRingkasan(Request $req)
    {
        ini_set('max_execution_time', 10000);
        $tglDef1 = '2025-01-05';
        $tglDef2 = '2025-01-08';
        if (isset($req['tglAwal']) && $req['tglAwal'] != '') {
            $tglDef1 = $req['tglAwal'];
        }

        if (isset($req['tglAkhir']) && $req['tglAkhir'] != '') {
            $tglDef2 = $req['tglAkhir'];
        }

        $filterDepart = explode(',', $this->settingFix('kdDepartemenRawatJalanFix'));
        // return $filterDepart;
        $dataPasiens = DB::table('pasiendaftar_t as pd')
            ->select('pd.norec', 'ru.namaruangan', 'apd.iskonsul', 'pd.nocmfk', 'apd.norec as norecapd', 'pd.tglregistrasi', 'pd.noregistrasi')
            ->leftJoin('antrianpasiendiperiksa_t as apd', 'apd.noregistrasifk', 'pd.norec')
            ->leftJoin('ruangan_m as ru', 'ru.id', 'apd.objectruanganfk')
            // ->where('pd.statusenabled', true)
            // ->where('apd.statusenabled', true)
            ->whereIn('ru.objectdepartemenfk', [18, 9])
            ->whereIn('ru.id', [281, 366, 207, 407])
            ->whereBetween('pd.tglregistrasi', [$tglDef1, $tglDef2])
            // ->whereDate('pd.tglregistrasi', '<', $tglDef2) // <-- one Day
            // ->whereDate('pd.tglregistrasi', '>', $tglDef1)
            // ->whereDate('pd.tglregistrasi', '<', $tglDef1) // <-- Full Generate
            ->get();

        // return $dataPasiens;
        $ringkasans = DB::connection('mongodb')
            ->table('RingkasanKeluar')
            ->select('registrasi')
            ->whereIn('registrasi.objectruanganfk', [281, 366, 207, 407])
            ->whereBetween('registrasi.tglregistrasi', [$tglDef1 . " 00:00:00", $tglDef2 . " 23:59:59"])
            ->get()
            ->pluck('registrasi')
            ->pluck('norec_pd')
            ->toArray();

        // return count($dataPasiens) - count($ringkasans);

        // $cppt = DB::connection('mongodb')
        // ->table('CatatanPerkembanganPasienTerintegrasi')
        // ->where('pasien.nocmfk', $dtpasien->nocmfk)
        // ->where('profile.kdprofile', $this->kdProfile)
        // ->where('registrasi.norec_pd', '=', $dtpasien->norec)
        // ->where('statusenabled', true)
        // ->orderBy('created_at', 'DESC')
        // ->get();

        // $cpptDetails = DB::connection('mongodb')
        // ->table('CPPTDetail')
        // ->where('nocmfk', $dtpasien->nocmfk)
        // ->where('kdprofile', $this->kdProfile)
        // ->where('statusenabled', true)
        // ->where('norec_pd', '=', $dtpasien->norec)
        // ->where('flag', '=', 'dokter')
        // ->orderBy('created_at', 'DESC')
        // ->get();

        // if(count($cppt) > 0) {
        //     $cppt = $cppt->toArray();
        //     $cpptDetails = $cpptDetails->toArray();
        //     foreach ($cppt as $k => $c) {
        //         $cppt[$k]['details'] = [];
        //         foreach ($cpptDetails as $z => $x) {
        //             if ($c['emrpasienfk'] == $cpptDetails[$z]['emrpasienfk']) {
        //                 $cppt[$k]['details'][] = $cpptDetails[$z];
        //             }
        //         }
        //     }
        //     // return $cppt;
        //     if(count($cppt[0]['details']) > 0) {
        //         $used = $cppt[0];
        //     }else {
        //         foreach($cppt as $nk => $nd) {
        //             if(count($nd['details']) > 0) {
        //                 $used = $nd;
        //                 break;
        //             }
        //         }
        //     }
        // }

        // ->pluck('noregistrasi');
        // return $ringkasans;
        // return count($dataPasiens) - count($ringkasans);
        $l = 0;
        return $dataPasiens;
        foreach ($dataPasiens as $dtpasien) {
            // if($dtpasien->norec == "04e8ef44-6991-4946-9146-8270bb2cf580") return $dtpasien;
            // return "gaada";
            if (!in_array($dtpasien->norec, $ringkasans)) {

                $cppt = DB::connection('mongodb')
                    ->table('CatatanPerkembanganPasienTerintegrasi')
                    ->where('registrasi.norec_pd', '=', $dtpasien->norec)
                    ->get();

                $asmed = DB::connection('mongodb')
                    ->table('AsesmenMedisRawatJalan')
                    ->where('pasien.nocmfk', $dtpasien->nocmfk)
                    ->where('profile.kdprofile', $this->kdProfile)
                    ->where('statusenabled', true)
                    ->where('registrasi.norec_pd', '=', $dtpasien->norec)
                    ->whereNull('namatemplate')
                    ->orderByDesc('created_at')
                    ->get();
                return $asmed;
                $l++;
            }
        }
        return $l;
        $rawBackup = [];
        $lastNorecPD = null;
        DB::beginTransaction();
        // try {
        //     foreach($dataPasiens as $kdtp => $dtpasien) {
        //         // continue;
        //         // if($lastNorecPD != $dtpasien->norec) {
        //         $notCPPT = [
        //             "KEMOTERAPI",
        //             "POLI KEDOKTERAN NUKLIR",
        //             "POLI FISIOTERAPI",
        //             "HEMODIALISIS"
        //         ];
        //         $collection = null;
        //         // TAKE DATA FROM CPPT AND ASSESMENT MEDIS
        //         $used = null;
        //         if(!in_array(strtoupper($dtpasien->namaruangan), $notCPPT)) {
        //             $getRingkasan = DB::connection('mongodb')
        //             ->table('RingkasanKeluar')
        //             ->where('registrasi.norec_pd', $dtpasien->norec)
        //             ->where('registrasi.norec_apd', $dtpasien->norecapd)
        //             ->where('profile.kdprofile', $this->kdProfile)
        //             ->latest()
        //             ->first();
        //             // return $getRingkasan;

        //             if(!isset($getRingkasan)) {
        //                 $check = DB::table('pasiendaftar_t')
        //                 ->where('nocmfk', $dtpasien->nocmfk)
        //                 ->limit(2)
        //                 ->count();

        //                 $cppt = DB::connection('mongodb')
        //                 ->table('CatatanPerkembanganPasienTerintegrasi')
        //                 ->where('pasien.nocmfk', $dtpasien->nocmfk)
        //                 ->where('profile.kdprofile', $this->kdProfile)
        //                 ->where('statusenabled', true)
        //                 ->where('registrasi.norec_pd', '=', $dtpasien->norec)
        //                 ->orderBy('created_at', 'DESC')
        //                 ->get();

        //                 $cpptDetails = DB::connection('mongodb')
        //                 ->table('CPPTDetail')
        //                 ->where('nocmfk', $dtpasien->nocmfk)
        //                 ->where('kdprofile', $this->kdProfile)
        //                 ->where('statusenabled', true)
        //                 ->where('norec_pd', '=', $dtpasien->norec)
        //                 ->where('flag', '=', 'dokter')
        //                 ->orderBy('created_at', 'DESC')
        //                 ->get();

        //                 if(count($cppt) > 0) {
        //                     $cppt = $cppt->toArray();
        //                     $cpptDetails = $cpptDetails->toArray();
        //                     foreach ($cppt as $k => $c) {
        //                         $cppt[$k]['details'] = [];
        //                         foreach ($cpptDetails as $z => $x) {
        //                             if ($c['emrpasienfk'] == $cpptDetails[$z]['emrpasienfk']) {
        //                                 $cppt[$k]['details'][] = $cpptDetails[$z];
        //                             }
        //                         }
        //                     }
        //                     // return $cppt;
        //                     if(count($cppt[0]['details']) > 0) {
        //                         $used = $cppt[0];
        //                     }else {
        //                         foreach($cppt as $nk => $nd) {
        //                             if(count($nd['details']) > 0) {
        //                                 $used = $nd;
        //                                 break;
        //                             }
        //                         }
        //                     }
        //                 }

        //                 // if > 1 = CPPT else Assesment ( kunj 1 ) but still take CPPT if asmed and cppt
        //                 if($check > 1) {
        //                     if( count($cppt) > 0 && count($cppt[0]['details']) > 0 ) {
        //                         // SEND DATA
        //                         $tgl = date('Y-m-d H:i:s', strtotime($used['details'][0]['tgl']));
        //                         $object = [
        //                             "detailDS" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADiagnosaSekunder" => ""
        //                                 ]
        //                             ],
        //                             "detailDT" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADeskripsiTindakan" => ""
        //                                 ]
        //                             ],
        //                             "waktuTataLaksana" => $tgl,
        //                             "waktuKontrol" => $tgl,
        //                             "jamKedatangan" => $tgl,
        //                             "jamAsesmenAwal" => $tgl,
        //                             "riwayatkeluar" => $used['riwayatkeluar'] ?? null,
        //                             "statuskeluar" => $used['statuskeluar'] ?? null,
        //                             "perlukontrol" => $used['perlukontrol'] ?? null,
        //                             "tanggalKedatangan" => $tgl,
        //                             "dpjpUtama" => $used['details'][0]['dokterDPJP'],
        //                             "TAKondisiSaatMasuk" => '',
        //                             "TADiagnosisPrimer" => $used['details'][0]['A'],
        //                             "gcse" => $used['gcse'] ?? null,
        //                             "gcsv" => $used['gcsv'] ?? null,
        //                             "gcsm" => $used['gcsm'] ?? null,
        //                             "kesanUmum" => $used['keadaanumumobgyn'] ?? null,
        //                             "nadi" => $used['nadi'] ?? null,
        //                             "nafas" => $used['nafas'] ?? null,
        //                             "celcius" => $used['celcius'] ?? null,
        //                             "tekananDarah" => $used['tekananDarah'] ?? null,
        //                             "anamnesis" => $used['details'][0]['S'] ?? null,
        //                             "pemeriksaanfisik" => $used['details'][0]['O'] ?? null,
        //                             "intruksi" => $used['details'][0]['P'] ?? null,
        //                             "hasilpemeriksaanpenunjang" => ''
        //                         ];

        //                         $object['nocm'] = $used['pasien']['nocm'];
        //                         $object['pasien'] = $used['pasien'];
        //                         $object['registrasi'] = $used['registrasi'];
        //                         $object['user_input'] = $used['user_input'];
        //                         $object['profile'] = $used['profile'];

        //                         $sendData = [
        //                             'id' => '',
        //                             'norec_emr' => '',
        //                             'collection' => 'RingkasanKeluar',
        //                             'url_form' => 'module-emr-profile-pasien-page-emr-ringkasan-keluar',
        //                             'name_form' => 'Ringkasan Keluar',
        //                             'jenis_emr' => 'asesmen_medis',
        //                             'data' => $object
        //                         ];

        //                         $res = $this->saveForRingkasan($sendData);
        //                     }
        //                 }else {
        //                     $asmed = DB::connection('mongodb')
        //                     ->table('AsesmenMedisRawatJalan')
        //                     ->where('pasien.nocmfk', $dtpasien->nocmfk)
        //                     ->where('profile.kdprofile', $this->kdProfile)
        //                     ->where('statusenabled', true)
        //                     ->where('registrasi.norec_pd', '=', $dtpasien->norec)
        //                     ->whereNull('namatemplate')
        //                     ->orderByDesc('created_at')
        //                     ->get();

        //                     // DATA ASMED
        //                     if(count($asmed) > 0 && (count($cppt) > 0 && count($cppt[0]['details']) == 0) ) {
        //                         $used = $asmed[0]; //terbaru / latest / paling atas / everything
        //                         $tgl = date('Y-m-d H:i:s', strtotime($used['tanggalKedatangan']));
        //                         $dpjp = [
        //                             "value" => $used['user_input']['pegawaifk'],
        //                             "label" => $used['user_input']['namalengkap']
        //                         ];
        //                         $fisik = '';
        //                         $fisik .= !empty($used['celcius']) ? "Suhu : {$used['celcius']} °C\n" : "Suhu : -\n";
        //                         $fisik .= !empty($used['nadi']) ? "Nadi : {$used['nadi']} x/mnt\n" : "Nadi : -\n";
        //                         $fisik .= !empty($used['nafas']) ? "Pernafasan : {$used['nafas']} x/mnt\n" : "Pernafasan : -\n";
        //                         $fisik .= !empty($used['tekananDarah']) ? "Tekanan Darah : {$used['tekananDarah']} mmHg\n" : "Tekanan Darah : -\n";
        //                         $fisik .= !empty($used['tinggiBadan']) ? "Tinggi Badan : {$used['tinggiBadan']} Cm\n" : "Tinggi Badan : -\n";
        //                         $fisik .= !empty($used['beratBadan']) ? "Berat Badan : {$used['beratBadan']} Kg\n" : "Berat Badan : -\n";
        //                         $fisik .= !empty($used['spo2']) ? "SPO2 : {$used['spo2']} %\n" : '';

        //                         $object = [
        //                             "detailDS" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADiagnosaSekunder" => ""
        //                                 ]
        //                             ],
        //                             "detailDT" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADeskripsiTindakan" => ""
        //                                 ]
        //                             ],
        //                             "waktuTataLaksana" => $tgl,
        //                             "waktuKontrol" => $tgl,
        //                             "jamKedatangan" => $tgl,
        //                             "jamAsesmenAwal" => $tgl,
        //                             "riwayatkeluar" => $used['riwayatkeluar'] ?? null,
        //                             "statuskeluar" => $used['statuskeluar'] ?? null,
        //                             "perlukontrol" => $used['perlukontrol'] ?? null,
        //                             "tanggalKedatangan" => $tgl,
        //                             "dpjpUtama" => $dpjp,
        //                             "TAKondisiSaatMasuk" => '',
        //                             "TADiagnosisPrimer" => $used['TADiagnosa'],
        //                             "gcse" => $used['gcse'] ?? null,
        //                             "gcsv" => $used['gcsv'] ?? null,
        //                             "gcsm" => $used['gcsm'] ?? null,
        //                             "kesanUmum" => $used['keadaanumum'] ?? null,
        //                             "nadi" => $used['nadi'] ?? null,
        //                             "nafas" => $used['nafas'] ?? null,
        //                             "celcius" => $used['celcius'] ?? null,
        //                             "tekananDarah" => $used['tekananDarah'] ?? null,
        //                             "anamnesis" => $used['anamnesis'] ?? null,
        //                             "pemeriksaanfisik" => $fisik,
        //                             "intruksi" => $used['instruksiAsesmen'],
        //                             "hasilpemeriksaanpenunjang" => isset($used['hasilpemeriksaanpenunjang']) ? $used['hasilpemeriksaanpenunjang'] : ''
        //                         ];

        //                         $object['nocm'] = $used['pasien']['nocm'];
        //                         $object['pasien'] = $used['pasien'];
        //                         $object['registrasi'] = $used['registrasi'];
        //                         $object['user_input'] = $used['user_input'];
        //                         $object['profile'] = $used['profile'];

        //                         $sendData = [
        //                             'id' => '',
        //                             'norec_emr' => '',
        //                             'collection' => 'RingkasanKeluar',
        //                             'url_form' => 'module-emr-profile-pasien-page-emr-ringkasan-keluar',
        //                             'name_form' => 'Ringkasan Keluar',
        //                             'jenis_emr' => 'asesmen_medis',
        //                             'data' => $object
        //                         ];

        //                         $res = $this->saveForRingkasan($sendData);
        //                     }elseif(count($asmed) > 0 && (count($cppt) > 0 && count($cppt[0]['details']) > 0)) {
        //                         // DATA CPPT
        //                         $tgl = date('Y-m-d H:i:s', strtotime($used['details'][0]['tgl']));
        //                         $object = [
        //                             "detailDS" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADiagnosaSekunder" => ""
        //                                 ]
        //                             ],
        //                             "detailDT" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADeskripsiTindakan" => ""
        //                                 ]
        //                             ],
        //                             "waktuTataLaksana" => $tgl,
        //                             "waktuKontrol" => $tgl,
        //                             "jamKedatangan" => $tgl,
        //                             "jamAsesmenAwal" => $tgl,
        //                             "riwayatkeluar" => $used['riwayatkeluar'] ?? null,
        //                             "statuskeluar" => $used['statuskeluar'] ?? null,
        //                             "perlukontrol" => $used['perlukontrol'] ?? null,
        //                             "tanggalKedatangan" => $tgl,
        //                             "dpjpUtama" => $used['details'][0]['dokterDPJP'],
        //                             "TAKondisiSaatMasuk" => '',
        //                             "TADiagnosisPrimer" => $used['details'][0]['A'],
        //                             "gcse" => $used['gcse'] ?? null,
        //                             "gcsv" => $used['gcsv'] ?? null,
        //                             "gcsm" => $used['gcsm'] ?? null,
        //                             "kesanUmum" => $used['keadaanumumobgyn'] ?? null,
        //                             "nadi" => $used['nadi'] ?? null,
        //                             "nafas" => $used['nafas'] ?? null,
        //                             "celcius" => $used['celcius'] ?? null,
        //                             "tekananDarah" => $used['tekananDarah'] ?? null,
        //                             "anamnesis" => $used['details'][0]['S'] ?? null,
        //                             "pemeriksaanfisik" => $used['details'][0]['O'] ?? null,
        //                             "intruksi" => $used['details'][0]['P'] ?? null,
        //                             "hasilpemeriksaanpenunjang" => ''
        //                         ];

        //                         $object['nocm'] = $used['pasien']['nocm'];
        //                         $object['pasien'] = $used['pasien'];
        //                         $object['registrasi'] = $used['registrasi'];
        //                         $object['user_input'] = $used['user_input'];
        //                         $object['profile'] = $used['profile'];

        //                         $sendData = [
        //                             'id' => '',
        //                             'norec_emr' => '',
        //                             'collection' => 'RingkasanKeluar',
        //                             'url_form' => 'module-emr-profile-pasien-page-emr-ringkasan-keluar',
        //                             'name_form' => 'Ringkasan Keluar',
        //                             'jenis_emr' => 'asesmen_medis',
        //                             'data' => $object
        //                         ];

        //                         $res = $this->saveForRingkasan($sendData);
        //                     }else {
        //                         // DATA CPPT
        //                         if(count($cppt) > 0 && count($cppt[0]['details']) > 0) {
        //                             $tgl = date('Y-m-d H:i:s', strtotime($used['details'][0]['tgl']));
        //                             $object = [
        //                                 "detailDS" => [
        //                                     [
        //                                         "no" => 1,
        //                                         "TADiagnosaSekunder" => ""
        //                                     ]
        //                                 ],
        //                                 "detailDT" => [
        //                                     [
        //                                         "no" => 1,
        //                                         "TADeskripsiTindakan" => ""
        //                                     ]
        //                                 ],
        //                                 "waktuTataLaksana" => $tgl,
        //                                 "waktuKontrol" => $tgl,
        //                                 "jamKedatangan" => $tgl,
        //                                 "jamAsesmenAwal" => $tgl,
        //                                 "riwayatkeluar" => $used['riwayatkeluar'] ?? null,
        //                                 "statuskeluar" => $used['statuskeluar'] ?? null,
        //                                 "perlukontrol" => $used['perlukontrol'] ?? null,
        //                                 "tanggalKedatangan" => $tgl,
        //                                 "dpjpUtama" => $used['details'][0]['dokterDPJP'],
        //                                 "TAKondisiSaatMasuk" => '',
        //                                 "TADiagnosisPrimer" => $used['details'][0]['A'],
        //                                 "gcse" => $used['gcse'] ?? null,
        //                                 "gcsv" => $used['gcsv'] ?? null,
        //                                 "gcsm" => $used['gcsm'] ?? null,
        //                                 "kesanUmum" => $used['keadaanumumobgyn'] ?? null,
        //                                 "nadi" => $used['nadi'] ?? null,
        //                                 "nafas" => $used['nafas'] ?? null,
        //                                 "celcius" => $used['celcius'] ?? null,
        //                                 "tekananDarah" => $used['tekananDarah'] ?? null,
        //                                 "anamnesis" => $used['details'][0]['S'] ?? null,
        //                                 "pemeriksaanfisik" => $used['details'][0]['O'] ?? null,
        //                                 "intruksi" => $used['details'][0]['P'] ?? null,
        //                                 "hasilpemeriksaanpenunjang" => ''
        //                             ];

        //                             $object['nocm'] = $used['pasien']['nocm'];
        //                             $object['pasien'] = $used['pasien'];
        //                             $object['registrasi'] = $used['registrasi'];
        //                             $object['user_input'] = $used['user_input'];
        //                             $object['profile'] = $used['profile'];

        //                             $sendData = [
        //                                 'id' => '',
        //                                 'norec_emr' => '',
        //                                 'collection' => 'RingkasanKeluar',
        //                                 'url_form' => 'module-emr-profile-pasien-page-emr-ringkasan-keluar',
        //                                 'name_form' => 'Ringkasan Keluar',
        //                                 'jenis_emr' => 'asesmen_medis',
        //                                 'data' => $object
        //                             ];

        //                             $res = $this->saveForRingkasan($sendData);
        //                         }
        //                     }
        //                 }
        //             }
        //         }else {
        //             // HEMODIALISIS
        //             if(strtoupper($dtpasien->namaruangan) == 'HEMODIALISIS') {
        //                 // Because hemo will always make Asmed Hemo ( cenah )
        //                 // soo take one
        //                 $getRingkasan = DB::connection('mongodb')
        //                 ->table('RingkasanKeluar')
        //                 ->where('registrasi.norec_pd', $dtpasien->norec)
        //                 ->where('registrasi.norec_apd', $dtpasien->norecapd)
        //                 ->where('profile.kdprofile', $this->kdProfile)
        //                 ->latest()
        //                 ->first();

        //                 if(!isset($getRingkasan)) {
        //                     $used = DB::connection('mongodb')
        //                     ->table('AsesmenAwalMedisHemodialisa')
        //                     ->where('registrasi.norec_pd', $dtpasien->norec)
        //                     ->where('pasien.nocmfk', $dtpasien->nocmfk)
        //                     ->orderBy('created_at', 'desc')
        //                     ->first();

        //                     if(isset($used)) {
        //                         $dpjp = [
        //                             "value" => $used['user_input']['pegawaifk'],
        //                             "label" => $used['user_input']['namalengkap']
        //                         ];
        //                         $fisik = '';
        //                         $fisik .= !empty($used['TBcelciusTTV']) ? "Suhu : {$used['TBcelciusTTV']} °C\n" : "Suhu : -\n";
        //                         $fisik .= !empty($used['TBprTTV']) ? "Nadi : {$used['TBprTTV']} x/mnt\n" : "Nadi : -\n";
        //                         $fisik .= !empty($used['TBrrTTV']) ? "Pernafasan : {$used['TBrrTTV']} x/mnt\n" : "Pernafasan : -\n";
        //                         $fisik .= !empty($used['TBtekananDarahTTV']) ? "Tekanan Darah : {$used['TBtekananDarahTTV']} mmHg\n" : "Tekanan Darah : -\n";
        //                         $fisik .= !empty($used['TBSTinggiBadanSN']) ? "Tinggi Badan : {$used['TBSTinggiBadanSN']} Cm\n" : "Tinggi Badan : -\n";
        //                         $fisik .= !empty($used['TBSBeratBadanSaatIni']) ? "Berat Badan : {$used['TBSBeratBadanSaatIni']} Kg\n" : "Berat Badan : -\n";
        //                         $fisik .= !empty($used['TBnsao2TTV']) ? "SPO2 : {$used['TBnsao2TTV']} %\n" : '';
        //                         // SEND DATA
        //                         $tgl = date('Y-m-d H:i:s', strtotime($used['HjamAW']));
        //                         $object = [
        //                             "detailDS" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADiagnosaSekunder" => ""
        //                                 ]
        //                             ],
        //                             "detailDT" => [
        //                                 [
        //                                     "no" => 1,
        //                                     "TADeskripsiTindakan" => ""
        //                                 ]
        //                             ],
        //                             "waktuTataLaksana" => $tgl,
        //                             "waktuKontrol" => $tgl,
        //                             "jamKedatangan" => $tgl,
        //                             "jamAsesmenAwal" => $tgl,
        //                             "riwayatkeluar" => null,
        //                             "statuskeluar" => null,
        //                             "perlukontrol" => null,
        //                             "tanggalKedatangan" => $tgl,
        //                             "dpjpUtama" => $dpjp,
        //                             "TAKondisiSaatMasuk" => '',
        //                             "TADiagnosisPrimer" => $used['TADiagnosis'] ?? '',
        //                             "gcse" => $used['TBeGCS'] ?? '',
        //                             "gcsv" => $used['TBvGCS'] ?? '',
        //                             "gcsm" => $used['TBmGCS'] ?? '',
        //                             "kesanUmum" => $used['CBKU'] ?? '',
        //                             "nadi" => $used['TBprTTV'] ?? '',
        //                             "nafas" => $used['TBrrTTV'] ?? '',
        //                             "celcius" => $used['TBcelciusTTV'] ?? '',
        //                             "tekananDarah" => $used['TBtekananDarahTTV'] ?? '',
        //                             "anamnesis" => $used['TAAnamnesis'] ?? '',
        //                             "pemeriksaanfisik" => $fisik,
        //                             "intruksi" => $used['TAInstruksi'] ?? '',
        //                             "hasilpemeriksaanpenunjang" => $used['TAhpp'] ?? ''
        //                         ];

        //                         $object['nocm'] = $used['pasien']['nocm'];
        //                         $object['pasien'] = $used['pasien'];
        //                         $object['registrasi'] = $used['registrasi'];
        //                         $object['user_input'] = $used['user_input'];
        //                         $object['profile'] = $used['profile'];

        //                         $sendData = [
        //                             'id' => '',
        //                             'norec_emr' => '',
        //                             'collection' => 'RingkasanKeluar',
        //                             'url_form' => 'module-emr-profile-pasien-page-emr-ringkasan-keluar',
        //                             'name_form' => 'Ringkasan Keluar',
        //                             'jenis_emr' => 'asesmen_medis',
        //                             'data' => $object
        //                         ];

        //                         $res = $this->saveForRingkasan($sendData);
        //                         // return $res;
        //                     }
        //                 }
        //             }else if(strtoupper($dtpasien->namaruangan) == 'POLI KEDOKTERAN NUKLIR') {
        //                 // FIELD NYA BELUM TAU
        //             }else if (strtoupper($dtpasien->namaruangan) == 'KEMOTERAPI') {
        //                 // Belum tau ambil form yg mana
        //             }
        //         }

        //         if(isset($res)) {
        //             $res = json_decode($res, true);
        //         }
        //         $lastNorecPD = $dtpasien->norec;
        //         $rawBackup[$kdtp]['data_pasien'] = $dtpasien;
        //         $rawBackup[$kdtp]['id_collection'] = isset($res) ? $res['response']['id'] : (isset($getRingkasan) ? $getRingkasan['id'] : '');
        //         $rawBackup[$kdtp]['note'] = "IF ID COLLECTION WAS NULL OR '' WHICH MEAN THE MAIN FORM LIKE CPPT, ASMED ETC WASNT CREATED YET!";
        //         // if(isset($used)) {

        //         // }
        //     }
        //     DB::commit();
        //     return $rawBackup;
        // } catch (\Exception $e) {
        //     DB::rollback();
        //     return $e->getMessage() . ' ' . $e->getFile() . ' ' . $e->getLine();
        //     // Throw new \Exception();
        // }

        // }

        // return $dataPasiens;
    }

    public function saveForRingkasan($r)
    {
        DB::beginTransaction();
        try {
            $data = $r['data'];
            $invalidDates = $this->findInvalidDates($data);
            if ($invalidDates > 0) {
                $transMessage = "Simpan Gagal Format Tanggal Tidak Sesuai !";
                DB::rollBack();
                $result = array(
                    "status" => 400,
                    "result" => array(
                        'invalid_date_count' => $invalidDates
                    )
                );
                return $this->respond($result['result'], $result['status'], $transMessage);
            }
            $now = $data['waktuTataLaksana'];
            $registrasi = $data['registrasi'];
            $pasien = $data['pasien'];
            // return $r;
            if ($r['norec_emr'] == '') {
                $noemr = $this->SEQUENCE(new EMRPasien(), 'noemr', 15, 'MR' . date('ym') . '/', $this->kdProfile);
                $EMR = new EMRPasien();
                $norec = $EMR->generateNewId();
                $EMR->norec = $norec;
                $EMR->kdprofile = $this->kdProfile;
                $EMR->statusenabled = true;
                $EMR->noregistrasifk = $registrasi['norec_pd'];
                $EMR->noregistrasi = $registrasi['noregistrasi'];
            } else {
                // return $r->all();
                $EMR = EMRPasien::where('norec', $r['norec_emr'])
                    // ->where('nocm', $pasien['nocm'])
                    ->where('kdprofile', $this->kdProfile)
                    ->first();
                // return $EMR;
                $noemr = $EMR['noemr'];
                $norec = $EMR['norec'];
            }

            $EMR->noemr = $noemr;
            $EMR->emrfk = 0;
            $EMR->nocm = $pasien['nocm'];
            $EMR->nocmfk = $pasien['nocmfk'];
            $EMR->namapasien = $pasien['namapasien'];
            $EMR->jeniskelamin = $pasien['jeniskelamin'];
            $EMR->umur = $pasien['umur'];
            $EMR->tgllahir = $pasien['tgllahir'];
            $EMR->notelepon = $pasien['nohp'];
            $EMR->alamat = $pasien['alamatlengkap'];
            $EMR->kelompokpasien = $registrasi['kelompokpasien'];
            $EMR->tglregistrasi = $registrasi['tglregistrasi'];
            $EMR->norec_apd = $registrasi['norec_apd'];
            $EMR->namakelas = $registrasi['namakelas'];
            $EMR->namaruangan = $registrasi['namaruangan'];
            $EMR->jenisemr = $r['jenis_emr'];
            $EMR->pegawaifk = $data['user_input']['pegawaifk'];
            $EMR->tglemr = $now;
            $EMR->save();
            // MONGO
            $data = $r['data'];
            if (isset($data['nocm'])) {
                unset($data['nocm']);
            }

            // $data['user_input'] = $data;
            // $data['profile'] = array(
            //     'kdprofile' => $this->kdProfile,
            //     'namaprofile' => $this->getProfile()->namalengkap,
            // );
            if (isset($r['userBy'])) {
                $data['userBy'] = $r['userBy'];
            }
            $data['statusenabled'] = true;
            $data['noemr'] = $EMR->noemr;
            $data['emrpasienfk'] = $norec;

            if ($r['id'] == '') {

                $data['id'] = $this->Uuid4();
                $data['created_at'] = $now;
                $data['updated_at'] = null;
                DB::connection('mongodb')
                    ->table($r['collection'])
                    ->insert($data);
            } else {
                $data['updated_at'] = $now;
                $update = DB::connection('mongodb')
                    ->table($r['collection'])
                    ->where('id', $r['id'])
                    ->update($data);
            }

            $formExist = DB::connection('mongodb')
                ->table('#ResumeEMR')
                ->where('emrpasienfk', $norec)
                ->where('table', $r['collection'])
                ->where('noregistrasifk', $registrasi['norec_pd'])
                ->first();

            if (empty($formExist)) {
                $resume = array(
                    'id' => $this->Uuid4(),
                    'kdprofile' => $this->kdProfile,
                    'statusenabled' => true,
                    'noregistrasifk' => $registrasi['norec_pd'],
                    'nocmfk' => $pasien['nocmfk'],
                    'emrpasienfk' => $norec,
                    'table' => $r['collection'],
                    'last_update' => $now,
                    'author' => $data['user_input']['namalengkap'],
                    'url_form' => $r['url_form'],
                    'namaemr' => $r['name_form'],
                    'noemr' => $EMR->noemr,
                    'icon' => isset($r['icon']) ? $r['icon'] : null,
                );

                DB::connection('mongodb')
                    ->table('#ResumeEMR')
                    ->insert($resume);
            } else {
                $resume = array(
                    'kdprofile' => $this->kdProfile,
                    'statusenabled' => true,
                    'noregistrasifk' => $registrasi['norec_pd'],
                    'nocmfk' => $pasien['nocmfk'],
                    'emrpasienfk' => $norec,
                    'table' => $r['collection'],
                    'last_update' => $now,
                    'author' => $data['user_input']['namalengkap'],
                    'url_form' => $r['url_form'],
                    'namaemr' => $r['name_form'],
                    'noemr' => $EMR->noemr,
                    'icon' => isset($formExist['icon']) ? $formExist['icon'] : null,
                );
                DB::connection('mongodb')
                    ->table('#ResumeEMR')
                    ->where('id', $formExist['id'])
                    ->update($resume);
            }

            if ($r['collection'] == 'VitalSign') {
                $pd = PasienDaftar::where('norec', $registrasi['norec_pd'])
                    ->where('kdprofile', $this->kdProfile)
                    ->first();
                $pd->tinggibadan = isset($data['tinggiBadan']) ? (float) str_replace(',', '.', $data['tinggiBadan']) : null;
                $pd->beratbadan = isset($data['beratBadan']) ? (float) str_replace(',', '.', $data['beratBadan']) : null;

                $pd->suhu = isset($data['suhu']) ? (float) str_replace(',', '.', $data['suhu']) : null;
                $pd->nadi = isset($data['nadi']) ? (float) str_replace(',', '.', $data['nadi']) : null;
                $pd->pernafasan = isset($data['pernapasan']) ? (float) str_replace(',', '.', $data['pernapasan']) : null;
                $pd->tekanandarah = isset($data['tekananDarah']) ? (float) str_replace(',', '.', $data['tekananDarah']) : null;
                $pd->spo2 = isset($data['SPO2']) ? (float) str_replace(',', '.', $data['SPO2']) : null;
                $pd->save();
            }

            $apd_flag = [];
            if ($r['collection'] == 'AsesmenMedisRawatJalan' || $r['collection'] == 'AsesmenAwalMedisHemodialisa' || $r['collection'] == 'AsesmenMedisKedokteranNuklir') {
                PasienDaftar::where('norec', $registrasi['norec_pd'])
                    ->where('kdprofile', $this->kdProfile)
                    ->update(['isasmed' => true]);
            }
            // if ($r['collection'] == 'AsesmenAwalMedisHemodialisa') {
            //     PasienDaftar::where('norec', $registrasi['norec_pd'])
            //         ->where('kdprofile', $this->kdProfile)
            //         ->update(['isasmedhd' => true]);
            // }
            // if ($r['collection'] == 'CatatanPerkembanganPasienTerintegrasi' && $r['data']['registrasi']->objectruanganfk == 332) {
            //     PasienDaftar::where('norec', $registrasi['norec_pd'])
            //         ->where('kdprofile', $this->kdProfile)
            //         ->update(['isasmedhd' => true]);
            // }
            if ($r['collection'] == 'AsesmenAwalMedisGawatDarurat' && isset($r['data']['Parameter_GawatDarurat'])) {
                if ($r['data']['Parameter_GawatDarurat'] == 'Gawat Darurat') {
                    PasienDaftar::where('norec', $registrasi['norec_pd'])
                        ->where('kdprofile', $this->kdProfile)
                        ->update(['isgadar' => true]);
                } else {
                    PasienDaftar::where('norec', $registrasi['norec_pd'])
                        ->where('kdprofile', $this->kdProfile)
                        ->update(['isgadar' => false]);
                }
            }
            $collections = [
                'TransThoracaEchoBayi' => ['isPenunjangKhusus' => true],
                'TransThoracaEchoDewasa' => ['isPenunjangKhusus' => true],
                'LowerExtermityDuplexUltrasoundUSGDoppler' => ['isPenunjangKhusus' => true],
                'CarotidDuplexUltrasound' => ['isPenunjangKhusus' => true],
                'FormulirHasilPemeriksaanEkg' => ['isPenunjangKhusus' => true],
                'PemeriksaanKardiotokografi' => ['isPenunjangKhusus' => true],
                'PemeriksaanObstetri' => ['isPenunjangKhusus' => true],
                'PemeriksaanTHT' => ['isPenunjangKhusus' => true],
                'PemeriksaanGynekologi' => ['isPenunjangKhusus' => true],
                'PemeriksaanFetal' => ['isPenunjangKhusus' => true],
                'PemeriksaanEkgMcu' => ['isPenunjangKhusus' => true],
                'PemeriksaanUrologi' => ['isPenunjangKhusus' => true],
                'HasilPemeriksaanBodyplethy' => ['isPenunjangKhusus' => true],
                'HasilPemeriksaanDLCOBodyplethy' => ['isPenunjangKhusus' => true],
                'HasilPemeriksaanSpirometri' => ['isPenunjangKhusus' => true],
                'PemeriksaanEkgInterna' => ['isPenunjangKhusus' => true],
                'PemeriksaanEkgParu' => ['isPenunjangKhusus' => true],
            ];
            $selectedCollection = $r['collection'];

            if (array_key_exists($selectedCollection, $collections)) {
                PasienDaftar::where('norec', $registrasi['norec_pd'])
                    ->where('kdprofile', $this->kdProfile)
                    ->update($collections[$selectedCollection]);
            }

            //untuk flag status isi asesmen awal kep RJ di dashboard RJ
            //jika true maka pasien muncul di dokter
            //kecuali IGD Hemo Kemo
            if ($r['collection'] == 'AsesmenAwalKeperawatanPasienRawatJalanNurse' || $r['collection'] == 'AsesmenAwalKebidananRawatJalanNurse') {
                $apd_flag = ['isaskepnurse' => true, 'updated_at' => $now];
            }

            // flag khusus perawat
            if ($r['collection'] == 'AsesmenAwalKeperawatanPasienRawatJalan' || $r['collection'] == 'AsesmenAwalKebidananRawatJalan' || $r['collection'] == 'CatatanKegiatanRadioterapi') {
                // $apd_flag = ['isaskeprj' => true, 'updated_at' => $now];
                PasienDaftar::where('norec', $registrasi['norec_pd'])
                    ->where('kdprofile', $this->kdProfile)
                    ->update(['isaskeprj' => true]);
            }

            if (!empty($apd_flag)) {
                AntrianPasienDiperiksa::where('norec', $registrasi['norec_apd'])
                    ->where('kdprofile', $this->kdProfile)
                    ->update($apd_flag);
            }

            $this->LOGGING(
                $r['collection'],
                $norec,
                'EMR',
                'input EMR ' . $r['name_form'] . ' dari pasien dengan no registrasi ' . $registrasi['noregistrasi'] . ' oleh ' . $data['user_input']['namalengkap'] . ' id :' . $data['id'] . ' di ruangan ' . $registrasi['namaruangan']
            );
            $transMessage = "Sukses";
            DB::commit();
            $ihs = null;
            if ($r['collection'] == 'VitalSign') {
                $objetoRequest = new \Illuminate\Http\Request();
                $objetoRequest['noregistrasi'] = $registrasi['noregistrasi'];
                $ihs = app('App\Http\Controllers\Bridging\SATUSEHATCtrl')->Observation($objetoRequest, true);
            }
            $result = array(
                "status" => 200,
                "result" => array(
                    "norec_emr" => $EMR->norec,
                    "noemr" => $EMR->noemr,
                    "id" => $data['id'],
                    "Observation" => $ihs,
                    "as" => '@epic',
                ),
            );
        } catch (\Exception $e) {

            $transMessage = "Simpan Gagal";
            DB::rollBack();
            $result = array(
                "status" => 400,
                "result" => $e->getMessage() . ' ' . $e->getLine()

            );
        }
        return $this->respond($result['result'], $result['status'], $transMessage);
    }
    private function findInvalidDates($data)
    {
        $invalidDatesCount = 0;
        $arr = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $count = $this->findInvalidDates($value);
                $invalidDatesCount += $count;
                $arr = array_merge($arr, $value);
            } else {
                if ($value === 'Invalid date') {
                    $invalidDatesCount++;
                    array_push($arr, $value);
                }
            }
        }

        return $invalidDatesCount;
    }

    private function legalityCheck($r, $index)
    {
        // Function khusus check legalitas dokter seperti NIP, SIP, dll.
        $petugas = null;

        if (isset($r['DDDokter']['label'])) {
            $petugas = $r['DDDokter']['label'];
        } else if (isset($r['DDDokter'])) {
            $petugas = $r['DDDokter'];
        } else if (isset($r['dokterPemeriksa']['label'])) {
            $petugas = $r['dokterPemeriksa']['label'];
        } else if (isset($r['dokterPemeriksa'])) {
            $petugas = $r['dokterPemeriksa'];
        } else if (isset($r['CBDokter']['label'])) {
            $petugas = $r['CBDokter']['label'];
        } else if (isset($r['CBDokter'])) {
            $petugas = $r['CBDokter'];
        } else if (isset($r['registrasi']['dokter'])) {
            $petugas = $r['registrasi']['dokter'];
        }

        //* FormulirCatataPemberianObatKemoterapi
        if (isset($r['dokterDPJPPremadikasi']['label']) && $index == 1) {
            $petugas = $r['dokterDPJPPremadikasi']['label'];
        } else if (isset($r['dokterDPJPPremadikasi']) && $index == 1) {
            $petugas = $r['dokterDPJPPremadikasi'];
        }

        if (isset($r['dokterDPJPKemoterapi']['label']) && $index == 2) {
            $petugas = $r['dokterDPJPKemoterapi']['label'];
        } else if (isset($r['dokterDPJPKemoterapi']) && $index == 2) {
            $petugas = $r['dokterDPJPKemoterapi'];
        }

        return $petugas;
    }

    private function getTTDPasien($nocmfk, $collection)
    {
        if (empty($collection)) {
            return null;
        }

        $field = '';
        switch ($collection) {
            case 'JadwalKunjunganRehabDanFisio':
                $field = 'parafPasien_0';
                break;
            default:
                break;
        }

        $imgDefault = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAJYAAACWCAYAAAA8AXHiAAAAAXNSR0IArs4c6QAAAqFJREFUeF7t0jENAAAMw7CVP+mhyOcC6BF5ZwoEBRZ8ulTgwIIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjoFi4GkAFhJVqdgMZAUACvJ6hQsBpICYCVZnYLFQFIArCSrU7AYSAqAlWR1ChYDSQGwkqxOwWIgKQBWktUpWAwkBcBKsjp9QYIAl6bSsVAAAAAASUVORK5CYII=';

        $data = DB::connection('mongodb')
            ->table($collection)
            ->select($field)
            ->where($field, '!=', $imgDefault)
            ->where('statusenabled', true)
            ->where('pasien.nocmfk', $nocmfk)
            ->whereNull('namatemplate')
            ->first();

        return $data[$field];
    }
}
