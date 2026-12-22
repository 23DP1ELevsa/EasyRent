<div style="page-break-before: always">
    <h1>Pielikums · Testa paraksti</h1>
    <div class="reference">{{ $title }} · {{ $number }}<br>{{ $reference }}</div>
    <div class="warning">
        <b>Abas puses ir parakstījušas dokumentu testa režīmā.</b><br>
        Šī ir simulācija. Tā neveido elektronisko parakstu, kvalificētu sertifikātu vai uzticamu laika zīmogu.
        Norādīts EasyRent servera reģistrētais laiks Rīgas laika joslā.
    </div>
    @isset($actual)
        <h2>Transportlīdzeklis nodots · Noma uzsākta</h2>
        <p>Faktiskā nodošana un nomas sākums · <b>{{ $actual }}</b> (Europe/Riga)</p>
    @endisset
    <h2>Sākotnējais dokuments latviešu valodā</h2>
    <p>Oriģinālā PDF faila SHA-256</p>
    <p style="font-size: 9pt">{{ $sourceHash }}</p>
    @foreach($signatures as $signature)
        <h2>{{ $signature['role'] === 'nomnieks' ? 'Nomnieks' : 'Iznomātājs' }}</h2>
        <table class="money">
            <tr><td style="width: 30%">Vārds, uzvārds</td><td>{{ $signature['name'] }}</td></tr>
            <tr><td>Datums un laiks</td><td>{{ $signature['signed_at'] }}</td></tr>
            <tr><td>Metode</td><td>{{ $signature['method'] === 'smart_id' ? 'Smart-ID' : 'eID' }} (DEMO)</td></tr>
            <tr><td>Operācijas ID</td><td>{{ $signature['operation'] }}</td></tr>
            <tr><td>Statuss</td><td>Parakstīts testa režīmā</td></tr>
        </table>
    @endforeach
    <p class="note">Pielikums attiecas tikai uz norādīto dokumenta versiju un kontrolsummu. Tulkojumi paredzēti lasīšanai.</p>
</div>
