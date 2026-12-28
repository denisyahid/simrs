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
            padding: 9mm 12mm 7mm;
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
            line-height: 1.2;
        }

        .hospital-name {
            margin: 0;
            font-size: 19.5pt;
            font-weight: normal;
            line-height: 20pt;
        }

        .hospital-detail {
            font-size: 9pt;
            line-height: 1.2;
        }

        .recipient {
            margin-top: 2pt;
            font-size: 9pt;
            line-height: 1.2;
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
            line-height: 1.2;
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

        /* Explicit cell widths keep Dompdf from distributing all six columns equally. */
        .field-label-primary { width: 22.2%; }
        .field-colon-primary { width: 1%; }
        .field-value-primary { width: 30.2%; }
        .field-label-secondary { width: 23.8%; }
        .field-colon-secondary { width: 1%; }
        .field-value-secondary { width: 21.8%; }
        .field-label-half { width: 53.4%; }
        .field-value-wide { width: 76.8%; }

        .field-value {
            vertical-align: top;
            white-space: normal;
            overflow-wrap: break-word;
        }

        .spaced-row td {
            padding-top: 27pt;
        }

        .follow-up-value {
            width: 46.6%;
            vertical-align: middle;
            white-space: normal;
        }

        .staff-contact {
            width: 100%;
            table-layout: fixed;
            font-size: 9pt;
            line-height: 1.2;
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

        /* Keep the signing area low on the page like the reference form. */
        .signature-block {
            width: 170pt;
            margin: 98pt 0 0 auto;
            text-align: center;
            font-size: 9pt;
            line-height: 1.2;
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
            <col style="width:22.2%">
            <col style="width:1%">
            <col style="width:30.2%">
            <col style="width:23.8%">
            <col style="width:1%">
            <col style="width:21.8%">
        </colgroup>
        <tbody>
            <tr>
                <td class="field-label field-label-primary">Nama</td>
                <td class="field-colon field-colon-primary">:</td>
                <td class="field-value field-value-primary">{{ $data['namapasien'] ?? '' }}</td>
                <td class="field-label field-label-secondary">Jenis Kelamin</td>
                <td class="field-colon field-colon-secondary">:</td>
                <td class="field-value field-value-secondary">{{ $data['jeniskelamin'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Umur</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['umur'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Alamat</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['alamatpasien'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Diagnosa Kerja</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['diagnosapasien'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Riwayat Penyakit</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['riwayatpenyait'] ?? '' }}</td>
            </tr>
            <tr class="spaced-row">
                <td class="field-label field-label-primary">Pemeriksaan Fisik</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['pemeriksaanfisik'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Penunjang</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['penunjang'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="field-label field-label-primary">Terapi/Prosedur/Intervensi yang telah diberikan</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $data['prosedur'] ?? '' }}</td>
            </tr>
            <tr class="spaced-row">
                <td class="field-label field-label-primary">Alasan Rujuk</td>
                <td class="field-colon field-colon-primary">:</td>
                <td colspan="4" class="field-value field-value-wide">{{ $alasanRujuk }}</td>
            </tr>
            <tr>
                <td colspan="3" class="field-label field-label-half">Kebutuhan Pelayanan Lanjutan di RS Rujukan</td>
                <td colspan="3" class="follow-up-value">: {{ $data['pelayanan'] ?? '' }}</td>
            </tr>
            <tr>
                <td colspan="3" class="field-label field-label-half">Nama petugas yang menyetujui rujukan di RS yang dituju</td>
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
