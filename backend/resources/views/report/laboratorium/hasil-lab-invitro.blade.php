<!DOCTYPE html>
<html>
@php
    $profile = $profile ?? App\Http\Controllers\Controller::static_profile();
@endphp

<head>
    <title>Cetak Hasil Lab</title>
    <meta name="robots" content="noindex">
    <meta name="googlebot" content="noindex">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    {{-- <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.4.0/jspdf.umd.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/paper.css') }} ">
    <link rel="stylesheet" href="{{ asset('css/table-v2.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}"> --}}
    <style>
        :root {
            --font: Arial, Helvetica, sans-serif;
        }

        body,
        td,
        th,
        span,
        p {
            font-family: Tahoma, Geneva, sans-serif !important;
            font-size: 11px;
        }

        footer {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            text-align: center;
            font-size: 10px;
            padding: 5px;
            /* page-break-after: always; */
        }

        .report-page-multi .content {
            padding-bottom: 0;
        }

        .report-page-multi footer {
            position: static;
            margin-top: 10mm;
            padding: 0;
        }

        .content {
            /* width: 100%; */
            padding-bottom: 20mm;
        }

        .lab-signature-layout {
            position: relative;
            width: 80px;
            height: 191.3px;
            margin: 0 auto;
            overflow: visible;
        }

        .lab-code-image {
            position: relative;
            display: block;
            width: 80px;
            height: 90px;
        }

        /* Codes and printed identities are the base layer of every signature block. */
        .lab-verifier-code,
        .lab-doctor-code {
            z-index: 1;
        }

        /* Layer 2: the fixed-size stamp sits above the verification code and identity, 1 cm higher. */
        .lab-stamp-overlay {
            position: absolute;
            z-index: 2;
            top: -6.5px;
            left: -158.5px;
            width: 150px;
            height: 150px;
            overflow: visible;
        }

        /* Reduced by 7 mm from the original 50 mm cap. */
        .lab-stamp-image {
            position: absolute;
            right: -57.3px;
            bottom: 0;
            width: 43mm;
            height: 43mm;
            transform-box: border-box;
            transform-origin: 50% 50%;
        }

        /* Layer 3: the examiner's signature sits above the stamp. */
        .lab-verifier-signature-overlay {
            position: absolute;
            z-index: 3;
            top: -7.2px;
            left: -120px;
            width: 150px;
            height: 150px;
            overflow: visible;
            pointer-events: none;
        }

        .lab-verifier-signature {
            position: absolute;
            left: 10px;
            bottom: 18px;
            max-width: 130px;
            max-height: 95px;
            transform-box: border-box;
            transform-origin: 50% 50%;
        }

        /* Keep the doctor's scan above the code and move it 1 cm up independently of the printed name. */
        .lab-doctor-signature-overlay {
            position: absolute;
            z-index: 3;
            top: 8px;
            left: -95px;
            width: 100px;
            height: 75px;
            overflow: visible;
            background-color: transparent !important;
        }

        .lab-doctor-signature {
            position: absolute;
            right: 0;
            bottom: 0;
            max-width: 100px;
            max-height: 75px;
            background-color: transparent !important;
            transform-box: border-box;
            transform-origin: 50% 50%;
        }

        /* Keep the printed identity in the same base layer as the code beneath cap/signature overlays. */
        .lab-signature-identity {
            position: absolute;
            z-index: 1;
            top: 91px;
            left: -85px;
            display: block;
            width: 250px;
            text-align: center;
            line-height: 1.1;
            white-space: nowrap;
            background-color: transparent !important;
        }

        .lab-signature-name {
            padding: 0 2px;
            color: #000;
            line-height: 1.1;
            white-space: nowrap;
            background-color: transparent !important;
        }

        .lab-signature-license {
            display: block;
            margin: 0;
            padding: 0;
            color: #000;
            font-size: 9pt;
            font-weight: 600;
            line-height: 1.1;
            background-color: transparent !important;
        }

        @media print {
            header:after {
                content: "Header Text";
                display: block;
                text-align: center;
            }

            footer:after {
                content: "Footer Text";
                display: block;
                text-align: center;
            }
        }
    </style>
    @if (!empty($monochrome))
        <style>
            * {
                color: #000 !important;
                background-color: #fff !important;
                border-color: #000 !important;
            }

            .lab-stamp-overlay,
            .lab-stamp-image,
            .lab-verifier-signature-overlay,
            .lab-verifier-signature,
            .lab-doctor-signature-overlay,
            .lab-doctor-signature,
            .lab-signature-identity,
            .lab-signature-name,
            .lab-signature-license {
                background-color: transparent !important;
            }
        </style>
    @endif
