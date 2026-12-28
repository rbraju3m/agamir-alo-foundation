{{-- Read by mPDF, which knows only simple CSS: tables for the layout, no flexbox or grid. --}}
<style>
    body { font-size: 10pt; color: #1c2620; }
    .head td { vertical-align: middle; }
    .name { font-size: 19pt; font-weight: bold; color: #17603a; }
    .contact { font-size: 9pt; color: #5c6b62; }
    .band { height: 1mm; background-color: #17603a; border-bottom: 0.7mm solid #fbbf24; margin: 3mm 0 5mm; }
    .title { font-size: 15pt; font-weight: bold; }
    .choices { font-size: 10pt; color: #5c6b62; margin-top: 1mm; }
    .figures { width: 100%; margin-top: 4mm; border-collapse: separate; border-spacing: 2mm 0; }
    .figures td { background-color: #eef7f1; border-left: 1mm solid #17603a; padding: 2.5mm 4mm; }
    .label { font-size: 9pt; color: #5c6b62; }
    .value { font-size: 15pt; font-weight: bold; color: #17603a; }
    .rows { width: 100%; margin-top: 5mm; border-collapse: collapse; font-size: {{ $isWide ? '8.5pt' : '9.5pt' }}; }
    .rows th { background-color: #17603a; color: #ffffff; font-weight: bold; padding: 2.2mm 1.8mm; }
    .rows td { padding: 1.7mm 1.8mm; border-bottom: 0.2mm solid #d5e3da; vertical-align: top; }
    .rows tr.even td { background-color: #f6faf7; }
    .rows tr.heading td { background-color: #dcece2; font-weight: bold; }
    .rows tr.total td { font-weight: bold; }
    .rows tr.last td { background-color: #dcece2; font-weight: bold; border-top: 0.5mm solid #17603a; border-bottom: 0.5mm solid #17603a; }
    .right { text-align: right; white-space: nowrap; }
    .left { text-align: left; }
    .owed { color: #c92a2a; font-weight: bold; }
    .note { font-size: 9pt; color: #5c6b62; margin-top: 4mm; }
    .empty { text-align: center; color: #5c6b62; margin-top: 20mm; }
</style>
<table class="head" width="100%">
    <tr>
        <td width="24mm"><img src="var:logo" style="height: 19mm;"></td>
        <td>
            <div class="name">{{ $name }}</div>
            @if ($contact !== [])
                <div class="contact">{{ implode(' · ', $contact) }}</div>
            @endif
        </td>
    </tr>
</table>
<div class="band"></div>
<div class="title">{{ $title }}</div>
@if ($choices !== [])
    <div class="choices">{{ implode('  ·  ', $choices) }}</div>
@endif
@if ($figures !== [])
    <table class="figures">
        <tr>
            @foreach ($figures as $figure)
                <td width="{{ round(100 / count($figures), 2) }}%">
                    <span class="label">{{ $figure['label'] }}</span><br><span class="value">{{ $figure['value'] }}</span>
                </td>
            @endforeach
        </tr>
    </table>
@endif
@if ($pages === [])
    <div class="empty">{{ __('There is nothing to report for this choice.') }}</div>
@endif
@foreach ($pages as $rows)
    @if (! $loop->first)
        <pagebreak />
    @endif
    <table class="rows">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="{{ $column['side'] }}" @if ($column['width']) width="{{ $column['width'] }}%" @endif>{{ $column['title'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr class="{{ $row['style'] ?: ($loop->even ? 'even' : '') }}">
                    @foreach ($row['cells'] as $cell)
                        <td class="{{ trim($cell['side'].' '.$cell['tone']) }}">{{ $cell['text'] }}</td>
                    @endforeach
                </tr>
            @endforeach
            @if ($total !== null && $loop->last)
                <tr class="last">
                    @foreach ($total as $cell)
                        <td class="{{ $cell['side'] }}">{{ $cell['text'] }}</td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>
@endforeach
@if ($more)
    <div class="note"><b>{{ $more }}</b></div>
@endif
@if ($note)
    <div class="note">{{ $note }}</div>
@endif
