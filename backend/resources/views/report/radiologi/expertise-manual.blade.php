@extends('template.layout-expertise')
@section('title', 'Expertise Radiologi')
@section('page-style')
    <style>
        .infopasien tbody tr td {
            vertical-align: top;
            padding: 2px;
        }

        .infopasien tbody tr td:first-child,
        .infopasien tbody tr td:nth-child(4) {
            font-weight: bold;
        }

        .border {
            border: 1px solid black;
        }

        .menghilangkan-jarak p {
            margin: 0px;
            padding: 0px;
        }

        .examiner-signature {
            text-align: right;
        }

        .radiology-mark-layout {
            position: relative;
            width: 190px;
            height: 170px;
            margin-left: auto;
            margin-right: 0;
            overflow: visible;
        }

        /* Keep the mark group to the right, with the signature above the stamp and QR code. */
        .radiologist-code {
            position: absolute;
            z-index: 1;
            top: 50%;
            left: 50%;
            display: block;
            width: 72px;
            height: 72px;
            margin: -36px 0 0 -36px;
        }

        .radiology-signature-overlay {
            position: absolute;
            z-index: 2;
            top: 50%;
            left: 50%;
            width: 150px;
            height: 150px;
            margin: -75px 0 0 -156px;
            overflow: visible;
        }

        /* 25% larger than the original 150px mark, centered within its overlay. */
        .radiology-stamp {
            position: absolute;
            z-index: 2;
            right: -18.75px;
            bottom: -18.75px;
            display: block;
            width: 187.5px;
            height: 187.5px;
            transform-origin: center center;
        }

        .radiologist-signature {
            position: absolute;
            z-index: 3;
            right: 0;
            bottom: 35px;
            max-width: 130px;
            max-height: 85px;
            transform-origin: center center;
        }

        /* Move Dr Dicky's signature closer to center while keeping its intentional left offset. */
        .radiologist-signature-dicky {
            z-index: 3;
            left: -18px;
            right: auto;
            bottom: 32px;
        }
    </style>
@endsection

@php
    // Mempersingkat Jenis Kelamin Pasien
    if ($raw->jeniskelamin == 'Laki-laki') {
        $raw->jeniskelamin = '(L)';
    } elseif ($raw->jeniskelamin == 'Perempuan') {
        $raw->jeniskelamin = '(P)';
    } else {
        $raw->jeniskelamin = '-';
    }
    $isDickyRadiologist = stripos((string) ($raw->dokterrad ?? ''), 'dicky') !== false;
@endphp

