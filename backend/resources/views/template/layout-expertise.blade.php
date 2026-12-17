<!DOCTYPE html>
<html>
@php
    $profile = App\Http\Controllers\Controller::static_profile();
@endphp

<head>
    <title>@yield('title')</title>
    <meta name="robots" content="noindex">
    <meta name="googlebot" content="noindex">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    @if ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
    @else
        {{-- <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Montserrat:ital@0;1&family=Mukta&family=Poppins:wght@400&display=swap"
            rel="stylesheet"> --}}
    @endif

    @if (empty($res['monochrome']))
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.4.0/jspdf.umd.min.js"></script>
    @endif

    <style>
        /* @font-face {
            font-family:'Poppins', sans-serif;
            src: url('fonts/Poppins-Bold.ttf');
        } */
        :root {
            /* font-family: 'Montserrat', sans-serif;
            font-family: 'Poppins', sans-serif; */
            /* --font:Tahoma,Verdana,Segoe,sans-serif;  */
            --font: Arial, Helvetica, sans-serif;
        }
    </style>

    @if ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
        @if (!empty($res['monochrome']))
            <link rel="stylesheet" href="{{ public_path('css/paper.css') }}">
            <link rel="stylesheet" href="{{ public_path('css/table-v2.css') }}">
            <link rel="stylesheet" href="{{ public_path('css/style.css') }}">
        @else
            <link rel="stylesheet" href="css/paper.css ">
            <link rel="stylesheet" href="css/table-v2.css">
            {{-- <link rel="stylesheet" href="css/tabel.css"> --}}
            <link rel="stylesheet" href="css/style.css">
        @endif
        <style>
            body,
            td,
            th,
            span,
            p {
                font-family: Arial, Helvetica, sans-serif !important;
            }
        </style>
    @else
        {{-- @if (stripos(\Request::url(), 'localhost') !== false || stripos(\Request::url(), '127.0.0.1') !== false) --}}
        <link rel="stylesheet" href="{{ asset('css/paper.css') }} ">
        <link rel="stylesheet" href="{{ asset('css/table-v2.css') }}">
        {{-- <link rel="stylesheet" href="{{ asset('css/tabel.css') }}"> --}}
        <link rel="stylesheet" href="{{ asset('css/style.css') }}">
        {{-- @else
            <link rel="stylesheet" href="{{ asset('service/css/paper.css') }} ">
            <link rel="stylesheet" href="{{ asset('service/css/table-v2.css') }}">
            <link rel="stylesheet" href="{{ asset('service/css/tabel.css') }}">
            <link rel="stylesheet" href="{{ asset('service/css/style.css') }}">
        @endif --}}
    @endif

    @if (!empty($res['monochrome']))
        <style>
            * {
                color: #000 !important;
                background-color: #fff !important;
                border-color: #000 !important;
            }

            .radiology-signature-overlay,
            .radiology-stamp,
            .radiologist-signature,
            .radiographer-signature-layout,
            .radiographer-signature,
            .radiology-printed-identity {
                background-color: transparent !important;
            }
        </style>
    @endif
</head>
<style type="text/css" media="print">
    @media print {
        @page {
            /* size: 215 mm 140 mm landscape; */
            size: 140mm 215mm; 
            margin: 0;
            /* size: portrait; */
        }

        footer {
            display: none
        }

        header {
            display: none
        }


    }
</style>
<style>
    body,
    td,
    th,
    span,
    p {
        font-family: Tahoma, Geneva, sans-serif;
        !important;
        font-size: 11px;
    }

    /* tr td {
        padding: 2px 4px 2px 4px;
    } */

    .borderss {
        border-bottom: 1px solid black;
    }

    .baris1 {
        border: 2px solid #000000;
    }

    .baris2 {
        border: 1px solid #000000;
    }

    .garishalus {
        border: 0.01em solid #9a9a9a;
    }

    .garishalus tr td {
        border: 0.01em solid #9a9a9a;
        /* border: thin solid #9a9a9a; */
    }



    .garis6 td {
        padding: 3px !important;
    }
</style>

@if ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))

    <body style="margin: 0">
    @else
        @if (isset($print) && $print == true)

            <body style="background-color: #CCCCCC;margin: 0" onLoad="window.print()">
            @else

                <body style="background-color: #CCCCCC;margin: 0">
        @endif
@endif

<body>
    @yield('page-style')
    <div>
        {{-- @if ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
            <table cellspacing="0" width="100%" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:10px;padding-top:0px">
            @else
                <table cellspacing="0" width="100%" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:10px;padding-top:0px"
                    width="{{ $pageWidth }}">
        @endif --}}
        <table cellspacing="0" width="100%" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:10px;padding-top:0px">
        <tbody width="100%">
            <tr>
                <td width="100%">
                    <table width="100%" cellspacing="0" cellpadding="0" style="margin-top: 5px; margin-bottom: 8px;">
                        <tr>
                            <td style="text-align:center" width="10%" rowspan="2">
                                @if (!empty($res['monochrome']))
                                    <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs-report-bw.png')) }}" width="80px" height="80px" border="0" style="display: block; margin: -20px auto 0;" alt="Logo RSUD Malangbong">
                                @elseif ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
                                    <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs.png')) }}" width="80px" height="80px" border="0" style="display: block; margin: -20px auto 0;" alt="Logo RSUD Malangbong">
                                @else
                                    <img src="{{ asset('img/logo-rs.png') }}" width="80px" height="80px" border="0" style="display: block; margin: -20px auto 0;" alt="Logo RSUD Malangbong">
                                @endif
                            </td>
                            <td class="text-center">
                                <span style="display:block;text-align:center;font-size: 30pt;font-weight: 600;letter-spacing: 0px;color:#000000">
                                    {{ strtoupper($profile->namapemerintahan ?? $profile->namapemerintah ?? 'UOBK RSUD MALANGBONG') }}
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-center">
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
            <tr>
                @yield('content')
            </tr>

        </tbody>
        </table>
    </div>
</body>

</html>
