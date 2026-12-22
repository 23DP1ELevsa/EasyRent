<!doctype html>
<html lang="{{ $locale }}">
<head>
<meta charset="UTF-8">
<title>{{ $title }} · {{ $number }}</title>
<style>
    @page { margin: 74pt 46pt 64pt; }
    body { margin: 0; color: #233750; font: 10pt/1.36 "DejaVu Sans", sans-serif; }
    header, footer { position: fixed; left: 0; right: 0; font-size: 8pt; color: #4a6074; }
    header { top: -50pt; border-bottom: 1pt solid #cad7e1; padding-bottom: 9pt; }
    footer { bottom: -34pt; border-top: 1pt solid #cad7e1; padding-top: 8pt; }
    .brand { font-size: 14pt; font-weight: bold; color: #132d46; border-bottom: 2pt solid #0a8279; }
    .brand span { color: #08736d; }
    .status { float: right; padding-top: 5pt; color: #80500f; font-weight: bold; }
    h1 { font-size: 18pt; margin: 0 0 4pt; letter-spacing: -.5pt; }
    .reference { color: #445e74; font-size: 9pt; }
    .warning { background: #fcf4e3; color: #68460f; padding: 7pt 10pt; font-size: 9pt; margin-top: 10pt; }
    h2 { font-size: 11pt; color: #046960; margin: 12pt 0 4pt; page-break-after: avoid; }
    section, table { page-break-inside: avoid; }
    p { margin: 4pt 0 0; }
    table { border-collapse: collapse; width: 100%; table-layout: fixed; font-size: 9pt; }
    td { padding: 3pt 8pt; vertical-align: top; overflow-wrap: anywhere; word-wrap: break-word; }
    .parties td { background: #f0f5f8; padding: 8pt; border-right: 3pt solid white; }
    .role { color: #046960; font-weight: bold; margin-bottom: 2pt; }
    .fields td { padding: 2pt 0; }
    .key { width: 39%; color: #476074; }
    .money td { padding: 4pt 8pt; border-bottom: .6pt solid #cfdae2; }
    .amount { width: 27%; text-align: right; }
    .money tr:last-child td { background: #e2f2ef; font-weight: bold; color: #064f4e; }
    .note { border-left: 2pt solid #9bb9bb; padding-left: 10pt; font-size: 9pt; word-wrap: break-word; }
    .sign { border-top: 1pt solid #78909f; padding-top: 5pt; margin: 36pt 12pt 0 0; }
    @isset($photos)
    section, .fields { page-break-inside: auto; }
    p { word-wrap: break-word; white-space: pre-line; }
    .photo { page-break-inside: avoid; margin: 14pt 0; padding-top: 6pt; border-top: 1pt solid #cad7e1; }
    .photo img { max-width: 490pt; max-height: 360pt; }
    .photo .reference { font-size: 8pt; }
    @endisset
</style>
</head>
<body>
<header>
    <div class="status">{{ $status }}</div>
    <span class="brand">EASY<span>RENT</span></span>
</header>
<footer>{{ $number }} &nbsp; / &nbsp; {{ strtoupper($locale) }} &nbsp; · &nbsp; {{ $status }}</footer>
<h1>{{ $title }}</h1>
<div class="reference"><b>{{ $number }}</b> &nbsp; · &nbsp; {{ $reference }}</div>
<div class="warning">{{ $warning }}</div>
@foreach($sections as $section)
    <section>
        <h2>{{ $section['title'] }}</h2>
        @isset($section['parties'])
            <table class="parties"><tr>
                @foreach($section['parties'] as [$role, $name, $details])
                    <td>
                        <div class="role">{{ $role }}</div>
                        <b>{{ $name }}</b>
                        @foreach($details as [$label, $value])
                            <div>{{ $label }} · {{ $value }}</div>
                        @endforeach
                    </td>
                @endforeach
            </tr></table>
        @endisset
        @isset($section['fields'])
            <table class="fields">
                @foreach($section['fields'] as [$label, $value])
                    <tr><td class="key">{{ $label }}</td><td><b>{{ $value }}</b></td></tr>
                @endforeach
            </table>
        @endisset
        @isset($section['comparison'])
            <table class="fields">
                <thead><tr><td class="role">Pozīcija</td><td class="role">Pirms nomas</td><td class="role">Atdodot</td></tr></thead>
                @foreach($section['comparison'] as [$label, $start, $end])
                    <tr style="border-top: .5pt solid #cad7e1">
                        <td class="key">{{ $label }}</td><td style="padding-right: 6pt">{{ $start }}</td><td>{{ $end }}</td>
                    </tr>
                @endforeach
            </table>
        @endisset
        @isset($section['rows'])
            <table class="money">
                @foreach($section['rows'] as [$label, $value])
                    <tr><td>{{ $label }}</td><td class="amount">{{ $value }}</td></tr>
                @endforeach
            </table>
        @endisset
        @foreach($section['paragraphs'] as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
        @isset($section['signatures'])
            <table><tr>
                @foreach($section['signatures'] as $role)
                    <td><div class="sign">{{ $role }}</div></td>
                @endforeach
            </tr></table>
        @endisset
    </section>
    @isset($section['note'])
        <p class="note"><b>{{ $section['note'][0] }}</b><br>{{ $section['note'][1] }}</p>
    @endisset
@endforeach
@foreach($photos ?? [] as $photo)
    <div class="photo">
        <h2>{{ $photo['title'] }}</h2>
        <div style="text-align: center"><img src="{{ $photo['src'] }}"></div>
        <p>{{ $photo['caption'] }}</p>
        <p class="reference">SHA-256 · {{ $photo['hash'] }}</p>
    </div>
@endforeach
@isset($signatures)
    @include('contracts.signing-appendix')
@endisset
</body>
</html>
