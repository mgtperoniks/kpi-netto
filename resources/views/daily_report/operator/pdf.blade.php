<!DOCTYPE html>
<html>

<head>
    <title>Laporan Harian Operator</title>
    <style>
        body {
            font-family: sans-serif;
            font-size: 10pt;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
        }

        .header h2 {
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        th,
        td {
            border: 1px solid #333;
            padding: 5px;
            vertical-align: top;
            word-wrap: break-word;
        }

        th {
            background-color: #f0f0f0;
            text-align: center;
            font-weight: bold;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .kpi-good {
            color: green;
            font-weight: bold;
        }

        .kpi-bad {
            color: red;
            font-weight: bold;
        }

        .kpi-mid {
            color: orange;
            font-weight: bold;
        }

        /* Column Widths */
        .col-shift {
            width: 25px;
            text-align: center;
        }

        .col-op {
            width: 15%;
        }

        .col-mc {
            width: 8%;
            text-align: center;
        }

        .col-item {
            width: 33%;
        }

        .col-time {
            width: 12%;
            text-align: center;
        }

        .col-num {
            width: 7%;
            text-align: right;
        }

        .col-kpi {
            width: 10%;
            text-align: center;
        }

        .signatures {
            margin-top: 40px;
            width: 100%;
            border: none;
        }

        .signatures td {
            border: none;
            text-align: center;
            vertical-align: top;
            padding-top: 60px;
        }

        .pdf-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            font-size: 7pt;
            color: #888;
            border-top: 1px solid #ccc;
            padding-top: 3px;
            text-align: center;
        }
    </style>
</head>

<body>

    <div class="header">
        <h2>Laporan Harian Operator</h2>
        <p>{{ \Carbon\Carbon::parse($date)->locale('id')->isoFormat('dddd, D MMMM Y') }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th class="col-shift">SF</th>
                <th class="col-op">Operator</th>
                <th class="col-mc">Mesin</th>
                <th class="col-item">Pekerjaan</th>
                <th class="col-time">Jam Kerja</th>
                <th class="col-num">Target</th>
                <th class="col-num">Aktual</th>
                <th class="col-kpi">KPI</th>
            </tr>
        </thead>
        <tbody>
            @php
                $opTotals = [];
                foreach ($rows as $r) {
                    $op = $r->operator_code;
                    if (!isset($opTotals[$op])) {
                        $opTotals[$op] = ['actual' => 0, 'target' => 0];
                    }
                    $opTotals[$op]['actual'] += $r->actual_qty;
                    $opTotals[$op]['target'] += $r->target_qty;
                }
            @endphp
            @foreach($rows as $row)
                <tr>
                    <td class="text-center">{{ $row->shift ?? '-' }}</td>
                    <td>
                        <strong>{{ $row->operator->name ?? $row->operator_code }}</strong><br>
                        <small>{{ $row->operator_code }}</small>
                    </td>
                    <td class="col-mc">{{ $row->machine_code ?? ($row->work_session_id ? 'SESSION' : ($row->production_claim_id ? 'KITIR' : '-')) }}</td>
                    <td>
                        <strong>{{ $row->item->name ?? $row->item_code }}</strong>
                        @if($row->production_claim_id)
                            <small>[Claim]</small>
                        @elseif($row->work_session_id)
                            <small>[Session #{{ $row->work_session_id }}]</small>
                        @endif
                        @if($row->work_session_id && isset($sessionSummaries[$row->work_session_id]) && $sessionSummaries[$row->work_session_id]['first_log_id'] === $row->id)
                            @foreach($sessionSummaries[$row->work_session_id]['claims'] as $sc)
                                <br><small>{{ $sc->traveler_number }}: {{ $sc->actual_ok_qty }} OK @if($sc->reject_qty > 0)(Reject: {{ $sc->reject_qty }})@endif</small>
                            @endforeach
                        @endif
                        @if($row->productionClaim && $row->productionClaim->item_name)
                            <br>{{ $row->productionClaim->item_name }}
                        @endif
                        @if($row->heat_number)
                            <br><small>Heat: {{ $row->heat_number }}</small>
                        @endif
                        @if($row->traveler_number)
                            <br><small style="color:#64748b">Traveler: {{ $row->traveler_number }}</small>
                        @endif
                        @if($row->remark)
                            <br><small style="color:red">{{ $row->remark }}</small>
                        @endif
                        @if($row->note)
                            <br><small style="color:blue">{{ $row->note }}</small>
                        @endif
                    </td>
                    <td class="col-time">
                        {{ number_format($row->work_hours, 2) }} Jam
                        <br><small>{{ \Carbon\Carbon::parse($row->time_start)->format('H:i') }} -
                            {{ \Carbon\Carbon::parse($row->time_end)->format('H:i') }}</small>
                    </td>
                    <td class="col-num">{{ $row->target_qty }}</td>
                    <td class="col-num">
                        @if($row->work_session_id && isset($sessionSummaries[$row->work_session_id]))
                            @php $ss = $sessionSummaries[$row->work_session_id]; @endphp
                            {{ $ss['first_log_id'] === $row->id ? $ss['total_ok_qty'] : '-' }}
                        @else
                            {{ $row->actual_qty }}
                        @endif
                    </td>
                    <td class="col-kpi">
                        @php
                            $rowAch = $row->achievement_percent;
                            $isSecondary = false;
                            if ($row->work_session_id && isset($sessionSummaries[$row->work_session_id])) {
                                $ss = $sessionSummaries[$row->work_session_id];
                                if ($ss['first_log_id'] === $row->id) {
                                    $rowAch = $ss['achievement_percent'];
                                } else {
                                    $isSecondary = true;
                                }
                            }
                            $class = 'kpi-bad';
                            if ($rowAch >= 100)
                                $class = 'kpi-good';
                            elseif ($rowAch >= 85)
                                $class = 'kpi-mid';

                            $opKey = strtoupper(trim((string) $row->operator_code));
                            if (isset($operatorDailyKpi[$opKey])) {
                                $opAvg = (float) $operatorDailyKpi[$opKey]['kpi_percent'];
                            } else {
                                $opTotal = $opTotals[$row->operator_code];
                                $opAvg = $opTotal['target'] > 0 ? round(($opTotal['actual'] / $opTotal['target']) * 100, 2) : 0;
                            }
                            $avgClass = 'kpi-bad';
                            if ($opAvg >= 100)
                                $avgClass = 'kpi-good';
                            elseif ($opAvg >= 85)
                                $avgClass = 'kpi-mid';
                        @endphp
                        @if($isSecondary)
                            <span style="color:#888">-</span>
                        @else
                            <span class="{{ $class }}">{{ $rowAch }}%</span>
                        @endif
                        <div style="margin-top: 4px; border-top: 1px dotted #ccc; padding-top: 4px;">
                            <span style="font-size: 7.5pt; color: #888;">Rata2 Harian</span><br>
                            <span class="{{ $avgClass }}"
                                style="font-size: 8.5pt;">{{ number_format($opAvg, 2, '.', '') }}%</span>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- ============================================ --}}
    {{-- SUMMARY SECTION (RINGKASAN) --}}
    {{-- ============================================ --}}
    <div style="margin-top: 25px; page-break-inside: avoid;">

        {{-- Shift Summaries --}}
        <div style="border-top: 1px solid #999; padding-top: 12px; margin-bottom: 10px;">
            <h3 style="font-size: 10pt; font-weight: bold; margin: 0 0 8px 0; color: #333;">Ringkasan Per Shift</h3>

            @foreach([1, 2, 3] as $shiftNum)
                @if(isset($shiftSummary[$shiftNum]) && $shiftSummary[$shiftNum]['count'] > 0)
                    <div style="padding: 3px 0; font-size: 9pt; line-height: 1.4;">
                        <strong>Shift {{ $shiftNum }}:</strong>
                        {{ number_format($shiftSummary[$shiftNum]['actual']) }} pcs /
                        {{ number_format($shiftSummary[$shiftNum]['target']) }} pcs target
                        @php
                            $pct = $shiftSummary[$shiftNum]['percentage'];
                            $color = $pct >= 100 ? 'green' : ($pct >= 85 ? 'orange' : 'red');
                        @endphp
                        <span style="color: {{ $color }}; font-weight: bold;">
                            ({{ $pct }}%)
                        </span>
                    </div>
                @endif
            @endforeach
        </div>

        {{-- Daily Total --}}
        <div style="border-top: 2px solid #666; padding: 10px 0 8px 0; margin-bottom: 8px;">
            @php
                $dailyPct = $dailyTotal['percentage'];
                $dailyColor = $dailyPct >= 100 ? 'green' : ($dailyPct >= 85 ? 'orange' : 'red');
            @endphp
            <div style="font-size: 10pt; font-weight: bold; color: #000;">
                <strong>Total Harian:</strong>
                {{ number_format($dailyTotal['actual']) }} pcs /
                {{ number_format($dailyTotal['target']) }} pcs target
                <span style="color: {{ $dailyColor }};">
                    ({{ $dailyPct }}%)
                </span>
            </div>
        </div>

        {{-- Remark Breakdown --}}
        <div style="border-top: 2px solid #666; padding-top: 10px; margin-bottom: 10px;">
            <h3 style="font-size: 10pt; font-weight: bold; margin: 0 0 6px 0; color: #333;">Detail Keterangan</h3>
            <table style="width: 100%; font-size: 9pt; border-collapse: collapse;">
                @foreach($remarkBreakdown as $remark)
                    <tr>
                        <td style="padding: 2px 0; width: 60%;">{{ $remark['label'] }}</td>
                        <td style="text-align: right; font-weight: bold; width: 25%;">{{ number_format($remark['qty']) }}
                            pcs</td>
                        <td style="text-align: right; color: #666; padding-left: 8px; width: 15%;">({{ $remark['count'] }}x)
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    </div>

    {{-- Signatures Section --}}
    <table class="signatures">
        <tr>
            <td width="33%">
                Dibuat Oleh,<br><br><br>
                ( ....................... )<br>Admin
            </td>
            <td width="33%">
                Diperiksa Oleh,<br><br><br>
                ( ....................... )<br>SPV Shift
            </td>
            <td width="33%">
                Diketahui Oleh,<br><br><br>
                ( ....................... )<br>Manager
            </td>
        </tr>
    </table>

    <div class="pdf-footer">
        IP: {{ request()->ip() }} &nbsp;|&nbsp;
        User: {{ auth()->user()->name ?? 'Guest' }} &nbsp;|&nbsp;
        Digenerate: {{ \Carbon\Carbon::now('Asia/Jakarta')->format('d/m/Y H:i:s') }}
    </div>

</body>

</html>