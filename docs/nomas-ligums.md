# Transportlīdzekļa nomas līgums

EasyRent sagatavo **neparakstītu demonstrācijas projektu**. Pirms komerciālas lietošanas juristam jāpārbauda teksts, tulkojumi un rezervācijas process. Maksājuma statuss nav paraksta statuss.

## Lietošana

1. Mapē `backend` izpilda `composer install`, pārbauda `php artisan migrate:status` un piemēro migrācijas ar `php artisan migrate`. Esošai videi saglabā tās `APP_KEY`. Atslēgas maiņas gadījumā nepieciešama piekļuve arī ar iepriekšējām atslēgām šifrētajiem ierakstiem.
2. Mapē `frontend` palaiž `npm run dev` vai izveido būvējumu ar `npm run build`.
3. Klients pēc jaunas rezervācijas izveides apmaksas logā izvēlas **Dokumenti → Skatīt**. Projektu var lasīt arī pirms maksājuma. Apmaksas termiņš turpina ritēt. Valodas izvēle priekšskatījumā nosaka arī PDF valodu. LV ir pamatteksts, RU un EN ir saskaņojami tulkojumi. Profila dati un Iznomātāja piezīme netiek tulkoti.
4. Abas puses pēc apmaksas atver **Profils → Rezervācijas → Aktīvās** vai **Vēsture** un rezervācijas kartītē izvēlas **Dokumenti → Lejupielādēt PDF**. Administrators atver rezervācijas detaļas sadaļā `/admin/bookings`.
5. Sniedzējs transportlīdzekļa izveides un rediģēšanas formā var norādīt izdevumu limitus par kavējuma stundu, degvielas litru vai uzlādes kWh. Tukšs lauks nenosaka tarifu. Limiti ir redzami cenas aprēķinā, un to izmaiņas prasa atkārtotu cenas apstiprināšanu. Tie nemaina maksājumu vai drošības naudas summu.

Saņemšanai un atdošanai izmanto vienu profila publisko nomas punktu bez dzīvokļa numura. To neuzdod par juridisko adresi. Sistēmā nav atsevišķa pārbaudīta uzņēmuma nosaukuma, pārstāvības datu vai drošas norādes par darījuma privāto mērķi. Projektā izmanto profila vārdu, uzvārdu vai tajos ievadīto nosaukumu, reģistrācijas numuru, e-pastu un tālruni, ja tie pieejami. Piemērojamo patērētāja statusu nevar noteikt tikai pēc konta lomas. Pirms parakstīšanas ir jāprecizē trūkstošie rekvizīti un konkrētās apdrošināšanas noteikumi.

## Dati un API

- Rezervācijas izveides transakcija saglabā vienu `nomas_ligums` ierakstu. Tā primārā atslēga ir `rezervacija_id`. Cenas piedāvājums pats par sevi projektu neveido.
- Šifrētais JSON satur rezervācijas faktus, cenu aprēķinu, sākotnējo pušu identifikatorus, versiju un visus trīs tekstus. Pēc profila vai sludinājuma izmaiņām tos nepārrēķina. Rezervāciju sarakstā nodod tikai metadatus. Vēsturiskām rezervācijām bez projekta `ligums` ir `null`.
- Autentificēts `GET /api/rezervacijas/{id}/ligums/{lv|ru|en}` atgriež tekstu, rezervācijas stāvokli un visa saglabātā JSON SHA-256. Klients redz arī savu atcelto vai beigušos projektu. Sniedzējs dokumentu saņem tikai pēc apmaksas. Administratīvai piekļuvei izmanto esošo verificēta administratora lomu.
- Pievienojot `/pdf`, pirmais pieprasījums no saglabātā teksta ģenerē A4 PDF un šifrēti saglabā to `nomas_liguma_pdf`. Unikāla atslēga rezervācijai un valodai novērš dublikātus. Galvene `X-Content-SHA256` attiecas uz atšifrētajiem PDF baitiem. Serveris pārbauda integritāti pirms atbildes. Bojātam ierakstam atgriež 409, trūkstošam vai svešam dokumentam 404. PDF un tekstu nedrīkst kešot publiski.
- Atsevišķā versijā pievieno jaunu teksta veidotāju un resursus blakus `backend/resources/contracts/v1`. Reģistrē atbilstošo PDF skatu `AgreementPdf`, saglabājot veco atveidotāju. Maina tikai jauno līgumu izdošanu `RentalAgreement::issue`. Esošie teksti paliek datubāzē. Jauniem aktiem vai parakstiem paredz atsevišķus ierakstus ar saiti uz līgumu un tā kontrolsummu. Saskarnē pieejama `additional-documents` vieta.
- Konta dzēšana pašlaik nepārraksta līguma arhīvu. Pirms komerciālas lietošanas jānosaka glabāšanas un dzēšanas termiņi, arī neapmaksātām rezervācijām, un jāprecizē datu pārziņu pienākumi. Neiekļauj identitātes verifikācijas materiālus, kartes vai bankas konta datus.

## Juridiskās pārbaudes avoti

- [Civillikuma ceturtā daļa](https://likumi.lv/ta/id/90220), īpaši 2112., 2130.–2136., 2144., 2150.–2153. un 2165. pants. Jāpārbauda kvalifikācija, lietas nodošana, atdošana, nolietojums, zaudējumi un priekšlaicīga izbeigšana.
- [Patērētāju tiesību aizsardzības likums](https://likumi.lv/ta/id/23309), īpaši 1., 5., 6. un 26.¹ pants. Pārbauda patērētāja statusu, noteikumu taisnīgumu, sūdzības un ārpustiesas risinājumus.
- [MK noteikumi Nr. 255 par distances līgumu](https://likumi.lv/ta/id/266462), īpaši 5., 17. un 22.12. punkts. Atsevišķi pārbauda informācijas sniegšanu pirms saistību uzņemšanās, apstiprinājumu pastāvīgā informācijas nesējā un izņēmumu konkrēta perioda transportlīdzekļa īrei.
- [PTAC par transportlīdzekļu nomu](https://www.ptac.gov.lv/lv/transportlidzekla-noma) un [PTAC par līgumiem un drošības naudas atgūšanu](https://www.ptac.gov.lv/lv/biezak-uzdotie-jautajumi-par-ligumiem). Puses dokumentē stāvokli pirms un pēc nomas un pamato prasījumus.
- [Elektronisko dokumentu likuma 3. pants](https://likumi.lv/ta/id/68521) un [Vispārīgās datu aizsardzības regulas 5., 6. un 13. pants](https://eur-lex.europa.eu/legal-content/LV/TXT/?uri=CELEX:32016R0679). Kontrolsumma pārbauda integritāti. Elektroniskā parakstīšana šajā versijā nav ieviesta.

## Regresijas pārbaudes

Backend pusē palaiž `php artisan test --filter=NomasLigumsTest`. Frontend pusē palaiž `node --test "tests/*.test.mjs"`. Pārlūka pārbaudei palaiž Vite un citā PowerShell logā mapē `frontend` izpilda šīs komandas.

```powershell
$env:CATALOG_CONTRACTS = '1'
npm run test:catalog:browser
```

Pārlūka tests izmanto testa API. PDF baitus, šifrēšanu un piekļuves tiesības pārbauda Laravel testi.
