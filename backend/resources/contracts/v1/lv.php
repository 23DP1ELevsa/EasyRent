<?php

return [
    'title' => 'Transportlīdzekļa nomas līgums',
    'status' => 'DEMO  /  NAV PARAKSTĪTS',
    'warning' => 'Projekts juridiskai pārbaudei pirms komerciālas lietošanas. Maksājums nav šā dokumenta paraksts.',
    'booking' => 'Rezervācija',
    'owner' => 'Iznomātājs',
    'client' => 'Nomnieks',
    'registration' => 'Reģistrācijas Nr.',
    'email' => 'E-pasts',
    'phone' => 'Tālrunis',
    'missing' => 'Nav norādīts',
    'vehicle' => 'Marka un modelis',
    'type' => 'Veids',
    'plate' => 'Valsts reģistrācijas Nr.',
    'licence' => 'Vadītāja kategorija',
    'start' => 'Saņemšana',
    'end' => 'Atdošana',
    'place' => 'Saņemšanas un atdošanas vieta',
    'hour' => 'st.',
    'day' => 'd.',
    'subtotal' => 'Pamatmaksa',
    'discount' => 'Ilguma atlaide',
    'rent' => 'Nomas maksa pēc atlaides',
    'deposit' => 'Atmaksājamā drošības nauda',
    'total' => 'Kopā maksāšanai',
    'expires' => 'Rezervācijas apmaksas termiņš',
    'none' => 'Drošības nauda par šo rezervāciju nav jāmaksā.',
    'terms' => 'Iznomātāja piezīme oriģinālvalodā. Tā nevar paplašināt ieturējuma pamatu vai ierobežot likumā noteiktās tiesības.',
    'late' => 'Kavējuma izmaksu limits par stundu',
    'fuel' => 'Degvielas cenas limits par litru',
    'charge' => 'Uzlādes cenas limits par kWh',
    'sections' => [
        1 => [
            'Līguma puses',
            'Puses norādītas pēc rezervācijas datiem. Pirms parakstīšanas tās pārbauda rekvizītus un pārstāvības tiesības, precizē trūkstošos datus un saziņas adreses.',
        ],
        2 => [
            'Līguma priekšmets',
            'Iznomātājs par maksu nodod Nomniekam norādīto transportlīdzekli ar saskaņotajiem piederumiem lietošanai uz noteiktu laiku.',
        ],
        3 => [
            'Nomas periods',
            'Laiks norādīts pēc Rīgas laika. Citu atdošanas vietu vai pagarinājumu un tā cenu puses iepriekš saskaņo rakstveidā. Tarifa noapaļošana nepagarina lietošanas tiesības.',
        ],
        4 => [
            'Nomas maksa un norēķinu kārtība',
            'Rezervācijas summu maksā vienā maksājumā EasyRent norēķinu vidē. Testa maksājums ir simulācija. Papildu prasījumu pamatu, aprēķinu un pierādījumus iesniedz atsevišķi. Automātiska ieturēšana vai papildu maksas iekasēšana nav paredzēta.',
        ],
        5 => [
            'Drošības nauda',
            'Pēc atdošanas Iznomātājs bez nepamatotas kavēšanās pārbauda stāvokli un sāk pilnu atmaksu uz sākotnējo maksāšanas līdzekli vai iesniedz pamatotu ieturējuma pieprasījumu ar summu, aprēķinu un attēliem.',
            'Nomnieks var piekrist vai iebilst un iesniegt savus pierādījumus. Klusēšana nav piekrišana. Strīdu platformā izskata administrators. Pēc piekrišanas vai lēmuma atmaksā atlikumu. Nepamatoti ieturēto nekavējoties atmaksā. Puses saglabā tiesības vērsties tiesā.',
        ],
        6 => [
            'Transportlīdzekļa nodošanas kārtība',
            'Saņemot puses kopīgi pārbauda drošumu un fiksē laiku, redzamos defektus, nobraukumu, degvielas vai uzlādes līmeni, atslēgas, dokumentus un aprīkojumu, ciktāl tie attiecināmi. Katra puse saņem pierakstu un var pievienot datētus foto un iebildumus.',
        ],
        7 => [
            'Iznomātāja tiesības un pienākumi',
            'Iznomātājs nodrošina tiesības iznomāt, savlaicīgi piegādā drošu, sludinājumam atbilstošu transportlīdzekli un nepieciešamos dokumentus. Pirms nodošanas tas izskaidro lietošanas ierobežojumus, esošo apdrošināšanu, izņēmumus un pašrisku, ja tāds ir.',
            'Iznomātājs var pārbaudīt vadīšanas tiesības un atteikt nedrošu nodošanu, norādot konkrētu pamatu. Ja transportlīdzeklis nav pieejams, tas nekavējoties informē Nomnieku un piemēro 15. sadaļu.',
        ],
        8 => [
            'Nomnieka tiesības un pienākumi',
            'Nomnieks saudzīgi lieto un aizsargā transportlīdzekli, laikus maksā un ziņo par trūkumiem. Nedrošu vai būtiski neatbilstošu transportlīdzekli var nepieņemt. Nomnieks var prasīt trūkumu novēršanu un izmantot citus likumā paredzētos tiesību aizsardzības līdzekļus.',
        ],
        9 => [
            'Transportlīdzekļa lietošanas noteikumi',
            'Vadīt drīkst Nomnieks vai iepriekš rakstveidā saskaņots vadītājs ar vajadzīgajām tiesībām. Jāievēro satiksmes noteikumi, ražotāja prasības un paredzētais lietojums. Aizliegta vadīšana reibumā, neatļauta apakšnoma, pārslodze un nesaskaņotas sacensības.',
            'Arī neatļautas nodošanas vai citu pārkāpumu gadījumā zaudējumi un cēloņsakarība jāpamato saskaņā ar 12. sadaļu.',
        ],
        10 => [
            'Transportlīdzekļa atdošanas kārtība',
            'Nomnieks atdod transportlīdzekli ar visiem saņemtajiem piederumiem. Puses atkārto 6. sadaļas pārbaudi, salīdzina datus un fiksē domstarpības. Bezpersonisku atdošanu un atslēgu nodošanu saskaņo iepriekš.',
            'Atjauno sākotnējo degvielas vai uzlādes līmeni. Par pierādītu iztrūkumu atlīdzina tikai faktiski papildināto trūkstošo litru vai kWh skaitu, reizinātu ar čekā norādīto vienības cenu līdz norādītajam limitam, ja tāds ir. Uzcenojuma nav.',
        ],
        11 => [
            'Atbildība par kavējumu',
            'Par paredzamu kavējumu Nomnieks nekavējoties paziņo Iznomātājam. Kavējumu mēra no saskaņotā termiņa līdz faktiskajai atdošanai, izslēdzot Iznomātāja radītu aizkavēšanos un laiku, par kuru Nomnieks neatbild.',
            'Atlīdzināmi tikai pierādīti, nenovērsti ar kavējumu saistīti zaudējumi. Ja norādīts stundas limits, maksimālā summa ir limits reiz kavējuma minūtes, dalīts ar 60. Bez limita fiksētu tarifu nepiemēro. Par vienu periodu maksu nedubulto.',
        ],
        12 => [
            'Atbildība par bojājumiem un zaudējumiem',
            'Prasītājs pamato pārkāpumu, kaitējumu, cēloņsakarību un summu. Vērtē abu pušu pierādījumus, vainu un sākotnējo stāvokli. Nomnieka vainu neuzskata par pierādītu ar defekta atklāšanu vien. Par agrākiem defektiem un parastu nolietojumu Nomnieks neatbild.',
            'Pamatā ir nepieciešama remonta tāme vai rēķins, nepārsniedzot faktiskos zaudējumus. Pazudušām atslēgām, dokumentiem vai aprīkojumam ņem vērā pamatotas atjaunošanas vai līdzvērtīgas aizstāšanas izmaksas. Atņem nolietojumu, uzlabojumu vērtību un jau saņemto atlīdzību, arī no apdrošinātāja.',
        ],
        13 => [
            'Ceļu satiksmes pārkāpumi',
            'Par pārkāpumu atbild likumā noteiktā persona. Iznomātājs savlaicīgi pārsūta paziņojumu un ziņas par apstrīdēšanas termiņu. No atbildīgās personas var prasīt tikai tiesiski atgūstamu, faktiski samaksātu un neatlīdzinātu summu bez administrēšanas uzcenojuma.',
        ],
        14 => [
            'Rīcība negadījuma vai bojājuma gadījumā',
            'Avārijas, bojājuma vai zādzības gadījumā vispirms rūpējas par drošību. Nedrošu braucienu pārtrauc. Vajadzības gadījumā izsauc palīdzību pa tālruni 112, ievēro ziņošanas prasības un par zādzību nekavējoties ziņo policijai.',
            'Tiklīdz droši iespējams, informē Iznomātāju, fiksē apstākļus un ievēro piemērojamo apdrošināšanas kārtību. Remontu vai evakuāciju saskaņo, izņemot neatliekamus pasākumus kaitējuma novēršanai. Saglabā izdevumu dokumentus.',
        ],
        15 => [
            'Līguma atcelšana un izbeigšana',
            'Neapmaksātu rezervāciju Nomnieks var atcelt pirms termiņa. Bez savlaicīgas apmaksas rezervācijas turējums beidzas. Par atcelšanu pēc apmaksas vai priekšlaicīgu izbeigšanu puse nekavējoties rakstveidā informē otru. Puses fiksē pamatu, atdošanu un gala norēķinu.',
            'Ja Iznomātājs atceļ rezervāciju, nenodrošina transportu vai būtisku trūkumu nevar laikus novērst, aizstāšana iespējama ar Nomnieka piekrišanu. Citādi atmaksā maksu par nesniegto daļu un atdod drošības naudu atbilstoši 5. sadaļai. Saglabājas tiesības uz zaudējumu atlīdzību.',
            'Ja Nomnieks atsakās bez Iznomātāja pārkāpuma, norēķinā ņem vērā faktisko lietojumu un tiesiski pamatotus pierādītus zaudējumus, atskaitot ietaupījumus un ieņēmumus no atkārtotas iznomāšanas. Avanss automātiski nezūd.',
            'Distances līgumam par transportlīdzekļa īri konkrētā laikposmā MK noteikumu Nr. 255 22.12. apakšpunktā paredzētajā gadījumā 14 dienu atteikuma tiesības nepiemēro. Tas neskar citas patērētāja tiesības.',
        ],
        16 => [
            'Nepārvarama vara',
            'Puse par ārkārtēju, nenovēršamu šķērsli nekavējoties ziņo, pamato tā ietekmi un mazina sekas. Atbildības izņēmumu vērtē tikai skartajā apjomā. Ja izpilde vairs nav iespējama, puses vienojas par atdošanu un norēķinu par faktiski sniegto.',
        ],
        17 => [
            'Personas datu apstrāde',
            'Līguma izpildei, likumisko pienākumu izpildei un pamatotu prasījumu aizsardzībai izmanto tikai nepieciešamos datus. Tos nodod tikai tiesīgiem saņēmējiem un glabā mērķim vai likumam nepieciešamo laiku. Par piekļuvi, labošanu un citām tiesībām var sazināties ar attiecīgo pārzini.',
        ],
        18 => [
            'Strīdu risināšanas kārtība',
            'Puses vispirms cenšas vienoties. Pretenzijā norāda rezervāciju, apstākļus, prasījumu un pierādījumus. Patērētāja rakstveida iesniegumam pakalpojuma sniedzējs sniedz atbildi 15 darbdienās vai nekavējoties pamato likumā pieļaujamu pagarinājumu un norāda atbildes termiņu.',
            'Patērētājs var vērsties PTAC un kompetentā ārpustiesas strīdu risināšanas iestādē. Abām pusēm pieejama kompetentā tiesa.',
        ],
        19 => [
            'Noslēguma noteikumi',
            'Piemēro Latvijas tiesības, saglabājot piemērojamo imperatīvo normu aizsardzību. Ja profesionāls iznomātājs sniedz pakalpojumu fiziskai personai privātām vajadzībām, tās obligātās patērētāja tiesības ir spēkā neatkarīgi no šā teksta. Citos darījumos īpašais patērētāju režīms nav automātiski piemērojams.',
            'Pamatteksts ir latviešu valodā. Tulkojumus un grozījumus puses saskaņo rakstveidā. Projekta sagatavošana vai lejupielāde pati par sevi neapliecina pušu piekrišanu.',
        ],
        20 => [
            'Pušu paraksti',
            'Vieta parakstam, paraksta atšifrējumam un datumam pēc teksta pārbaudes.',
        ],
    ],
];
