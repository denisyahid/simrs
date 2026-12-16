<!DOCTYPE html>
<html>
@php
    $profile = App\Http\Controllers\Controller::static_profile();
@endphp
<head>
    <title>@yield('title')</title>
    <meta name="robots" content="noindex">
    <meta name="googlebot" content="noindex">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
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
        @if (stripos(\Request::url(), 'localhost') !== false || stripos(\Request::url(), '127.0.0.1') !== false || stripos(\Request::url(), 'rsudbali') !== false)
        <link rel="stylesheet" href="{{ asset('css/paper.css') }} ">
        <link rel="stylesheet" href="{{ asset('css/table-v2.css') }}">
        {{-- <link rel="stylesheet" href="{{ asset('css/tabel.css') }}"> --}}
        <link rel="stylesheet" href="{{ asset('css/style.css') }}">
        @else
            <link rel="stylesheet" href="{{ asset('service/css/paper.css') }} ">
            <link rel="stylesheet" href="{{ asset('service/css/table-v2.css') }}">
            {{-- <link rel="stylesheet" href="{{ asset('service/css/tabel.css') }}"> --}}
            <link rel="stylesheet" href="{{ asset('service/css/style.css') }}">
        @endif
    @endif

    @if (!empty($res['monochrome']))
        <style>
            * {
                color: #000 !important;
                background-color: #fff !important;
                border-color: #000 !important;
            }
        </style>
    @endif
</head>
<style type="text/css" media="print">
    @media print {
        @page {
            size: 215 mm 140 mm landscape;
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
        font-family:   Tahoma, Geneva, sans-serif;
        font-size: 11px;
        -webkit-print-color-adjust:exact;
    }

    tr td {
        padding: 2px 4px 2px 4px;
    }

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
@php
    $indo = !empty($res['monochrome']) ? true : (isset($res['indo']) ? $res['indo'] : true);
    $tr = null;
    if (!$indo) {
        $tr = new GoogleTranslate();
        $tr->setSource();
    }
@endphp

<body>
    @yield('page-style')
    <div align="center">
        @if ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
            {{-- <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:25px"> --}}
            <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:25px"
                    width="{{ $pageWidth }}">
            @else
                <table cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" border="0" style="padding:25px"
                    width="{{ $pageWidth }}">
        @endif
        <tbody>
            <tr>
                <td>
                    <table width="100%" cellspacing="0" cellpadding="0" border="0">
                        <tbody>
                            <tr>
                                <td rowspan="5">
                                    <p class="text-right">
                                        @if (!empty($res['monochrome']))
                                            <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs-report-bw.png')) }}" width="80px" border="0" alt="Logo RSUD Malangbong">
                                        @elseif ((isset($res['pdf']) && $res['pdf']) || (isset($res['storage']) && $res['storage']))
                                            <img src="{{ \App\Services\ReportImageDataUri::fromPath(public_path('img/logo-rs.png')) }}" width="80px" border="0" alt="Logo RSUD Malangbong">
                                        @else
                                            {{-- @if (stripos(\Request::url(), 'localhost') !== false || stripos(\Request::url(), '127.0.0.1') !== false) --}}
                                            <img src="{{ asset('img/logo-rs.png') }}" width="80px" border="0">
                                            {{-- @else
                                                <img src="{{ asset('service/img/logo-rs.png') }}" width="80px" border="0">
                                            @endif --}}
                                        @endif
                                    </p>
                                </td>
                                <td class="text-center" style="text-align: center">
                                    <span style="font-size: 16pt;font-weight: 600;letter-spacing: 0px;color:#000000">
                                        {!! strtoupper($profile->namapemerintahan) !!}
    
                                    </span>
                                </td>
                                <td rowspan="5">
                                    <div style="width: 80px;"></div>
                                </td>
                            </tr>
                            <tr>
                                <td class="text-center" style="text-align: center">
                                    <span style="font-size: 12pt;color:#000000">
                                        {!! $profile->alamatlengkap !!}
    
                                        {{ $profile->fixedphone }}
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td class="text-center" style="text-align: center">
                                    <span style="font-size: 12pt; color:#000000">
                                        Email : <a href="#"> {!! $profile->alamatemail !!} </a>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <hr class="baris1">
                    <hr class="baris2">
                </td>
                {{-- <td>
                </td> --}}
            </tr>
            @yield('content')

        </tbody>
        </table>
    </div>
</body>
@stack('scripts')
</html>