</head>

<body>
    @php
        $reportPages = $reportPages ?? [[
            'dataReport' => $dataReport,
            'pageWidth' => $pageWidth ?? 950,
            'tglhasillab' => $tglhasillab ?? null,
            'res' => $res ?? [],
            'tte' => $tte ?? '',
            'ttepegawaiverif' => $ttepegawaiverif ?? '',
            'ttedokterverif' => $ttedokterverif ?? '',
            'doctorSignatureImage' => $doctorSignatureImage ?? null,
            'examinerSignatureImage' => $examinerSignatureImage ?? null,
            'labStampImage' => $labStampImage ?? null,
            'labStampRotation' => $labStampRotation ?? 0,
            'examinerSignatureRotation' => $examinerSignatureRotation ?? 0,
            'doctorSignatureRotation' => $doctorSignatureRotation ?? 0,
            'examinerSignatureScale' => $examinerSignatureScale ?? 1,
            'doctorSignatureScale' => $doctorSignatureScale ?? 1,
            'dataRegis' => $dataRegis,
        ]];
        $isMultiReport = count($reportPages) > 1;
    @endphp
    @foreach ($reportPages as $reportPage)
        @php
            $dataReport = $reportPage['dataReport'];
            $pageWidth = $reportPage['pageWidth'] ?? 950;
            $tglhasillab = $reportPage['tglhasillab'] ?? null;
            $res = $reportPage['res'] ?? ['pdf' => true];
            $tte = $reportPage['tte'] ?? '';
            $ttepegawaiverif = $reportPage['ttepegawaiverif'] ?? '';
            $ttedokterverif = $reportPage['ttedokterverif'] ?? '';
            $doctorSignatureImage = $reportPage['doctorSignatureImage'] ?? null;
            $examinerSignatureImage = $reportPage['examinerSignatureImage'] ?? null;
            $labStampImage = $reportPage['labStampImage'] ?? null;
            $labStampRotation = (int) ($reportPage['labStampRotation'] ?? 0);
            $examinerSignatureRotation = (int) ($reportPage['examinerSignatureRotation'] ?? 0);
            $doctorSignatureRotation = (int) ($reportPage['doctorSignatureRotation'] ?? 0);
            $examinerSignatureScale = $reportPage['examinerSignatureScale'] ?? 1;
            $doctorSignatureScale = $reportPage['doctorSignatureScale'] ?? 1;
            $dataRegis = $reportPage['dataRegis'];
        @endphp
        <div class="report-page{{ $isMultiReport ? ' report-page-multi' : '' }}" style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
            <main align="center">
        <div class="content" align="center" style="">
            <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" width="100%">
                <tbody>
                    <tr>
                        <td width="100%">
                            <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 5px; margin-bottom: 8px;">
                                <tr>
                                    <td style="text-align:center" width="10%" rowspan="2">
                                        @if (!empty($res['monochrome']))
                                            <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs-report-bw.png')) }}" width="80px" border="0" style="margin-top: -20px;" alt="Logo RSUD Malangbong">
                                        @elseif ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
                                            <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs.png')) }}" width="80px" border="0" style="margin-top: -20px;" alt="Logo RSUD Malangbong">
                                        @else
                                            <img src="{{ asset('img/logo-rs.png') }}" width="80px" border="0" style="margin-top: -20px;" alt="Logo RSUD Malangbong">
                                        @endif
                                    </td>
                                    <td class="text-center" style="text-align:center;">
                                        <span style="display:block;text-align:center;font-size: 30pt;font-weight: 600;letter-spacing: 0px;color:#000000">
                                            {{ strtoupper($profile->namapemerintahan ?? $profile->namapemerintah ?? '') }}
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-center" style="text-align:center;">
                                        <span style="display:block;text-align:center;font-size: 11pt;font-weight: 600;letter-spacing: 0px;line-height:1.25;color:#000000">
                                            Jl. Raya Ciawi-Malangbong, Sukamanah, Kec. Malangbong, Kab. Garut, Jawa Barat<br>
                                            02625705007<br>
                                            E-mail: rsudmalangbonggarut@gmail.com
                                        </span>
                                    </td>
                                </tr>
                            </table>
                            <hr class="baris2">
                        </td>
                    </tr>
                </tbody>
            </table>
            <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" width="100%" >
                <thead style="display: table-header-group;">
                    <tr>
                        <th colspan="6" align="right" style="font-size: 10pt; font-weight: normal;">
                            <div>
                                <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" width="100%">
                                    <tbody>
                                        <tr>
                                            <td align="center" style="padding-bottom: 2mm;" colspan="4">
                                                <font style="font-size: 12pt;font-weight: bold;" color="#000000">HASIL
                                                    PEMERIKSAAN LABORATORIUM</font>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding-left: 10px; padding-bottom:7px;" width="22%">
                                                <font style="font-size: 9pt" color="#000000">Nama Pasien</font>
                                            </td>
                                            <td style="padding-bottom:7px;" width="27%">
                                                <font style="font-size: 9pt" color="#000000">:
                                                    {{ $dataReport['header']->namapasien ?? '' }}
                                                </font>
                                            </td>
                                            <td style="padding-bottom:7px;" width="25%">
                                                <font style="font-size: 9pt" color="#000000">No Lab</font>
                                            </td>
                                            <td style="padding-right: 10px;  padding-bottom:7px;" width="26%">
                                                <font style="font-size: 9pt;  word-wrap: break-word;"
                                                    color="#000000">:
                                                    {{ isset($dataRegis->noorder) ? $dataRegis->noorder:'-' }}</font>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td style="padding-left: 10px; padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">No. RM</font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">:
                                                    {{ $dataReport['header']->nocm ?? '' }}</font>
                                            </td>
                                             <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Tgl. Pengambilan Sample
                                                </font>
                                            </td>
                                            <td style="padding-right: 10px;  padding-bottom:7px;">
                                                <font style="font-size: 9pt;  color="#000000">:
                                                    @php
                                                        $tglPengambilan = $dataRegis->tglpengambilan ?? $dataRegis->updated_at ?? null;
                                                    @endphp
                                                    {{ $tglPengambilan ? \Carbon\Carbon::parse($tglPengambilan)->format('d-m-Y H:i:s') : '-' }}
                                                </font>
                                            </td> 
                                        </tr>
                                        <tr>
                                            <td style="padding-left: 10px; padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Tgl. Lahir / Umur</font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">:
                                                    {{ $dataReport['header']->tglkelahiran }} /
                                                    {{ \Carbon\Carbon::parse($dataReport['header']->tglkelahiran)->age }}
                                                </font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Tgl. Hasil Selesai</font>
                                            </td>
                                            <td style="padding-right: 10px;  padding-bottom:7px;">
                                                <font style="font-size: 9pt;  color="#000000">:
                                                    {{ !empty($tglhasillab->tglhasil) ? \Carbon\Carbon::parse($tglhasillab->tglhasil)->format('d-m-Y H:i:s') : '-' }}
                                                </font>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding-left: 10px; padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Jenis Kelamin</font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">:
                                                    {{ $dataReport['header']->jk == 'P' ? 'Perempuan' : 'Laki-Laki'  }}</font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Asal / Ruangan</font>
                                            </td>
                                            <td style="padding-right: 10px;  padding-bottom:7px;">
                                                <font style="font-size: 9pt;  color="#000000">:
                                                    {{ isset($dataRegis->ruanganasal ) ? $dataRegis->ruanganasal : '-'  }}
                                                </font>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding-left: 10px;padding-right: 10px; padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Alamat</font>
                                            </td>
                                            <td style="padding-bottom:7px;" rowspan="2">
                                                <font style="font-size: 9pt" color="#000000">@php
                                                    $alamat = $dataReport['header']->alamatlengkap;
                                                    $alamatBaru = wordwrap($alamat, 50, '<br />', true);
                                                    echo ': ' . $alamatBaru;
                                                @endphp</font>
                                            </td>
                                            <td style="padding-bottom:7px;">
                                                <font style="font-size: 9pt" color="#000000">Dokter Pengirim</font>
                                            </td>
                                            <td style="padding-right: 10px;  padding-bottom:7px;" rowspan="2">
                                                <font style="font-size: 9pt;  color="#000000">:
                                                    {{ isset($dataRegis->dokterpengirim ) ? $dataRegis->dokterpengirim : '-'  }}
                                                    {{-- $dataReport['details'][0]->clinician ? $dataReport['details'][0]->clinician : '-'  --}}
                                                </font>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding-left: 10px; padding-bottom:7px;">&nbsp;</td>
                                            <td style="padding-bottom:7px;">&nbsp;</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </th>
                    </tr>
                    <tr>
                        <th align="left"
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;padding-left: 3px;">
                            PEMERIKSAAN</th>
                        <th
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;">
                            HASIL</th>
                        <th
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;">
                            STATUS</th>
                        <th
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;">
                            SATUAN</th>
                        <th
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;">
                            NILAI NORMAL</th>
                        <th
                            style="padding-top: 1mm; padding-bottom: 1mm; border-top: 1.5px solid black;border-bottom: 1.5px solid black;">
                            METODE</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dataReport['details'] as $data)
                        @php
                            $hasResult = $data->hasil !== null && trim((string) $data->hasil) !== '';
                            $statusColor = !empty($monochrome) ? '#000000' : ($data->flag == 'H' ? 'red' : ($data->flag == 'L' ? '#0000ff' : '#000000'));
                            if ($data->nilaitext) {
                                $nilai = explode(' ~ ', $data->nilaitext);
                                $hasil = '';
                                $min = $nilai[0];
                                if (isset($nilai[1])) {
                                    $max = $nilai[1];
                                    $hasil = $data->hasil < $min ? ($hasil = 'Low') : ($hasil = '');
                                    $hasil = $data->hasil > $max ? ($hasil = 'High') : ($hasil = '');
                                }
                            }
                            $analis = '';
                            if ($analis == '' && isset($data->analis)) {
                                $analis = isset($data->analis) ? $data->analis : '';
                            }
                        @endphp
                        <tr>
                            <td colspan="6" style="text-align:left; padding-left: 3px;">{{-- $data->test_group ? $data->test_group :'' --}}</td>
                        </tr>
                        <tr>
                            <td
                                style="padding-left: {{ $hasResult ? '20px' : '3px' }}; font-weight: {{ $hasResult ? 'none' : 'bold' }};border-top: none;">
                                &nbsp; {{ $hasResult ? ' - ' : '' }}{{ $data->detailpemeriksaan }}</td>
                            <td style="text-align:center; font-weight: bold; color: {{ $statusColor }};">
                                {{ $data->hasil }}</td>
                            <td style="text-align:center; font-weight: bold; color: {{ $statusColor }};">
                                {{ $data->flag }}</td>
                            <td style="text-align:center;">
                                {{ $data->satuanstandar }}</td>
                            <td style="text-align:center;">
                                {{ $data->nilaitext }}</td>
                            <td style="text-align:center;">
                                {{ $data->metode }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @php
                $catatan = collect($dataReport['details'] ?? [])
                    ->pluck('catatan')
                    ->filter(function ($value) {
                        return trim((string) $value) !== '';
                    })
                    ->unique()
                    ->implode('; ');
            @endphp
            <div style="width: 100%; text-align: left; margin-top: 6px;"><strong>Catatan :</strong> {{ $catatan }}</div>
        </div>
    </main>
    <footer>
        <hr>
        <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" width="100%">
            <tr>
                <td style="padding-top:20px">
                    <table width="100%" cellspacing="0" cellpadding="0" border="0">
                        <tr>
                            <td style="30%"></td>
                            <td style="text-align:center">
                                <font style="font-size: 9pt;" color="#000000" ><u>Pemeriksa</u></font>
                            </td>
                            <td style="text-align:center">
                                <font style="font-size: 9pt;" color="#000000" ><u>Penanggung Jawab</u></font>
                            </td>
                        </tr>
                        <br>
                        <tr>
                            <td style="30%"></td>
                            <td style="text-align: center;vertical-align: middle">
                                <div class="lab-signature-layout">
                                    <img src="data:image/svg+xml;base64, {!! $ttepegawaiverif !!}" class="lab-code-image lab-verifier-code" alt="Kode verifikasi pemeriksa">
                                    <div class="lab-signature-identity">
                                        <u class="lab-signature-name">{{ isset($dataRegis->namapegawaiverif) ? $dataRegis->namapegawaiverif : '-'  }}</u>
                                        <span class="lab-signature-license">NIP: {{ isset($dataRegis->nipverifikator) ? $dataRegis->nipverifikator : '-' }}</span>
                                    </div>
                                    @if (!empty($labStampImage))
                                        <div class="lab-stamp-overlay">
                                            <img src="{{ $labStampImage }}" class="lab-stamp-image" style="transform: rotate({{ $labStampRotation }}deg);" alt="Cap Laboratorium RSUD Malangbong">
                                        </div>
                                    @endif
                                    @if (!empty($examinerSignatureImage))
                                        <div class="lab-verifier-signature-overlay">
                                            <img src="{{ $examinerSignatureImage }}" class="lab-verifier-signature" style="transform: rotate({{ $examinerSignatureRotation }}deg) scale({{ $examinerSignatureScale ?? 1 }});" alt="Tanda tangan pemeriksa laboratorium">
                                        </div>
                                    @endif
                                </div>
                            </td>
                            {{-- <td style="text-align:center"> --}}
                                {{-- <font style="font-size: 9pt;font-weight: 600" color="#000000" ><u>{{ $dataReport['details'][0]->pegawaiverifikator ?? "" }}</u></font> --}}
                                {{-- <font style="font-size: 9pt;font-weight: 600" color="#000000" ><u>{{ isset($dataRegis->namapegawaiverif) ? $dataRegis->namapegawaiverif : '-' }}</u></font> --}}
                            {{-- </td> --}}
                            <td style="text-align: center;vertical-align: middle">
                                <div class="lab-signature-layout">
                                    <img src="data:image/png;base64, {!! $ttedokterverif !!}" class="lab-code-image lab-doctor-code" alt="Kode verifikasi dokter">
                                    <div class="lab-signature-identity">
                                        <u class="lab-signature-name">{{ isset($dataRegis->dokterpemeriksa) ? $dataRegis->dokterpemeriksa : '-'  }}</u>
                                        <span class="lab-signature-license">SIP: {{ isset($dataRegis->nippegawaiverifikator) ? $dataRegis->nippegawaiverifikator : '-'  }}</span>
                                    </div>
                                    @if (!empty($doctorSignatureImage))
                                        <div class="lab-doctor-signature-overlay">
                                            <img src="{{ $doctorSignatureImage }}" class="lab-doctor-signature" style="transform: rotate({{ $doctorSignatureRotation }}deg) scale({{ $doctorSignatureScale ?? 1 }});" alt="Tanda tangan dokter laboratorium">
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding-bottom:30px;">
                                <font style="font-size: 8pt;font-weight: 600" color="#000000" ></font>
                            </td>
                            <td style="padding-bottom:30px;"></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </footer>
        </div>
    @endforeach
</body>

</html>
