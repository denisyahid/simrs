<!DOCTYPE html>
<html>

<head>
    <title>@yield('title')</title>
    @yield('page-style')
    <style>
        @page {
            size: A4 portrait;
            margin: 35pt;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            color: #000;
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
        }

        .spri-page {
            box-sizing: border-box;
            padding: 12pt 14pt 0;
        }

        .record-strip,
        .record-strip td,
        .spri-header,
        .spri-header td {
            border-collapse: collapse;
        }

        .record-strip,
        .spri-header {
            width: 100%;
            table-layout: fixed;
        }

        .record-strip td,
        .spri-header td {
            border: 1px solid #000;
        }

        .spri-header,
        .spri-header td {
            border-top: 0;
        }

        .record-code {
            background-color: {{ !empty($monochrome) ? '#fff' : 'lightblue' }};
            padding: 4px 5px;
            font-weight: bold;
        }

        .record-code-right {
            text-align: right;
        }

        .emblem-cell,
        .hospital-logo-cell {
            width: 14.4%;
            height: 88pt;
            padding: 0;
            text-align: center;
            vertical-align: middle;
        }

        .agency-title {
            width: 71.2%;
            padding: 0;
            text-align: center;
            vertical-align: middle;
            font-size: 12.9pt;
            font-weight: bold;
            line-height: 1.18;
        }

        .header-logo {
            display: block;
            width: 75pt;
            height: 75pt;
            margin: 0 auto;
        }

        .spri-body {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #000;
            border-top: 0;
            padding: 0 0 8pt;
        }

        .form-title {
            padding: 0;
            text-align: center;
            font-weight: bold;
            line-height: 1.2;
        }

        .form-title-number {
            font-size: 13pt;
        }

        .form-intro {
            padding-left: 15px;
            padding-top: 10px;
        }

        .form-field {
            margin-bottom: 7pt;
        }

        .patient-fields {
            margin-left: 30px;
            margin-right: 16pt;
        }

        .checkbox-wrapper {
            white-space: nowrap;
        }

        .checkbox {
            display: inline-block;
            width: 10pt;
            height: 10pt;
            vertical-align: middle;
        }

        .checkbox-label {
            white-space: normal;
            vertical-align: middle;
        }

        .doctor-signature {
            text-align: center;
        }

        /* Keep alpha-transparent signature overlays clear of the printed Garut line. */
        .doctor-signature-layout {
            position: relative;
            width: 150pt;
            height: 56pt;
            margin: 2pt auto 0;
            overflow: visible;
            background-color: transparent !important;
        }

        .doctor-signature-overlay {
            position: absolute;
            z-index: 3;
            top: 50%;
            left: 50%;
            width: 64pt;
            height: 46pt;
            margin: -23pt 0 0 -83pt;
            overflow: visible;
            background-color: transparent !important;
        }

        .doctor-signature-scan {
            position: absolute;
            z-index: 3;
            right: 0;
            bottom: 0;
            max-width: 64pt;
            max-height: 46pt;
            transform-origin: center center;
            background-color: transparent !important;
        }

        .doctor-signature-code {
            position: absolute;
            z-index: 1;
            top: 50%;
            left: 50%;
            width: 48pt;
            height: 48pt;
            margin: -24pt 0 0 -24pt;
        }

        .doctor-signature-name {
            text-align: center;
        }

        .admission-heading {
            margin: 7.5pt 0 0 15px;
            font-weight: bold;
        }

        .admission-date {
            margin-top: 16pt;
            margin-right: 22.5pt;
            text-align: right;
        }

        .admission-signatures {
            width: 100%;
            margin-top: 0;
            margin-left: 25pt;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .admission-signatures td {
            width: 50%;
            text-align: center;
            vertical-align: top;
        }

        .admission-signature-space {
            height: 52.5pt;
            vertical-align: bottom !important;
        }

        .admission-signature-space img {
            max-width: 70pt;
            max-height: 52.5pt;
        }
    </style>
    @if (!empty($monochrome))
        <style>
            * {
                color: #000 !important;
                background-color: #fff !important;
                border-color: #000 !important;
            }
        </style>
    @endif
</head>

<body>
    @php
        use Carbon\Carbon;
    @endphp
    <div class="spri-page">
    <table class="record-strip" cellspacing="0" cellpadding="0">
        <tbody>
            <tr>
                <td class="record-code">RSUD MALANGBONG</td>
                <td class="record-code record-code-right">RM 4/SK/01</td>
            </tr>
        </tbody>
    </table>
    <table class="spri-header" cellspacing="0" cellpadding="0">
        <tbody>
            <tr>
                <td class="emblem-cell">
                    <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path(!empty($monochrome) ? 'img/logo-kabupaten-garut-report-bw.png' : 'img/logo-kabupaten-garut.png')) }}" class="header-logo" alt="Lambang Kabupaten Garut">
                </td>
                <td class="agency-title">
                    PEMERINTAH KABUPATEN GARUT<br>
                    RSUD MALANGBONG<br>
                    Jl. Raya Ciawi-Malangbong, Sukamanah, Kec. Malangbong, Kab<br>
                    Garut, Garut - Jawa Barat
                </td>
                <td class="hospital-logo-cell">
                    <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path(!empty($monochrome) ? 'img/logo-rs-malangbong-report-bw.png' : 'img/logo-rs-malangbong.png')) }}" class="header-logo" alt="Logo RSUD Malangbong">
                </td>
            </tr>
        </tbody>
    </table>
    <div class="spri-body">
        <div class="form-title">
            SURAT PERMINTAAN DIRAWAT<br>
            <span class="form-title-number">NOMOR : {{ isset($data['nosurat']) ? $data['nosurat'] : '-' }}</span>
        </div>

        <div class="form-content">
            <div class="form-intro">
                PERMINTAAN DIRAWAT
            </div>
            <div style="margin-left: 15px; font-weight: bold;">
                Dari : {{ is_array($data['ruangan']) ? $data['ruangan']['label'] : $data['ruangan'] }}
            </div>
            <div style="margin-left: 15px; padding-bottom: 5px;">
                <span>Kepada Yth.Petugas Admission</span> <br> <span>Mohon ditindak lanjuti permintaan dirawat inap
                    pasien</span>
            </div>
            <div class="patient-fields">
                <div style="margin-bottom: 10px;">
                    No Rekam Medis : {{ isset($data['norm']) ? $data['norm'] : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Nama Pasien : {{ isset($data['namaPasien']) ? $data['namaPasien'] : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Tanggal Lahir/Umur
                    <?php
                    function hitungUmur($tanggalLahir, $tanggalReferensi = null)
                    {
                        if (!$tanggalLahir) {
                            return " ";
                        }

                        $tglLahir = new DateTime($tanggalLahir);
                        $tglReferensi = $tanggalReferensi ? new DateTime($tanggalReferensi) : new DateTime();
                        $umur = $tglReferensi->diff($tglLahir);
                        return $umur->y . 'thn ' . $umur->m . 'bln ' . $umur->d . 'hr';
                    }

                    $tglLahir = isset($data['tgllahir']) ? $data['tgllahir']->tgllahir : '';
                    $tglRawatInap = isset($data['tanggalRawatInap']) ? $data['tanggalRawatInap'] : null;

                    $umur = isset($data['tgllahir']) ? hitungUmur($data['tgllahir']->tgllahir, $tglRawatInap) : '';

                    echo ': ' . $tglLahir . ' / ' . $umur;
                    ?>
                </div>
                <div style="margin-bottom: 10px;">
                    Diagnosa : {{ isset($data['diagnosa']) ? $data['diagnosa'] : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Rencana Tindakan : {{ isset($data['rencanaTindakan']) ? $data['rencanaTindakan'] : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Tanggal Tindakan :
                    {{ isset($data['tanggalTindakan']) ? Carbon::parse($data['tanggalTindakan'])->setTimezone('Asia/Jakarta')->translatedFormat('d F Y') : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Tanggal Rawat Inap :
                    {{ isset($data['tanggalRawatInap']) ? Carbon::parse($data['tanggalRawatInap'])->setTimezone('Asia/Jakarta')->translatedFormat('d F Y') : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    Dokter yang Merawat (DPJP) : {{ isset($data['DDDokter']) ? $data['DDDokter']['label'] : '-' }}
                </div>
                <div style="margin-bottom: 10px;">
                    @if (isset($data['persiapan']))
                        @switch($data['persiapan'])
                            @case('Puasa')
                                <div class="text-left checkbox-wrapper">
                                    Persiapan :
                                    <input type="checkbox" id="terms" class="checkbox" checked>
                                    <label class="checkbox-label" for="terms">{{ $data['persiapan'] }}</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Diet</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Lainnya</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Tidak Perlu</label>
                                </div>
                            @break

                            @case('Diet')
                                <div class="text-left checkbox-wrapper">
                                    Persiapan :
                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Puasa</label>

                                    <input type="checkbox" id="terms" class="checkbox" checked>
                                    <label class="checkbox-label" for="terms">{{ $data['persiapan'] }}</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Lainnya</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Tidak Perlu</label>
                                </div>
                            @break

                            @case('Lainnya')
                                <div class="text-left checkbox-wrapper">
                                    Persiapan :
                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Puasa</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Diet</label>

                                    <input type="checkbox" id="terms" class="checkbox" checked>
                                    <label class="checkbox-label" for="terms">{{ $data['persiapan'] }}</label>
                                    : {{ isset($data['ketPersiapanLainnya']) ? $data['ketPersiapanLainnya'] : '-' }}

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Tidak Perlu</label>
                                </div>
                            @break

                            @case('Tidak Perlu Persiapan')
                                <div class="text-left checkbox-wrapper">
                                    Persiapan :

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Puasa</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Diet</label>

                                    <input type="checkbox" id="terms" class="checkbox">
                                    <label class="checkbox-label" for="terms">Lainnya</label>

                                    <input type="checkbox" id="terms" class="checkbox" checked>
                                    <label class="checkbox-label" for="terms">{{ $data['persiapan'] }}</label>
                                </div>
                            @break

                            @default
                            @break
                        @endswitch
                    @endif
                </div>

            </div>
        </div>

        <div class="doctor-signature">
            <div>Garut, {{ Carbon::parse($data['tanggal'])->setTimezone('Asia/Jakarta')->translatedFormat('d F Y') }}</div>
            <div class="doctor-signature-layout">
                <img src="data:image/png;base64, {!! $tte !!}" class="doctor-signature-code" alt="Kode verifikasi dokter">
                @if (!empty($doctorSignaturePath))
                    <div class="doctor-signature-overlay">
                        <img src="{{ !empty($monochrome) ? \App\Services\MonochromeReportImage::asDataUri($doctorSignaturePath) : $doctorSignaturePath }}" class="doctor-signature-scan" style="transform: rotate({{ $admissionSignatureRotation ?? 0 }}deg) scale({{ $admissionSignatureScale ?? 1 }});" alt="Tanda tangan dokter">
                    </div>
                @endif
            </div>
            <div class="doctor-signature-name">{{ isset($data['DDDokter']) ? $data['DDDokter']['label'] : '-' }}</div>
        </div>
        <div class="admission-heading">
            KEPASTIAN DIRAWAT
        </div>
        <div style="margin-left: 15px; margin-top: 10px;">
            Kepada Yth.Dokter {{ isset($data['CBDokter']) ? $data['CBDokter'] : '-' }}
        </div>
        <div style="margin-left: 15px; margin-top: 10px; margin-bottom: 10px;">
            @if (isset($data['ruanganKeterangan']))
                @switch($data['ruanganKeterangan'])
                    @case('Telah Mendapatkan')
                        Pasien diatas <span style="font-weight: bold;">Telah Mendapatkan</span> / <s
                            style="font-weight: bold;">Belum Mendapatkan</s> Ruang Rawat Inap
                    @break

                    @case('Belum Mendapatkan')
                        Pasien diatas <s style="font-weight: bold;">Telah Mendapatkan</s> / <span
                            style="font-weight: bold;">Belum
                            Mendapatkan</span> Ruang Rawat Inap
                    @break

                    @default
                @endswitch
            @endif
        </div>
        <div style=" margin-left: 30px; margin-bottom: 10px;">
            Ruang Rawat Inap:
            {{ isset($data['ruanganRawatInap']) ? $data['ruanganRawatInap'] : '-' }}
            {{-- {{ isset($data['ruanganRawatInap']['label']) ? $data['ruanganRawatInap']['label'] : '-' }} --}}
        </div>
        <div style="margin-bottom: 10px; margin-left: 30px;">
            @if (isset($data['pembayaran']))
                @switch($data['pembayaran'])
                    @case('Umum')
                        Cara Pembayaran :
                        <input type="checkbox" id="terms" class="checkbox" checked>
                        <label class="checkbox-label" for="terms">Umum</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS NON PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Asuransi Lainnya</label>
                    @break

                    @case('BPJS PBI')
                        Cara Pembayaran :
                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Umum</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS</label>

                        <input type="checkbox" id="terms" class="checkbox" checked>
                        <label class="checkbox-label" for="terms">BPJS PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS NON PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Asuransi Lainnya</label>
                    @break

                    @case('BPJS NON PBI')
                        Cara Pembayaran :
                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Umum</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS PBI</label>

                        <input type="checkbox" id="terms" class="checkbox" checked>
                        <label class="checkbox-label" for="terms">BPJS NON PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Asuransi Lainnya</label>
                    @break

                    @case('ASURANSI LAINNYA')
                        Cara Pembayaran :
                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">Umum</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS PBI</label>

                        <input type="checkbox" id="terms" class="checkbox">
                        <label class="checkbox-label" for="terms">BPJS NON PBI</label>

                        <input type="checkbox" id="terms" class="checkbox" checked>
                        <label class="checkbox-label" for="terms">Asuransi Lainnya :</label>
                        <label class="checkbox-label"
                            for="terms">{{ isset($data['ketPembayaran']) ? $data['ketPembayaran'] : '-' }}</label>
                    @break

                    @default
                @endswitch
            @endif
        </div>
        <div style="margin-left: 30px; margin-bottom: 10px;">
            Nama Penanggung Jawab : {{ isset($data['kepalaPenanggungJawab']) ? $data['kepalaPenanggungJawab'] : '-' }}
        </div>
        <div style="margin-left: 30px; margin-bottom: 10px;">
            Hubungan dengan Pasien : {{ isset($data['hubungan']) ? $data['hubungan'] : '-' }}
        </div>
        <div style="margin-left: 30px; margin-bottom: 10px;">
            Alamat: {{ isset($data['alamat']) ? $data['alamat'] : '-' }}
        </div>
        <div style="margin-left: 30px; margin-bottom: 10px;">
            Nomor Telepon: {{ isset($data['telepon']) ? $data['telepon'] : '-' }}
        </div>
    </div>

    <div class="admission-date">
        Garut,
        {{ isset($data['tanggalAdmission']) ? Carbon::parse($data['tanggalAdmission'])->setTimezone('Asia/Jakarta')->translatedFormat('d F Y') : '-' }}
    </div>
    <table class="admission-signatures" cellspacing="0" cellpadding="0">
        <tbody>
            <tr>
                <td>Pasien / Penanggung Jawab</td>
                <td>Petugas Admission</td>
            </tr>
            <tr>
                <td class="admission-signature-space">
                    @php
                        $patientSignatureSource = !empty($data['TTDpasien'])
                            ? (!empty($monochrome)
                                ? \App\Services\MonochromeReportImage::asDataUri($data['TTDpasien'])
                                : $data['TTDpasien'])
                            : null;
                    @endphp
                    @if (!empty($patientSignatureSource))
                        <img src="{{ $patientSignatureSource }}" alt="Tanda tangan pasien">
                    @else
                        &nbsp;
                    @endif
                </td>
                <td class="admission-signature-space">
                    @php
                        $admissionSignatureSource = !empty($data['TTDadmission'])
                            ? (!empty($monochrome)
                                ? \App\Services\MonochromeReportImage::asDataUri($data['TTDadmission'])
                                : $data['TTDadmission'])
                            : null;
                    @endphp
                    @if (!empty($admissionSignatureSource))
                        <img src="{{ $admissionSignatureSource }}" alt="Tanda tangan petugas admission">
                    @elseif (!empty($admission))
                        <img src="data:image/png;base64, {!! $admission !!}" alt="QR Petugas Admission">
                    @else
                        &nbsp;
                    @endif
                </td>
            </tr>
            <tr>
                <td>
                    <span>{{ isset($data['CBPasien']) ? $data['CBPasien'] : '-' }}</span>
                </td>
                <td>
                    <span>{{ isset($data['petugasAddmision']['label']) ? $data['petugasAddmision']['label'] : '-' }}</span>
                </td>
            </tr>
        </tbody>
    </table>
    </div>
</body>

</html>
