<?php

return [
    'terms-of-use' => [
        'lv' => ['Lietošanas noteikumi', <<<'TEXT'
## Platformas darbības joma

EasyRent ir kvalifikācijas projekts. Platformā var meklēt un publicēt transportlīdzekļu piedāvājumus, izveidot rezervācijas un pārvaldīt ar tām saistītos dokumentus. Maksājumu plūsma izmanto Stripe testa režīmu. Identitātes pārbaude un parakstīšana atbalstītajās demonstrācijas vidēs simulē attiecīgās darbības.

## Konti un publicētais saturs

Nomnieka un iznomātāja kontiem ir atšķirīgas funkcijas. Darbībām, kurām tas prasīts, jāapstiprina e-pasts un jāpabeidz profils. Sludinājumu, fotoattēlu un atsauksmju sadaļā jāapraksta prasības par informācijas precizitāti, tiesībām publicēt saturu un aizliegtu saturu.

## Ziņojumi, ierobežojumi un konta dzēšana

Lietotāji var ziņot par pārkāpumiem. Administrācija var ierobežot konta vai ziņu funkcijas un paslēpt transportlīdzekļu sludinājumus vai atsauksmes. Konta dzēšana ir pieejama profila drošības iestatījumos, ja to nebloķē nepabeigtas rezervācijas vai finanšu darbības.

## Jautājumi pārskatīšanai

Pirms publicēšanas jāapstiprina platformas uzturētāja identitāte un kontaktinformācija, lietošanas prasības, pušu atbildība un strīdu izskatīšanas kārtība.
TEXT],
        'ru' => ['Условия использования', <<<'TEXT'
## Назначение платформы

EasyRent — квалификационный проект. Платформа позволяет искать и публиковать объявления о транспорте, создавать бронирования и управлять связанными документами. Для оплаты используется тестовый режим Stripe. Проверка личности и подписание в поддерживаемых демонстрационных средах симулируют соответствующие операции.

## Аккаунты и публикации

Аккаунты арендатора и арендодателя имеют разные функции. Для отдельных действий требуется подтверждение почты и заполнение профиля. В разделе об объявлениях, фотографиях и отзывах нужно определить требования к точности сведений, правам на публикацию и недопустимому содержанию.

## Жалобы, ограничения и удаление аккаунта

Пользователи могут подавать жалобы. Администрация может ограничивать аккаунты или отправку сообщений, скрывать объявления о транспорте и отзывы. Удаление аккаунта доступно в настройках безопасности профиля, если его не блокируют незавершённые бронирования или финансовые операции.

## Вопросы для проверки

До публикации нужно подтвердить данные и контакты оператора платформы, требования к использованию, ответственность сторон и порядок разрешения споров.
TEXT],
        'en' => ['Terms of use', <<<'TEXT'
## Platform scope

EasyRent is a qualification project. The platform supports vehicle listings, bookings and related documents. Payments use Stripe test mode. Identity checks and signing are simulated in supported demo environments.

## Accounts and published content

Renter and provider accounts have different functions. Some actions require a verified email address and a completed profile. The section covering listings, photos and reviews should specify accuracy requirements, permission to publish and prohibited content.

## Reports, restrictions and account deletion

Users can report misconduct. Administrators can restrict accounts or messaging and hide vehicle listings or reviews. Account deletion is available in profile security when outstanding reservations or financial activity do not block it.

## Items for review

Confirm the platform operator’s identity and contact information, usage requirements, each party’s responsibilities and the dispute process before publication.
TEXT],
    ],
    'rental-terms' => [
        'lv' => ['Nomas noteikumi', <<<'TEXT'
## Piedāvājums un apmaksa

Piedāvājumā norāda saņemšanas vietu, cenu, vadītāja apliecības kategoriju un iznomātāja norādītos papildu nosacījumus. Rezervācijas aprēķinā redzamas nomas izmaksas un, ja piemērojams, drošības nauda. Neapmaksāts rezervācijas periods tiek turēts līdz norādītajam termiņam. Stripe apmaksa notiek testa režīmā.

## Atcelšana, neierašanās un atmaksa

Neapmaksātu rezervāciju var atcelt, kad šī darbība pieejama, vai tā var zaudēt spēku līdz ar apmaksas termiņa beigām. Apmaksātai rezervācijai pirms nodošanas iespējama iznomātāja atcelšana vai nomnieka atcelšanas pieprasījums. Izskatīšanas laikā rezervācija paliek spēkā. Apstiprinātas atcelšanas gadījumā sistēma iesniedz atmaksai samaksāto summu ar drošības naudu. Neierašanās apstrāde ir atsevišķa un izmanto rezervācijā saglabātos nosacījumus.

## Drošības nauda, līgums un akti

Ja drošības nauda ir piemērojama, to iekļauj maksājumā. Pēc atgriešanas un akta parakstīšanas ir pieejama atmaksas ierosināšana. Ieturējuma pieprasījumu var apskatīt un apstrīdēt rezervācijas skatā. Rezervācijā pieejami nomas dokumenti un attiecīgie nodošanas un atgriešanas akti. Testa parakstīšana simulē darbību atbalstītajās vidēs.

## Jautājumi pārskatīšanai

Pirms publicēšanas jāsaskaņo pušu pienākumi, apdrošināšanas un pašriska piemērošana, atcelšanas un neierašanās nosacījumi, drošības naudas kārtība un šo noteikumu saistība ar konkrētās nomas līgumu.
TEXT],
        'ru' => ['Условия аренды', <<<'TEXT'
## Предложение и оплата

В объявлении указываются место получения, цена, категория водительских прав и дополнительные условия арендодателя. В расчёте бронирования видны стоимость аренды и применимый залог. Неоплаченный период удерживается до указанного срока. Оплата через Stripe проходит в тестовом режиме.

## Отмена, неявка и возврат

Неоплаченное бронирование можно отменить, когда это действие доступно. Оно также может истечь по окончании срока оплаты. До передачи транспорта арендодатель может отменить оплаченное бронирование, а арендатор — запросить отмену. Пока запрос рассматривается, бронирование действует. При одобренной отмене система направляет к возврату уплаченную сумму с залогом. Неявка обрабатывается отдельно по условиям, сохранённым в бронировании.

## Залог, договор и акты

Если залог предусмотрен, он включён в платёж. После возврата транспорта и подписания акта можно инициировать возврат залога. Запрос на удержание можно просмотреть и оспорить в бронировании. Там же доступны документы аренды и соответствующие акты передачи и возврата. Тестовое подписание симулирует операцию в поддерживаемых средах.

## Вопросы для проверки

До публикации нужно согласовать обязанности сторон, применение страхования и франшизы, отмену и неявку, порядок работы с залогом и связь этих условий с договором конкретной аренды.
TEXT],
        'en' => ['Rental terms', <<<'TEXT'
## Listing and payment

The listing specifies pickup location, pricing, licence category and any additional conditions entered by the provider. The booking quote shows the rental cost and any applicable deposit. An unpaid reservation holds the period until the displayed deadline. Stripe payments run in test mode.

## Cancellation, no-show and refunds

An unpaid booking can be cancelled when the action is available and can expire when the payment window ends. Before handover, a provider can cancel a paid booking or the renter can request cancellation. The booking stays active while the request is reviewed. An approved cancellation submits the paid total, including the deposit, for refund. A no-show follows a separate process based on the terms saved with the booking.

## Deposit, agreement and reports

Any applicable deposit is included in the payment. A refund can be initiated after the vehicle is returned and the return report signed. A retention request can be viewed and disputed in the booking. Rental documents and relevant handover and return reports are available in the booking. Test signing simulates the action in supported environments.

## Items for review

Before publication, confirm each party’s duties, how insurance and excess apply, cancellation and no-show conditions, the deposit process and how these terms relate to each rental agreement.
TEXT],
    ],
    'privacy-policy' => [
        'lv' => ['Privātuma politika', <<<'TEXT'
## Konts un pierakstīšanās

Reģistrācija apstrādā vārdu, e-pastu, tālruni, konta lomu un paroles jaucējvērtību. Nomnieka profilā ir lietotājvārds. Iznomātāja profilā apstrādā reģistrācijas numuru, adresi un atrašanās vietas koordinātas. Google pierakstīšanās saņem Google konta identifikatoru, apstiprinātu e-pastu un pieejamo vārdu un uzvārdu. Esoša konta sasaistīšanai var būt nepieciešams papildu apstiprinājums.

## Noma, maksājumi un demonstrācija

Sistēma saglabā rezervācijas datus, maksājumu un atmaksu statusus, rēķinus, drošības naudas un pretenziju vēsturi, kā arī līgumus un aktus. Stripe testa integrācijai nodod maksājuma summu, valūtu un rezervācijas un darījuma identifikatorus. Kartes lauki ir Stripe formā. Demonstrācijas identitātes pārbaude reģistrē testa sesiju, metodi un iznākumu. Demonstrācijas parakstīšana saglabā testa paraksta ierakstus.

## Ziņas, fotoattēli un moderācija

Sludinājumu un iznomātāja profila fotoattēli un redzamās atsauksmes var būt publiski. Sarakste un tās pielikumi pieejami sarunas dalībniekiem. Fotoattēlus var izmantot arī nodošanas un atgriešanas aktos vai kā pierādījumus pretenzijā. Moderācijas ziņojumi, pieņemtie lēmumi un administratīvās darbības tiek reģistrētas.

## Konta dzēšana un ārējie pakalpojumi

Ja dzēšana ir pieejama, tā noņem vai anonimizē konta datus un arhivē izdotus rēķinus. Rezervāciju un saistīto dokumentu vēsture var palikt sistēmā. Saziņas forma nosūta atbalstam norādīto vārdu, e-pastu un ziņu. E-pasta piegādei var izmantot Resend. Kartē izmanto OpenStreetMap un Nominatim, bet pret automatizētiem pieprasījumiem var izmantot Cloudflare Turnstile. Ieslēgts nomas asistents var nosūtīt meklēšanas tekstu un meklēšanas kontekstu OpenAI apstrādei.

## Jautājumi pārskatīšanai

Pirms publicēšanas jāapstiprina datu pārzinis un kontakti, datu apstrādes nolūki un pamati, saņēmēji, glabāšanas periodi un lietotāju tiesību īstenošanas kārtība.
TEXT],
        'ru' => ['Политика конфиденциальности', <<<'TEXT'
## Аккаунт и вход

При регистрации обрабатываются имя, почта, телефон, роль аккаунта и хеш пароля. У арендатора есть имя пользователя. У арендодателя обрабатываются регистрационный номер, адрес и координаты. При входе через Google платформа получает идентификатор аккаунта, подтверждённую почту и доступные имя и фамилию. Для привязки к существующему аккаунту может потребоваться дополнительное подтверждение.

## Аренда, платежи и демонстрация

Система сохраняет данные бронирования, платёжные статусы и статусы возврата, счета, историю залогов и претензий, договоры и акты. Тестовая интеграция Stripe передаёт сумму, валюту, идентификаторы бронирования и транзакции. Поля карты находятся в форме Stripe. Демонстрационная проверка личности записывает тестовую сессию, способ и результат. Демонстрационное подписание сохраняет записи о тестовых подписях.

## Сообщения, фотографии и модерация

Фотографии объявлений и профиля арендодателя, а также видимые отзывы могут быть публичными. Переписка и вложения доступны участникам диалога. Фотографии также могут добавляться в акты передачи и возврата или использоваться как материалы претензии. Жалобы, решения по ним и административные действия регистрируются.

## Удаление аккаунта и сторонние сервисы

При доступном удалении данные аккаунта удаляются или обезличиваются, а выставленные счета архивируются. История бронирований и связанные документы могут сохраниться. Форма связи отправляет в поддержку указанные имя, почту и сообщение. Для доставки писем может использоваться Resend. Карта использует OpenStreetMap и Nominatim, для защиты от автоматических запросов может использоваться Cloudflare Turnstile. Если ассистент по аренде включён, он может отправлять поисковый текст и контекст в OpenAI для обработки.

## Вопросы для проверки

До публикации нужно подтвердить ответственного за обработку и его контакты, цели и основания обработки, получателей, сроки хранения и порядок осуществления прав пользователей.
TEXT],
        'en' => ['Privacy policy', <<<'TEXT'
## Accounts and sign-in

Registration processes name, email, phone number, account role and a password hash. Renter accounts include a username. Provider accounts process a registration number, address and location coordinates. Google sign-in receives a Google account identifier, verified email and available first and last names. Linking an existing account may require additional confirmation.

## Rentals, payments and demonstration

The system stores booking details, payment and refund statuses, invoices, deposit and claim history, agreements and reports. The Stripe test integration sends payment amount, currency, booking and transaction identifiers. Card fields are provided by Stripe. Demo identity checks record a test session, method and outcome. Demo signing stores test signature records.

## Messages, photos and moderation

Listing photos, provider profile photos and visible reviews may be public. Messages and attachments are available to conversation participants. Photos can also be added to handover and return reports or submitted as claim evidence. Reports, moderation decisions and administrative actions are recorded.

## Account deletion and external services

When deletion is available, account details are removed or anonymised and issued invoices are archived. Booking history and related records may remain. The contact form sends the submitted name, email and message to support. Resend may be used for email delivery. The map uses OpenStreetMap and Nominatim, and Cloudflare Turnstile may be used to protect against automated requests. When enabled, the rental assistant may send search text and context to OpenAI for processing.

## Items for review

Confirm the data controller and contact details, processing purposes and grounds, recipients, retention periods and the process for exercising user rights before publication.
TEXT],
    ],
    'cookie-policy' => [
        'lv' => ['Sīkdatņu politika', <<<'TEXT'
## Sesijas un drošības sīkdatnes

Laravel sesijas sīkdatne uztur tīmekļa sesiju, tostarp Google pierakstīšanās laikā. XSRF-TOKEN palīdz aizsargāt ar sesiju saistītus pieprasījumus. Sesijas sīkdatnes nosaukumu un iestatījumus nosaka izvietojuma konfigurācija.

## Pārlūka krātuve

EasyRent izmanto localStorage, lai atcerētos valodu, gaišo vai tumšo režīmu un nesen skatīto un salīdzināto transportlīdzekļu identifikatorus. Piesakoties pārlūkā tiek saglabāti arī konta dati un paroles pierakstīšanās plūsmā var saglabāt piekļuves pilnvaru. Instalējamā lietotne izmanto service worker un kešatmiņu statiskiem resursiem un bezsaistes lapai.

## Ārējie pakalpojumi un pārlūka iestatījumi

Google pierakstīšanās, Stripe testa maksājumu forma un ieslēgta Cloudflare Turnstile pārbaude var iesaistīt attiecīgo pakalpojumu pārlūka tehnoloģijas. Kartes flīzes un adrešu meklēšana izmanto OpenStreetMap pakalpojumus. Dzēšot vietnes datus pārlūkā, var nākties pierakstīties vēlreiz un atjaunot izvēlētās preferences.

## Jautājumi pārskatīšanai

Pirms publicēšanas jāpārbauda konkrētajā izvietojumā iestatītās sīkdatnes un ārējo pakalpojumu krātuve, to darbības ilgums un piemērojamā izvēles vai piekrišanas kārtība.
TEXT],
        'ru' => ['Политика использования cookie', <<<'TEXT'
## Cookie сессии и защиты запросов

Cookie сессии Laravel поддерживает веб-сессию, в том числе при входе через Google. XSRF-TOKEN помогает защищать запросы, связанные с сессией. Название и параметры cookie сессии зависят от конфигурации развёртывания.

## Хранилище браузера

EasyRent использует localStorage для языка, светлой или тёмной темы и идентификаторов недавно просмотренного и сравниваемого транспорта. При входе также сохраняются данные аккаунта, а при входе по паролю может сохраняться токен доступа. Устанавливаемое приложение использует service worker и кеш для статических ресурсов и офлайн-страницы.

## Внешние сервисы и настройки браузера

Вход через Google, форма тестовой оплаты Stripe и включённая проверка Cloudflare Turnstile могут задействовать браузерные технологии этих сервисов. Карта и поиск адресов используют сервисы OpenStreetMap. После удаления данных сайта в браузере может потребоваться снова войти и восстановить настройки.

## Вопросы для проверки

До публикации нужно проверить фактический набор cookie и сторонних хранилищ в развёрнутой среде, сроки их действия и применимый порядок выбора или согласия.
TEXT],
        'en' => ['Cookie policy', <<<'TEXT'
## Session and security cookies

The Laravel session cookie maintains the web session, including during Google sign-in. XSRF-TOKEN helps protect session-based requests. The session cookie name and settings depend on deployment configuration.

## Browser storage

EasyRent uses localStorage for language, light or dark theme, and identifiers of recently viewed and compared vehicles. The browser also stores account details after sign-in and may store an access token when signing in with a password. The installable app uses a service worker and cache for static assets and the offline page.

## External services and browser settings

Google sign-in, the Stripe test payment form and Cloudflare Turnstile when enabled can involve those services’ browser technologies. Map tiles and address search use OpenStreetMap services. Clearing site data in the browser may require signing in again and restoring preferences.

## Items for review

Before publication, verify the cookies and external storage used in the deployed environment, their lifetimes and the applicable choice or consent process.
TEXT],
    ],
];
