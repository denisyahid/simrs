<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Semua Laporan Operasi</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 32px 16px;
            background: #f3f5f8;
            color: #1f2937;
            font-family: Arial, Helvetica, sans-serif;
        }
        .report-card {
            width: 100%;
            max-width: 680px;
            margin: 0 auto;
            padding: 28px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .08);
        }
        h1 {
            margin: 0 0 8px;
            font-size: 24px;
            line-height: 1.3;
        }
        .description {
            margin: 0 0 24px;
            color: #5b6472;
            font-size: 14px;
            line-height: 1.6;
        }
        .date-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        label {
            display: block;
            margin-bottom: 7px;
            font-size: 14px;
            font-weight: 600;
        }
        input[type="date"] {
            width: 100%;
            min-height: 42px;
            padding: 9px 11px;
            border: 1px solid #cbd2dc;
            border-radius: 6px;
            background: #fff;
            color: #1f2937;
            font: inherit;
        }
        input[type="date"]:focus {
            border-color: #3273dc;
            outline: 2px solid rgba(50, 115, 220, .18);
        }
        .actions { margin-top: 22px; }
        button {
            min-height: 42px;
            padding: 10px 18px;
            border: 0;
            border-radius: 6px;
            background: #3273dc;
            color: #fff;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
        }
        button:hover { background: #2366cf; }
        .hint {
            margin: 14px 0 0;
            color: #6b7280;
            font-size: 12px;
            line-height: 1.5;
        }
        @media (max-width: 560px) {
            body { padding: 16px 10px; }
            .report-card { padding: 20px 16px; }
            h1 { font-size: 21px; }
            .date-fields { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <main class="report-card">
        <h1>Cetak Semua Laporan Operasi</h1>
        <p class="description">
            Pilih periode tanggal operasi. Semua laporan operasi EMR yang tersimpan pada periode tersebut
            akan digabungkan menjadi satu PDF, satu lembar untuk setiap laporan pasien.
        </p>

        <form action="{{ url('/service/emr/cetak-laporan-operasi-periode') }}" method="GET" target="_blank">
            @if (!empty($token))
                <input type="hidden" name="token" value="{{ $token }}">
            @endif

            <div class="date-fields">
                <div>
                    <label for="tglAwal">Tanggal operasi dari</label>
                    <input id="tglAwal" name="tglAwal" type="date" value="{{ $tglAwal }}" required>
                </div>
                <div>
                    <label for="tglAkhir">Sampai tanggal</label>
                    <input id="tglAkhir" name="tglAkhir" type="date" value="{{ $tglAkhir }}" required>
                </div>
            </div>

            <div class="actions">
                <button type="submit">Cetak PDF</button>
            </div>
            <p class="hint">Hasil cetak akan dibuka di tab baru. Tanggal awal dan akhir dihitung inklusif.</p>
        </form>
    </main>
</body>
</html>
