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
            text-align: center;
            vertical-align: top;
            width: 50%;
        }

        /* Match the lab label/name gap; the 13px offset mirrors its break after the label. */
        .radiology-mark-layout {
            position: relative;
            width: 190px;
            height: 191.3px;
            margin: 13px auto 0;
            overflow: visible;
        }

        .radiographer-signature-layout {
            position: relative;
            width: 190px;
            height: 191.3px;
            margin: 13px auto 0;
            overflow: visible;
            background-color: transparent !important;
        }

        .radiographer-signature {
            position: absolute;
            z-index: 3;
            left: 50%;
            bottom: 86px;
            width: 120px;
            height: 90px;
            margin-left: -60px;
            object-fit: contain;
            transform-origin: center center;
            background-color: transparent !important;
        }

        .radiology-signature-overlay {
            position: absolute;
            z-index: 2;
            top: 29px;
            left: 50%;
            width: 150px;
            height: 150px;
            margin: 0 0 0 -156px;
            overflow: visible;
        }

        /* Reduced by 7 mm and raised to overlap the "Penanggung Jawab" heading. */
        .radiology-stamp {
            position: absolute;
            z-index: 2;
            right: -18.75px;
            bottom: 35px;
            display: block;
            width: 43mm;
            height: 43mm;
            transform-origin: center center;
        }

        /* Shift Dr Dicky's signature/cap group 1.5 cm up and 2 cm right, preserving overlap. */
        .radiology-signature-overlay-dicky {
            top: -28px;
            margin-left: -80px;
        }

        .radiology-signature-overlay-dicky .radiology-stamp {
            right: -73px;
        }

        .radiologist-signature {
            position: absolute;
            z-index: 3;
            right: 0;
            bottom: 54px;
            max-width: 130px;
            max-height: 85px;
            transform-origin: center center;
        }

        /* Center Dr Dicky's signature over the stamp; bounded random offsets retain at least ~80% overlap. */
        .radiologist-signature-dicky {
            z-index: 3;
            left: 77px;
            right: auto;
            bottom: 74px;
        }

        .radiology-printed-identities {
            position: absolute;
            z-index: 1;
            top: 91px;
            left: -30px;
            display: block;
            width: 250px;
            white-space: nowrap;
            background-color: transparent !important;
        }

        .radiology-printed-identity {
            position: relative;
            z-index: 1;
            background-color: transparent !important;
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
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="examiner-signature">
                        <span style="font-size: 10pt;">Penanggung Jawab,</span>
                        <div class="radiology-mark-layout">
                            <div class="radiology-printed-identities">
                                <i class="radiology-printed-identity">{{ $dataBridDokter != null ? $dataBridDokter : '' }}</i>
                                @if (!empty($raw->dokterradnosip) && !$isDickyRadiologist)
                                    <br><i class="radiology-printed-identity">{{ $raw->dokterradnosip }}</i>
                                @endif
                            </div>
                            <div class="radiology-signature-overlay{{ $isDickyRadiologist ? ' radiology-signature-overlay-dicky' : '' }}">
                                @if (!empty($radiologyStampPath))
                                    <img src="{{ $radiologyStampPath }}" class="radiology-stamp" style="transform: rotate({{ (int) ($radiologyStampRotation ?? 0) }}deg);" alt="Cap Radiologi RSUD Malangbong">
                                @endif
                                @if (!empty($doctorSignaturePath))
                                    <img src="{{ $doctorSignaturePath }}" class="radiologist-signature{{ $isDickyRadiologist ? ' radiologist-signature-dicky' : '' }}" style="{{ $isDickyRadiologist ? ('left: ' . ($radiologistSignatureLeft ?? 77) . 'px; bottom: ' . ($radiologistSignatureBottom ?? 74) . 'px; ') : '' }}transform: rotate({{ (int) ($radiologistSignatureRotation ?? 0) }}deg) scale({{ $radiologistSignatureScale ?? 1 }});" alt="Tanda tangan dokter radiologi">
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="examiner-signature">
                        <span style="font-size: 10pt;">Radiografer,</span>
                        <div class="radiographer-signature-layout">
                            <div class="radiology-printed-identities">
                                <i class="radiology-printed-identity">{{ !empty($raw->radiografer) ? $raw->radiografer : '-' }}</i>
                            </div>
                            @if (!empty($radiographerSignaturePath))
                                <img src="{{ $radiographerSignaturePath }}" class="radiographer-signature" style="transform: rotate({{ (int) ($radiographerSignatureRotation ?? 0) }}deg) scale({{ $radiographerSignatureScale ?? 1 }});" alt="Tanda tangan radiografer">
                            @endif
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

@endsection
