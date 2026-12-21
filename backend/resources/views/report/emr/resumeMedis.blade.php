<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Cetakan Resume Medis</title>

    <style>
        @page {
            padding: 0;
        }

        html,
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            line-height: 1.15;
            color: #000;
        }

        small {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif !important;
        }

        .block {
            display: block;
        }

        .salinan {
            width: auto;
            border: 1px solid black;
            padding: 1px 17px;
            margin-bottom: .6rem;
        }

        .salinan .tebal {
            font-size: 12pt;
        }

        .tebal {
            font-weight: bold;
        }

        .resume-header {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
        }

        .resume-header th {
            padding: 2px 3px;
            vertical-align: top;
        }

        .section-table {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .section-table td {
            border: 1px solid #000;
            padding: 3px 4px;
            vertical-align: top;
        }

        .diagnosis-table,
        .procedure-table {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .diagnosis-cell,
        .procedure-cell {
            border: 1px solid #000;
            padding: 3px;
            vertical-align: top;
        }

        .inner-table,
        .inner-th,
        .inner-td {
            border: 1px solid #000;
        }

        .inner-th,
        .inner-td {
            padding: 3px;
        }

        .normal {
            font-weight: normal;
            font-family: 'Times New Roman', Times, serif;
        }

        .label-top {
            vertical-align: top;
        }

        .medium {
            font-size: 10.5pt;
        }

        .document-title {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 15pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .doctor-signature-layout {
            width: 175pt;
            height: 105pt;
            margin: 0 auto;
            table-layout: fixed;
            border-collapse: collapse;
        }

        .doctor-signature-scan-cell {
            width: 70pt;
            padding: 0;
            text-align: left;
            vertical-align: middle;
        }

        .doctor-signature-qr-cell {
            width: 105pt;
            padding: 0;
            text-align: center;
            vertical-align: middle;
        }

        .doctor-signature-qr {
            position: relative;
            z-index: 1;
            display: block;
            width: 105pt;
            height: 105pt;
            margin: 0 auto;
        }

        .doctor-signature-scan {
            position: relative;
            z-index: 9999;
            display: block;
            transform-origin: center center;
            background-color: transparent !important;
        }

        hr {
            border: 0;
            border-top: 0.5px solid #000;
            margin: 1px 0;
        }

        .styled-pre {
            font-weight: normal;
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            color: black;
            display: unset;
        }
    </style>
</head>

<body>

    <table class="salinan">
        <thead>
            <tr>
                <td><span class="tebal">SALINAN</span></td>
            </tr>
        </thead>
    </table>
    <table class="resume-header" style="border: 1px solid black;width:100%;border-collapse: collapse;border-bottom:none">
        <thead>
            <tr>
                <th width="60%" style="border: 1px solid black">
                    <table style="width:100%;border-collapse: collapse">
                        <tr>
                            <td width="20%" style="text-align: right">
                                <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs-report-bw.png')) }}" style="width: 50px; padding-left:5px" alt="Logo RSUD Malangbong">
                            </td>
                            <td>
                                <table style="border-collapse: collapse;" cellpadding="0" cellspacing="0">
                                    <tr>
                                        <td style=" text-align: center;padding:0px">
                                            <small style="text-transform:uppercase;font-size:9pt;display: block;"
                                                class="normal">{{$profile->reportdisplay}}</small>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="text-align: center; padding:0px">
                                            <small style="text-transform:uppercase;font-size:9pt;display: block;"
                                                class="normal">Dinas Kesehatan
                                            </small>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="text-align: center; padding:0px">
                                            <small style="text-transform:uppercase;font-size:9pt;font-weight:bold;"
                                                class="normal">{{$profile->namalengkap}}</small>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="text-align: center; padding:0px">
                                            <small style="font-size:9pt;" class="normal">{{$profile->alamatlengkap}} . Tlp.{{$profile->fixedphone}}, ${{$profile->faksimile}}</small>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="text-align: center; padding:0px">
                                            <small style="font-size:9pt;" class="normal">Email : {{$profile->alamatemail}}</small>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </th>
                <th width="40%" rowspan="3"
                    style="border-top: 1px solid black;vertical-align:baseline;position:relative;">
                    <table style="margin-top:3px; padding:0px;position:relative;top:1.5%" width="100%">
                        <tr>
                            <td style="width:35%;">
                                <span class="medium normal">Nomor RM</span>
                            </td>
                            <td style="width:2%;">
                                <span class="medium normal">:</span>
                            </td>
                            <td>
                                <span class="medium tebal">{{ $identitas['nocm'] }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td class="label-top">
                                <span class="medium normal">Nama</span>
                            </td>
                            <td class="label-top">
                                <span class="medium normal">:</span>
                            </td>
                            <td>
                                <span class="medium tebal">{{ $identitas['namapasien'] }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="medium normal">Tanggal Lahir</span>
                            </td>
                            <td>
                                <span class="medium normal">:</span>
                            </td>
                            <td>
                                <span class="medium tebal">{{ date('d/m/Y', strtotime($identitas['tgllahir'])) }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="medium normal">Jenis Kelamin</span>
                            </td>
                            <td>
                                <span class="medium normal">:</span>
                            </td>
                            <td>
                                <span class="medium tebal">{{ $identitas['jeniskelamin'] }}</span>
                            </td>
                        </tr>
                    </table>
                </th>
            </tr>
            <tr>
                <th style="border: 1px solid black;text-align: center;border-bottom:none;position:relative;">
                    <span class="tebal document-title" style="position:relative;top:-4px">RESUME MEDIS RAWAT INAP</span>
                </th>
            </tr>
        </thead>
    </table>

@php
    $resumeFooterDate = $registrasi['tglpulang'] ?? null;
    if (empty($resumeFooterDate)) {
        $resumeFooterDate = $registrasi['tglregistrasi'] ?? null;
    }
    $resumeDoctor = $registrasi['dokter'] ?? ($identitas['dpjp'] ?? '');
    $diagnosaUtama = [];
    $diagnosaSekunder = [];
    $diagnosaDokter = [];
    $diagnosisRows = $data['diagnosaDokter'] ?? [];

    if (is_array($diagnosisRows)) {
        foreach ($diagnosisRows as $diagnosis) {
            $doctorDescription = trim((string) ($diagnosis['ketDiagnosaDok'] ?? ''));
            if ($doctorDescription !== '') {
                $diagnosaDokter[] = $doctorDescription;
            }

            $diagnosisType = $diagnosis['jenisDiagnosa']['label'] ?? '';
            $diagnosisLabel = trim((string) ($diagnosis['diagnosaIcd10']['label'] ?? ''));
            if ($diagnosisLabel === '') {
                continue;
            }

            $diagnosisParts = explode('--', $diagnosisLabel, 2);
            $mappedDiagnosis = [
                'code' => $diagnosisParts[0] ?? '',
                'name' => $diagnosisParts[1] ?? ($diagnosisParts[0] ?? ''),
            ];

            if ($diagnosisType === 'Primary / utama') {
                $diagnosaUtama[] = $mappedDiagnosis;
            } elseif ($diagnosisType === 'Secondary') {
                $diagnosaSekunder[] = $mappedDiagnosis;
            }
        }
    }

    $tindakan = [];
    $tindakanDokter = [];
    $procedureRows = $data['detailTindakan'] ?? [];
    if (is_array($procedureRows)) {
        foreach ($procedureRows as $procedure) {
            $doctorDescription = trim((string) ($procedure['ketTindakanDokter'] ?? ''));
            if ($doctorDescription !== '' && !in_array($doctorDescription, $tindakanDokter, true)) {
                $tindakanDokter[] = $doctorDescription;
            }

            $procedureLabel = trim((string) ($procedure['diagnosaIcd9']['label'] ?? ''));
            if ($procedureLabel !== '') {
                $procedureParts = explode('--', $procedureLabel, 2);
                $tindakan[] = [
                    'code' => $procedureParts[0] ?? '',
                    'name' => $procedureParts[1] ?? ($procedureParts[0] ?? ''),
                ];
            }
        }
    }

    // Older resume documents store the doctor action at the top level even when
    // detailTindakan only contains the empty UI row. Match the reference print
    // which uses that top-level text as the doctor actions when present.
    $legacyDoctorAction = trim((string) ($data['ketTindakanDokter'] ?? ''));
    if ($legacyDoctorAction !== '') {
        $tindakanDokter = [$legacyDoctorAction];
    }

    $detailObatResep = $data['detailObatResep'] ?? [];
@endphp

<table class="section-table" style="position:relative;top:-46px">
    <tr>
        <td style="border: 1px solid black;text-align: left; padding-left:4px" width="25%">
            <span class="normal" style="font-size:10.5pt;display:block">Tanggal Masuk :</span>
            <span class="normal" style="font-size:10.5pt;display:block">
                {{ !empty($registrasi['tglregistrasi']) ? date('d/m/Y H:i:s', strtotime($registrasi['tglregistrasi'])) : '' }}
            </span>
        </td>
        <td style="border: 1px solid black;text-align: left;padding-left:4px" width="35%">
            <span class="normal" style="font-size:10.5pt;display:block">Tanggal Keluar / Meninggal :</span>
            <span class="normal" style="font-size:10.5pt;display:block">
                {{ !empty($registrasi['tglpulang']) ? date('d/m/Y H:i:s', strtotime($registrasi['tglpulang'])) : '' }}
            </span>
        </td>
        <td style="border: 1px solid black;text-align: left;padding-left:4px">
            <span class="normal" style="font-size:10pt">Ruang Rawat Terakhir :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:5px">{{ $registrasi['namaruangan'] ?? '' }}</span>
        </td>
    </tr>
</table>
<table class="section-table" style="position:relative;top:-46px">
    <tr>
        <td style="border: 1px solid black;text-align: left;padding-left:4px" width="40%">
            <span class="normal" style="font-size:10pt">Penangung Pembayaran :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:10px">{{ $registrasi['kelompokpasien'] ?? '' }}</span>
        </td>
        <td style="border: 1px solid black;text-align: left;padding-left:4px">
            <span class="normal" style="font-size:10pt">Diagnosis/Masalah waktu Masuk :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:10px">{{ $data['diagnosisMasuk'] ?? '' }}</span>
        </td>
    </tr>
    <tr>
        <td style="border: 1px solid black;text-align: left;padding-left:4px" width="50%">
            <span class="normal" style="font-size:10pt">Cara Masuk :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:15px">{{ $registrasi['asalrujukan'] ?? '' }}</span>
        </td>
        <td style="border: 1px solid black;text-align: left;padding-left:4px">
            <span class="normal" style="font-size:10pt">Alergi (reaksi obat) :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:10px">{{ $data['alergiReaksiObat'] ?? '' }}</span>
        </td>
    </tr>
    <tr>
        <td colspan="2" style="border: 1px solid black;text-align: left;padding-left:4px">
            <span class="normal" style="font-size:10pt">DPJP :</span>
            <span class="normal" style="font-size:10.5pt;margin-left:10px">{{ $resumeDoctor }}</span>
        </td>
    </tr>
</table>

<div style="display:block;position:relative;top:-1.8rem">
    <hr>
    <table width="100%">
        <tr>
            <td class="label-top" width="25%"><span class="normal medium block">Ringkasan Riwayat Penyakit</span></td>
            <td width="2%" class="label-top"><span class="normal medium block">:</span></td>
            <td class="label-top"><span class="normal medium">{{ $data['riwayatPenyakit'] ?? '' }}</span></td>
        </tr>
    </table>
    <hr>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium">Pemeriksaan Fisik</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td>
                <table width="100%">
                    <tr>
                        <td width="6%"><span class="normal medium block">TD</span></td>
                        <td width="8%"><span class="normal medium block">{{ $data['tekananDarah'] ?? '' }}</span></td>
                        <td width="13%"><span class="normal medium block">mmhg</span></td>
                        <td width="6%"><span class="normal medium block">Nadi</span></td>
                        <td width="7%" style="text-align:center"><span class="normal medium block">{{ $data['nadi'] ?? '' }}</span></td>
                        <td width="13%"><span class="normal medium block">x/mnt</span></td>
                        <td width="14%"><span class="normal medium block">Pernafasan</span></td>
                        <td width="8%" style="text-align:center"><span class="normal medium block">{{ $data['pernapasan'] ?? '' }}</span></td>
                        <td><span class="normal medium block">x/mnt</span></td>
                    </tr>
                    <tr>
                        <td width="6%"><span class="normal medium">Suhu</span></td>
                        <td width="8%" style="text-align:center"><span class="normal medium">{{ $data['suhu'] ?? '' }}</span></td>
                        <td width="13%"><span class="normal medium">c</span></td>
                        <td width="6%"><span class="normal medium">TB</span></td>
                        <td width="7%" style="text-align:center"><span class="normal medium">{{ $data['tinggiBadan'] ?? '' }}</span></td>
                        <td width="13%"><span class="normal medium">cm</span></td>
                        <td width="8%"><span class="normal medium">BB</span></td>
                        <td width="8%"><span class="normal medium">{{ $data['beratBadan'] ?? '' }}</span></td>
                        <td><span class="normal medium">kg</span></td>
                        <td width="10%"><span class="normal medium">SPO2</span></td>
                        <td width="8%"><span class="normal medium">{{ $data['SPO2'] ?? '' }}</span></td>
                        <td><span class="normal medium">%</span></td>
                    </tr>
                </table>
                @if (!empty($data['pemeriksaanFisik'] ?? ''))
                    <span class="normal medium block">{{ $data['pemeriksaanFisik'] }}</span>
                @endif
            </td>
        </tr>
    </table>

    @if (!empty($data['pemeriksaanFisikLain'] ?? ''))
        <hr>
        <table width="100%">
            <tr>
                <td width="25%" class="label-top"><span class="normal medium block">Pemeriksaan Fisik Lainnya</span></td>
                <td width="2%" class="label-top"><span class="normal medium">:</span></td>
                <td><span class="normal medium block">{{ $data['pemeriksaanFisikLain'] }}</span></td>
            </tr>
        </table>
    @endif

    <hr>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top">
                <span class="normal medium block">Pemeriksaan Penunjang /<br>Diagnostik Terpenting</span>
            </td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top" style="white-space:pre-wrap">{{ $data['pemeriksaPenunjang'] ?? '' }}</td>
        </tr>
    </table>
    <hr>
    <div style="height:50pt"></div>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium block">Terapi pengobatan selama di rumah sakit</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top" style="white-space:pre-wrap;text-align:left;padding-left:2px">{{ $data['terapi'] ?? '' }}</td>
        </tr>
    </table>
    <hr>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium block">Perkembangan setelah perawatan</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top"><span class="normal medium block">{{ $data['perkembanganSetelahPerawatan'] ?? '' }}</span></td>
        </tr>
    </table>
    <hr>

    <table class="diagnosis-table">
        <tr>
            <td width="43%" class="label-top diagnosis-cell">
                <table width="100%" class="label-top">
                    <tr>
                        <td width="25%" class="label-top"><span class="normal medium block">Diagnosa Utama :</span></td>
                        <td class="label-top" width="70%">
                            @foreach ($diagnosaUtama as $diagnosis)
                                <span class="normal medium block">{{ $diagnosis['name'] }}</span>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <td class="label-top"><span class="normal medium block">Diagnosa Sekunder :</span></td>
                        <td class="label-top">
                            @foreach ($diagnosaSekunder as $diagnosis)
                                <span class="normal medium block">{{ $loop->iteration }}. {{ $diagnosis['name'] }}</span>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </td>
            <td width="26%" class="label-top diagnosis-cell">
                <table width="100%">
                    <tr>
                        <td width="45%" class="label-top"><span class="normal medium block">ICD 10 :</span></td>
                        <td class="label-top">
                            @foreach ($diagnosaUtama as $diagnosis)
                                <span class="normal medium block">{{ $diagnosis['code'] }}</span>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <td class="label-top"></td>
                        <td class="label-top">
                            @foreach ($diagnosaSekunder as $diagnosis)
                                <span class="normal medium block">{{ $loop->iteration }}. {{ $diagnosis['code'] }}</span>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </td>
            <td width="31%" class="label-top diagnosis-cell">
                <table width="100%">
                    <tr>
                        <td width="35%" class="label-top"><span class="normal medium block">Diagnosa Dokter :</span></td>
                        <td width="65%" class="label-top">
                            @foreach ($diagnosaDokter as $diagnosis)
                                <span class="normal medium block">{{ $diagnosis }}</span>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <hr>

    <table class="procedure-table">
        <tr>
            <td width="63%" class="label-top procedure-cell">
                <table width="100%" class="label-top">
                    <tr>
                        <td width="25%" class="label-top"><span class="normal medium block">Tindakan Dokter :</span></td>
                        <td class="label-top" width="75%">
                            @foreach ($tindakanDokter as $procedure)
                                <span class="normal medium block">{{ $procedure }}</span>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </td>
            <td width="37%" class="label-top procedure-cell">
                <table width="100%">
                    <tr>
                        <td width="45%" class="label-top"><span class="normal medium block">ICD 9 :</span></td>
                        <td class="label-top">
                            @foreach ($tindakan as $procedure)
                                <span class="normal medium block">{{ $loop->iteration }}. {{ $procedure['code'] }}</span>
                            @endforeach
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <hr>

    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium block">Edukasi / Instruksi tindak lanjut</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top">
                <span class="normal medium block">{{ $data['edukasiInstruksiTindakLanjut'] ?? ($data['edukasiTindakLanjut'] ?? '') }}</span>
            </td>
        </tr>
    </table>
    <hr>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium block">Interuksi/Anjuran dan Edukasi (Follow Up)</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top"><span class="normal medium block">{{ $data['hasilIntruksi'] ?? '' }}</span></td>
        </tr>
    </table>

    @if (!empty($data['diet'] ?? ''))
        <hr>
        <table width="100%">
            <tr>
                <td width="25%"><span class="normal medium block">Diet</span></td>
                <td width="2%"><span class="normal medium">:</span></td>
                <td><span class="normal medium block">{{ $data['diet'] }}</span></td>
            </tr>
        </table>
    @endif

    @if (!empty($data['kesadaran'] ?? '') || !empty($data['skalaNyeri']['label'] ?? '') || !empty($data['gcs'] ?? ''))
        <hr>
        <table width="100%">
            <tr>
                <td width="25%" class="label-top"><span class="normal medium block">Kesadaran</span></td>
                <td width="2%" class="label-top"><span class="normal medium">:</span></td>
                <td class="label-top"><span class="normal medium block">{{ $data['kesadaran'] ?? '' }}</span></td>
                <td width="12%" class="label-top"><span class="normal medium block">Skala Nyeri</span></td>
                <td width="2%" class="label-top"><span class="normal medium">:</span></td>
                <td width="20%" class="label-top"><span class="normal medium block">{{ $data['skalaNyeri']['label'] ?? '' }}</span></td>
                <td width="5%" class="label-top"><span class="normal medium block">GCS</span></td>
                <td width="2%" class="label-top"><span class="normal medium">:</span></td>
                <td class="label-top"><span class="normal medium block">{{ $data['gcs'] ?? '' }}</span></td>
            </tr>
        </table>
    @endif

    <table style="border-collapse:collapse" width="100%" class="inner-table">
        <tr>
            <th class="inner-th" width="55%"><span class="normal medium">Nama Obat Pulang</span></th>
            <th class="inner-th" width="10%"><span class="normal medium">Jumlah</span></th>
            <th class="inner-th"><span class="normal medium">Dosis</span></th>
            <th class="inner-th" width="10%"><span class="normal medium">Frekuensi</span></th>
            <th class="inner-th"><span class="normal medium">Waktu Pakai</span></th>
        </tr>
        @if (is_array($detailObatResep))
            @foreach ($detailObatResep as $item)
                @if (!empty($item['obat']['label'] ?? ''))
                    <tr>
                        <td class="inner-td"><span class="normal medium">{{ $item['obat']['label'] }}</span></td>
                        <td class="inner-td" style="text-align:center"><span class="normal medium">{{ $item['jumlah'] ?? '' }}</span></td>
                        <td class="inner-td" style="text-align:center"><span class="normal medium">{{ $item['dosis'] ?? '' }}</span></td>
                        <td class="inner-td" style="text-align:center"><span class="normal medium">{{ $item['aturanPakai'] ?? '' }}</span></td>
                        <td class="inner-td" style="text-align:center"><span class="normal medium">{{ $item['waktuPakai'] ?? '' }}</span></td>
                    </tr>
                @endif
            @endforeach
        @endif
    </table>
    <hr>

    <table width="100%">
        <tr>
            <td width="21%" class="label-top"><span class="normal medium block">Kondisi Waktu Keluar</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td width="12%">
                <input type="checkbox" {{ isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'Sembuh' ? 'checked' : '' }} />
                <span class="normal medium" style="position:relative;top:-7px">Sembuh</span>
            </td>
            <td width="14%">
                <input type="checkbox" {{ isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'Pindah RS' ? 'checked' : '' }} />
                <span class="normal medium" style="position:relative;top:-7px">Pindah RS</span>
            </td>
            <td width="10%">
                <input type="checkbox" {{ isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'PAPS' ? 'checked' : '' }} />
                <span class="normal medium" style="position:relative;top:-7px">PAPS</span>
            </td>
            <td width="13%">
                <input type="checkbox" {{ isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'Meninggal' ? 'checked' : '' }} />
                <span class="normal medium" style="position:relative;top:-7px">Meninggal</span>
            </td>
            <td width="12%">
                <input type="checkbox" {{ isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'Lainnya' ? 'checked' : '' }} />
                <span class="normal medium" style="position:relative;top:-7px">Lain-lain</span>
            </td>
            @if (isset($data['kondisiKeluar']) && $data['kondisiKeluar'] == 'Lainnya')
                <td width="2%"><span class="normal medium" style="position:relative;top:-5px">Ket:</span></td>
                <td width="10%"><span class="normal medium" style="position:relative;top:-5px">{{ $data['kondisiKeluarLainya'] ?? '' }}</span></td>
            @endif
        </tr>
    </table>
    <table width="100%">
        <tr>
            <td width="25%" class="label-top"><span class="normal medium block">Tanggal Kontrol Poliklinik</span></td>
            <td width="2%" class="label-top"><span class="normal medium">:</span></td>
            <td class="label-top"><span class="normal medium block">{{ $identitas['tglkontrol'] ?? '' }}</span></td>
        </tr>
    </table>

    @foreach ([
        'Function' => 'prognosisAdFunct',
        'Vitam' => 'prognosisAdVitam',
        'Sanationam' => 'prognosisAdSanationam',
    ] as $prognosisType => $fieldPrefix)
        <table width="100%">
            <tr>
                <td width="25%" class="label-top"><span class="normal medium block">Prognosis Ad. {{ $prognosisType }}</span></td>
                <td width="2%" class="label-top"><span class="normal medium">:</span></td>
                <td width="15%">
                    <input type="checkbox" {{ isset($data[$fieldPrefix . '_1']) && $data[$fieldPrefix . '_1'] == 'Ad Bonam' ? 'checked' : '' }} />
                    <span class="normal medium" style="position:relative;top:-7px">Ad. Bonam</span>
                </td>
                <td width="15%">
                    <input type="checkbox" {{ isset($data[$fieldPrefix . '_2']) && $data[$fieldPrefix . '_2'] == 'Ad Malam' ? 'checked' : '' }} />
                    <span class="normal medium" style="position:relative;top:-7px">Ad. Malam</span>
                </td>
                <td width="20%">
                    <input type="checkbox" {{ isset($data[$fieldPrefix . '_3']) && $data[$fieldPrefix . '_3'] == 'Dubia Ad Bonam' ? 'checked' : '' }} />
                    <span class="normal medium" style="position:relative;top:-7px">Dubia Ad. Bonam</span>
                </td>
                <td>
                    <input type="checkbox" {{ isset($data[$fieldPrefix . '_4']) && $data[$fieldPrefix . '_4'] == 'Dubia Ad Malam' ? 'checked' : '' }} />
                    <span class="normal medium" style="position:relative;top:-7px">Dubia Ad. Malam</span>
                </td>
            </tr>
        </table>
    @endforeach

    <br>
    <table width="100%" style="page-break-inside:avoid;break-inside:avoid">
        <tr>
            <td width="80%"></td>
            <td width="50%">
                <table width="90%">
                    <tr>
                        <td>
                            <span class="normal medium block">Garut, {{ $resumeFooterDate ? \Carbon\Carbon::parse($resumeFooterDate)->format('d F Y') : '' }}</span>
                            <span class="normal medium block">Dokter Penanggung Jawab Pelayanan</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="text-align:center">
                            <table class="doctor-signature-layout" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td class="doctor-signature-scan-cell">
                                        @if (!empty($doctorSignatureImage) && !empty($resumeDoctorSignaturePlacement))
                                            <img
                                                src="{{ $doctorSignatureImage }}"
                                                class="doctor-signature-scan"
                                                style="width:{{ $resumeDoctorSignaturePlacement['width'] }}pt;
                                                    height:{{ $resumeDoctorSignaturePlacement['height'] }}pt;
                                                    left:{{ $resumeDoctorSignaturePlacement['left'] }}pt;
                                                    top:{{ $resumeDoctorSignaturePlacement['top'] }}pt;
                                                    transform: rotate({{ $resumeDoctorSignaturePlacement['rotation'] }}deg);"
                                                alt="Tanda tangan dokter">
                                        @endif
                                    </td>
                                    <td class="doctor-signature-qr-cell">
                                        <img src="data:image/png;base64,{{ $tte }}" class="doctor-signature-qr" alt="Kode QR tanda tangan elektronik dokter">
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="text-align:center"><span class="normal medium block">{{ $resumeDoctor }}</span></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <table style="margin-top:5px">
        <tr>
            <td>
                <span class="normal medium block" style="font-size:9.5pt">Disclaimer : Dokumen ini milik pasien yang bersifat rahasia,dan tidak boleh disebarluaskan</span>
            </td>
        </tr>
    </table>
</div>
</body>

</html>
