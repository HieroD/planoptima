@php
    use Illuminate\Support\Carbon;

    $facilityName = config('planoptima.facility_name');
    $managerName = config('planoptima.manager_fallback');
    $printDate = Carbon::now()->locale('id')->translatedFormat('d F Y');

    $planLabel = $plan['name'] ?? null;

    $fmtInt = fn ($value) => is_numeric($value) ? number_format((float) $value, 0, ',', '.') : '—';
    $fmtSignedInt = fn ($value) => is_numeric($value)
        ? ((float) $value >= 0 ? number_format((float) $value, 0, ',', '.') : '-'.number_format(abs((float) $value), 0, ',', '.'))
        : '—';
    $fmtDecimal = fn ($value) => is_numeric($value) ? number_format((float) $value, 1, ',', '.') : '—';
    $fmtCost = fn ($value) => is_numeric($value) ? 'Rp'.number_format((float) $value * 1000, 0, ',', '.') : '—';

    $rows = [
        'Skenario' => $planLabel ?: '—',
        'Target' => $fmtInt($plan['target_yield'] ?? null).' unit',
        'Estimasi output' => $fmtInt($plan['result_yield'] ?? null).' unit',
        'Selisih (gap)' => $fmtSignedInt($plan['gap'] ?? null).' unit',
        'Durasi shift' => is_numeric($plan['toper'] ?? null) ? $fmtDecimal($plan['toper']).' jam' : '—',
        'Total biaya' => $fmtCost($plan['cost'] ?? null),
        'Total pekerja' => $fmtInt($plan['Lact'] ?? null),
        'Total mesin' => $fmtInt($plan['Mact'] ?? null),
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Perintah Kerja - {{ $facilityName }}</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #1a1a1a; margin: 0; }
        .letterhead { border-bottom: 2px solid #1a1a1a; padding-bottom: 10px; margin-bottom: 18px; text-align: center; }
        .letterhead h1 { font-size: 18px; margin: 0 0 4px 0; text-transform: uppercase; }
        .letterhead p { margin: 0; font-size: 12px; }
        .meta { margin: 0 0 14px 0; font-size: 11px; color: #444; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 16px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; font-size: 12px; }
        th { background: #eee; width: 35%; }
        thead th { width: auto; }
        td.num, th.num { text-align: right; }
        .signature { margin-top: 36px; }
        .signature .place-date { margin: 0 0 64px 0; }
        .signature .name { margin: 0; font-weight: bold; text-decoration: underline; }
        .signature .role { margin: 2px 0 0 0; font-size: 11px; }
    </style>
</head>
<body>
    <div class="letterhead">
        <h1>Surat Perintah Kerja (SPK)</h1>
        <p>{{ $facilityName }}</p>
    </div>

    <p class="meta">Tanggal cetak: {{ $printDate }}</p>

    <table>
        <tbody>
            @foreach ($rows as $label => $value)
                <tr>
                    <th>{{ $label }}</th>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        <thead>
            <tr>
                <th>Stasiun</th>
                <th class="num">Pekerja</th>
                <th class="num">Mesin</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($staffingChartPayload['labels'] ?? [] as $index => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td class="num">{{ $fmtInt($staffingChartPayload['xl'][$index] ?? null) }}</td>
                    <td class="num">{{ $fmtInt($staffingChartPayload['xm'][$index] ?? null) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="signature">
        <p class="place-date">{{ $facilityName }}, {{ $printDate }}</p>
        <p class="name">{{ $managerName }}</p>
        <p class="role">Manager Produksi</p>
    </div>
</body>
</html>
