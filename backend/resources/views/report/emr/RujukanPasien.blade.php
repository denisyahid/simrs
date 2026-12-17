@php
    $tglv_pembuatan = !empty($data['tanggal']) ? date('d-m-Y', strtotime($data['tanggal'])) : '';
    $referralDoctor = $data['dokterYangMerawat'] ?? null;
    $doctorName = is_array($referralDoctor)
        ? ($referralDoctor['label'] ?? '')
        : (is_object($referralDoctor) ? ($referralDoctor->label ?? '') : '');
    $approvingStaff = $data['petugas'] ?? '';
    if (is_array($approvingStaff)) {
        $approvingStaff = $approvingStaff['label'] ?? '';
    }
    if (!is_scalar($approvingStaff)) {
        $approvingStaff = '';
    }
    $alasanRujuk = $data['alasanrujuk'] ?? '';
    if (!is_scalar($alasanRujuk)) {
        $alasanRujuk = '';
    }
    $alasanRujuk = preg_replace(
        '/^(?:\s*alasan\s+rujuk\s*:\s*)+/i',
        '',
        trim((string) $alasanRujuk)
    );
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Rujukan Pasien</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        * {
            box-sizing: border-box;
            color: #000 !important;
        }

        html,
        body {
            width: 100%;
            margin: 0;
            padding: 0;
            background: #fff !important;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
        }

        /* Keep margins inside the document body for renderers that ignore @page margins. */
        .letter-page {
            display: block;
            padding: 10mm 18mm 9mm;
        }

        .letterhead {
            width: 100%;
            height: 68pt;
            margin-top: 10pt;
            table-layout: fixed;
        }

        .letterhead td {
            padding: 0;
            vertical-align: middle;
        }

        .letterhead-logo {
            width: 23%;
            text-align: left;
        }

        .letterhead-logo img {
            display: block;
            width: 68pt;
            height: 68pt;
            margin-left: 4pt;
        }

        .letterhead-copy {
            width: 77%;
            text-align: center;
            line-height: 13.8pt;
        }

        .hospital-name {
            margin: 0 0 1pt;
            font-size: 19.5pt;
            font-weight: normal;
            line-height: 23pt;
        }

        .hospital-detail {
            font-size: 9pt;
            line-height: 13.8pt;
        }

        .recipient {
            margin-top: 5pt;
            font-size: 9pt;
            line-height: 13.8pt;
        }

        .recipient-line {
            margin: 0;
            padding: 0;
        }

        .letter-intro {
            margin: 0;
            padding: 0;
        }

        .patient-fields {
            width: 100%;
            margin-top: 0;
            table-layout: fixed;
            font-size: 9pt;
            line-height: 13.8pt;
        }

        .patient-fields td {
            padding: 0;
        }

        .field-label {
            vertical-align: middle;
        }

        .field-colon {
            vertical-align: middle;
            text-align: left;
        }

        .field-value {
            vertical-align: top;
            white-space: pre-line;
            overflow-wrap: break-word;
        }

        .spaced-row td {
            padding-top: 27pt;
        }

        .follow-up-value {
            vertical-align: middle;
            white-space: pre-line;
        }

        .staff-contact {
            width: 100%;
            table-layout: fixed;
            font-size: 9pt;
            line-height: 13.8pt;
        }

        .staff-contact td {
            padding: 0;
            vertical-align: middle;
        }

        .staff-contact-label {
            width: 10%;
            white-space: nowrap;
        }

        .staff-contact-phone {
            width: 90%;
        }

        .signature-block {
            width: 170pt;
            margin: 0 36pt 0 auto;
            text-align: center;
            font-size: 9pt;
            line-height: 13.8pt;
        }

        .doctor-signature-layout {
            position: relative;
            width: 150pt;
            height: 56pt;
            margin: 2pt auto 0;
            overflow: visible;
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
        }

        .doctor-signature-scan {
            position: absolute;
            z-index: 3;
            right: 0;
            bottom: 0;
            max-width: 64pt;
            max-height: 46pt;
            transform-origin: center center;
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
            position: relative;
            z-index: 1;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="letter-page">
    <table class="letterhead" cellspacing="0" cellpadding="0" border="0">
        <tbody>
            <tr>
                <td class="letterhead-logo">
                    <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs-malangbong-report-bw.png')) }}" alt="Logo UOBK RSUD Malangbong">
                </td>
                <td class="letterhead-copy">
                    <div class="hospital-name">UOBK RSUD Malangbong</div>
                    <div class="hospital-detail">Jl. Raya Ciawi-Malangbong, Sukamanah, Kec. Malangbong, Kab Garut, Garut, Jawa Barat,</div>
                    <div class="hospital-detail">02625705007</div>
                    <div class="hospital-detail">email : rsudmalangbonggarut@gmail.com</div>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="recipient">
        <div class="recipient-line">Kepada Yth :</div>
        <div class="recipient-line">Teman Sejawati/Dr/Bag</div>
        <div class="recipient-line">{{ $data['yangTerhomat'] ?? '' }}</div>
        <div class="recipient-line">Di</div>
        <div class="recipient-line">{{ $data['tempatdokter'] ?? '' }}</div>
        <div class="recipient-line">Dengan hormat,</div>
        <div class="recipient-line letter-intro">Mohon pemeriksaan/perawatan/pengobatan lebih lanjut pasien :</div>
    </div>

    <table class="patient-fields" cellspacing="0" cellpadding="0" border="0">
        <colgroup>
            <col style="width:22.5%">
            <col style="width:0.5%">
            <col style="width:26.3%">
            <col style="width:23%">
            <col style="width:1%">
            <col style="width:26.7%">
        </colgroup>
        <tbody>
            <tr>
                <td class="field-label">Nama</td>
                <td class="field-colon">:</td>
                <td class="field-value">{{ $data['namapasien'] ?? '' }}</td>
                <td class="field-label">Jenis Kelamin</td>
                <td class="field-colon">:</td>
                <td class="field-value">{{ $data['jeniskelamin'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Umur</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['umur'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Alamat</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['alamatpasien'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Diagnosa Kerja</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['diagnosapasien'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Riwayat Penyakit</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['riwayatpenyait'] ?? '' }}</td>
            </tr>
            <tr class="spaced-row">
                <td class="field-label">Pemeriksaan Fisik</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['pemeriksaanfisik'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Penunjang</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['penunjang'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label">Terapi/Prosedur/Intervensi yang telah diberikan</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $data['prosedur'] ?? '' }}</td>
            </tr>
            <tr class="spaced-row">
                <td class="field-label">Alasan Rujuk</td>
                <td class="field-colon">:</td>
                <td colspan="4" class="field-value">{{ $alasanRujuk }}</td>
            </tr>
            <tr>
                <td colspan="3" class="field-label">Kebutuhan Pelayanan Lanjutan di RS Rujukan</td>
                <td colspan="3" class="follow-up-value">: {{ $data['pelayanan'] ?? '' }}</td>
            </tr>
            <tr>
                <td colspan="3" class="field-label">Nama petugas yang menyetujui rujukan di RS yang dituju</td>
                <td colspan="3" class="field-value">
                    <table class="staff-contact" cellspacing="0" cellpadding="0" border="0">
                        <tbody>
                            <tr>
                                <td class="staff-contact-label">: {{ $approvingStaff }}</td>
                                <td class="staff-contact-phone">No. HP : {{ $data['nohp'] ?? '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="signature-block">
        <div>Garut, {{ $tglv_pembuatan }}</div>
        <div>Dokter yang merawat</div>
        <div class="doctor-signature-layout">
            @isset($qrcode)
                <img src="data:image/png;base64, {!! $qrcode !!}" class="doctor-signature-code" alt="Kode verifikasi dokter">
            @endisset
            @if (!empty($doctorSignatureSource))
                <div class="doctor-signature-overlay">
                    <img src="{{ !empty($monochrome) ? \App\Services\MonochromeReportImage::asDataUri($doctorSignatureSource) : $doctorSignatureSource }}" class="doctor-signature-scan" style="transform: rotate({{ $referralSignatureRotation ?? 0 }}deg) scale({{ $referralSignatureScale ?? 1 }});" alt="Tanda tangan dokter">
                </div>
            @endif
        </div>
        <div class="doctor-signature-name">{{ $doctorName }}</div>
    </div>
    </div>
</body>
</html>