@section('content')
    <tr>
        <td style="padding-top:2px;">
            <table cellspacing="0" cellpadding="0" border="0" width="100%" class="infopasien" class="tabel">
                <tbody>
                    <tr>
                        <td width="17%;" style="font-size: 10pt;">Nomor RM</td>
                        <td width="1%;" style="font-size: 10pt;">:</td>
                        <td width="34%;" style="font-size: 10pt;">{{ $raw->nocm }}</td>
                        <td width="15%;" style="font-size: 8pt;">Tanggal</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">
                            {{ App\Traits\Valet::getDateIndo(isset($raw->tglorder) ? $raw->tglorder : date('Y-m-d H:i:s')) }}
                        </td>
                    </tr>
                    <tr>
                        <td width="17%;" style="font-size: 10pt;">Nama</td>
                        <td width="1%;" style="font-size: 10pt;">:</td>
                        <td width="34%;" style="font-size: 10pt;">{{ $raw->namapasien }} {{ $raw->jeniskelamin }}</td>
                        <td width="15%;" style="font-size: 8pt;">Dokter Pengirim</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">{{ $raw->perujuk }}</td>
                    </tr>
                    <tr>
                        <td width="17%;" style="font-size: 8pt;">Ruangan</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">{{ $raw->namaruangan }}</td>
                        <td width="15%;" style="font-size: 8pt;">Tgl Lahir / Umur</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">{{ $raw->tgllahir }} </td>
                    </tr>
                    <tr>
                        <td width="17%;" style="font-size: 8pt;">Alamat</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">
                            {{ isset($raw->alamatkedua) ? $raw->alamatkedua : $raw->alamatlengkap }}</td>
                        <td width="17%;" style="font-size: 8pt;">Data Klinik</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">
                            {{ isset($raw->catatanklinis) ? $raw->catatanklinis : '-' }}
                        </td>
                    </tr>
                    <tr>
                        <td width="17%;" style="font-size: 8pt;">Jam Masuk</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">
                            {{ date('(H:i) d-M-Y', strtotime(isset($raw->tglverif) ? $raw->tglverif : date('Y-m-d H:i:s'))) }}
                        </td>
                        <td width="17%;" style="font-size: 8pt;">Jam Keluar</td>
                        <td width="1%;" style="font-size: 8pt;">:</td>
                        <td width="34%;" style="font-size: 8pt;">
                            {{ date('(H:i) d-M-Y', strtotime(isset($raw->tglexpertise) ? $raw->tglexpertise : date('Y-m-d H:i:s'))) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <hr style="padding-bottom: 0px;margin-bottom: 0px">
        </td>
    </tr>

    <tr>
        {{-- OLD CODE EXPERTISE  --}}
        <td style="padding:0px">
            @php
                $exper = explode('~', $raw->keterangan);
                //dd($exper);
                $datas = [];
                foreach ($exper as $r) {
                    $datas[] = [
                        'ket' => (string) $r,
                    ];
                }
                // dd($datas);
            @endphp
            <div style="text-align: left; margin-left:7px;padding-top: 10px;padding-bottom: 10px" class="menghilangkan-jarak">
                @foreach ($datas as $e => $val)
                    <p
                        style="margin-block-start: 0px; margin-block-end: 0px; margin-inline-start: 0px; margin-inline-end: 0px;font-size:16px;padding-top: -5px;margin-top: -5px;">
                        {!! nl2br(str_replace('~', '<br/>', $val['ket'])) !!}
                    </p>
                @endforeach
            </div>
            <hr style="padding: 0px;margin: 0px;">
            {{-- <span style="float: right; margin-right:7px;font-size: 12px;color: gray;">
                di edit {{ isset($raw->tanggal) ? $raw->tanggal : '' }}
            </span> --}}
        </td>

        {{-- NEW CODE EXPERTISE --}}
        {{-- @php
                    $processedTextconclusion = nl2br(str_replace('~', '<br/>', $dataBrid[0]->expertise_text_conclusion));
                    $processedTextfinding = nl2br(str_replace('~', '<br/>', $dataBrid[0]->expertise_text_finding));
                    // $dataBridArray = $dataBrid->toArray();
                    
                @endphp
        <td style="padding:0px">
            <div style="text-align: left; margin-left:7px">
                @if (isset($dataBrid) && $dataBrid->count() > 0)
                    @foreach ($dataBrid as $e)
                        <p style="margin-block-start: 0px; margin-block-end: 0px; margin-inline-start: 0px; margin-inline-end: 0px; font-size:14px;">
                            {!! nl2br(e(str_replace('~', '<br/>', $e->expertise_text_finding ?? ''))) !!}
                            <br>
                            <br>
                            {!! nl2br(e(str_replace('~', '<br/>', $e->expertise_text_conclusion ?? ''))) !!}
                        </p>
                        <hr>
                    @endforeach
                @else
                    <p style="margin-block-start: 0px; margin-block-end: 0px; margin-inline-start: 0px; margin-inline-end: 0px; font-size:14px;">
                        {!! nl2br(e($processedTextfinding ?? '')) !!}
                        <br>
                        <br>
                        {!! nl2br(e($processedTextconclusion ?? '')) !!}
                    </p>
                @endif
            </div>
            {{-- <hr> --}}
        </td>
    </tr>

    <tr>
        <td>
            <table width="100%">
                <tr>
                    <td class="examiner-signature">
                        <span style="font-size: 10pt;">Tanda Tangan Pemeriksa,</span>
                        <div class="radiology-mark-layout">
                            @if (!empty($ttde))
                                <img src="data:image/svg+xml;base64, {!! $ttde !!}" class="radiologist-code" alt="Kode verifikasi dokter radiologi">
                            @endif
                            <div class="radiology-signature-overlay">
                                @if (!empty($radiologyStampPath))
                                    <img src="{{ $radiologyStampPath }}" class="radiology-stamp" style="transform: rotate({{ (int) ($radiologyStampRotation ?? 0) }}deg);" alt="Cap Radiologi RSUD Malangbong">
                                @endif
                                @if (!empty($doctorSignaturePath))
                                    <img src="{{ $doctorSignaturePath }}" class="radiologist-signature{{ $isDickyRadiologist ? ' radiologist-signature-dicky' : '' }}" style="transform: rotate({{ (int) ($radiologistSignatureRotation ?? 0) }}deg) scale({{ $radiologistSignatureScale ?? 1 }});" alt="Tanda tangan dokter radiologi">
                                @endif
                            </div>
                        </div>
                        <i>{{ $dataBridDokter != null ? $dataBridDokter : '' }}</i>
                        @if (!empty($raw->dokterradnosip))
                            <br><i>{{ $raw->dokterradnosip }}</i>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>

@endsection
