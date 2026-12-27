<?php

// Each title and question/answer set is ordered LV, RU, EN.
return [
    'general' => [
        ['Vispārīga informācija', 'Общая информация', 'General information'],
        [
            'what-is-easyrent' => [
                'catalog',
                ['Kas ir EasyRent?', 'EasyRent palīdz atrast un rezervēt transportlīdzekļus, ko piedāvā iznomātāji. Katalogu un publiskos iznomātāju profilus var apskatīt bez konta. Lai rezervētu, jāpiesakās nomnieka kontā.'],
                ['Что такое EasyRent?', 'На EasyRent можно найти и забронировать транспорт, который предлагают арендодатели. Каталог и публичные профили арендодателей доступны без аккаунта. Для бронирования войдите в аккаунт арендатора.'],
                ['What is EasyRent?', 'EasyRent helps you find and book vehicles listed by rental providers. You can browse the catalogue and public provider profiles without an account. Sign in with a renter account to book.'],
            ],
        ],
    ],
    'account' => [
        ['Konts un verifikācija', 'Аккаунт и верификация', 'Account and verification'],
        [
            'register' => [
                'auth',
                ['Kā izveidot kontu un apstiprināt e-pastu?', 'Atveriet reģistrāciju un izvēlieties nomnieka vai iznomātāja lomu. Ja reģistrējaties ar e-pastu un paroli, sekojiet e-pastā nosūtītajai apstiprinājuma saitei. Ja izvēlaties Google pierakstīšanos, aizpildiet trūkstošos profila datus, kad sistēma to prasa.'],
                ['Как создать аккаунт и подтвердить почту?', 'Откройте регистрацию и выберите роль арендатора или арендодателя. При регистрации с почтой и паролем перейдите по ссылке из письма. Если вы входите через Google, заполните недостающие данные профиля по запросу системы.'],
                ['How do I create an account and verify my email?', 'Open registration and choose the renter or provider role. If you register with email and a password, follow the verification link in your inbox. If you sign in with Google, complete any missing profile details when prompted.'],
            ],
            'identity-check' => [
                'identity',
                ['Kā darbojas identitātes pārbaude?', 'Ja ieslēgts demonstrācijas režīms, pēc e-pasta apstiprināšanas un profila aizpildīšanas atveriet identitātes sadaļu profilā. Tur pieejama Smart-ID vai eID pārbaudes simulācija. Šajā režīmā tā vajadzīga, lai rezervētu transportlīdzekli vai publicētu sludinājumu.'],
                ['Как проходит проверка личности?', 'Если включён демонстрационный режим, подтвердите почту, заполните профиль и откройте в нём раздел проверки личности. Там доступна симуляция проверки через Smart-ID или eID. В этом режиме она требуется для бронирования транспорта и публикации объявления.'],
                ['How does identity verification work?', 'When demo mode is enabled, verify your email, complete your profile and open its identity section. You can simulate verification with Smart-ID or eID there. In this mode, verification is required to book a vehicle or publish a listing.'],
            ],
        ],
    ],
    'vehicle-rental' => [
        ['Transportlīdzekļu noma', 'Аренда транспорта', 'Vehicle rental'],
        [
            'find-vehicle' => [
                'catalog',
                ['Kā atrast pieejamu transportlīdzekli?', 'Atveriet karti, izvēlieties saņemšanas un atgriešanas datumu un laiku un izmantojiet filtrus, piemēram, transportlīdzekļa veidu un vadītāja apliecības kategoriju. Atveriet sludinājumu, lai pārbaudītu cenu un pieejamību izvēlētajā periodā.'],
                ['Как найти доступный транспорт?', 'Откройте карту, выберите даты и время получения и возврата и воспользуйтесь фильтрами, например по типу транспорта или категории прав. Откройте объявление, чтобы проверить цену и доступность на выбранный период.'],
                ['How do I find an available vehicle?', 'Open the map, select your pickup and return dates and times, and use filters such as vehicle type or driving licence category. Open a listing to check the price and availability for your selected period.'],
            ],
            'licence' => [
                'catalog',
                ['Kāda vadītāja apliecības kategorija ir vajadzīga?', 'Pārbaudiet sludinājumā norādīto vadītāja apliecības kategoriju un pārliecinieties, ka jūsu apliecība tai atbilst. Katalogā varat atlasīt transportlīdzekļus pēc kategorijas. Ja rodas šaubas, pirms rezervēšanas sazinieties ar iznomātāju.'],
                ['Какая категория водительских прав нужна?', 'Проверьте категорию, указанную в объявлении, и убедитесь, что она есть в ваших правах. В каталоге можно отфильтровать транспорт по категории. Если сомневаетесь, уточните требования у арендодателя до бронирования.'],
                ['Which driving licence category do I need?', 'Check the category shown in the listing and make sure your licence covers it. You can filter the catalogue by licence category. If you are unsure, ask the provider before booking.'],
            ],
            'hourly-daily' => [
                'catalog',
                ['Kā aprēķina stundas un dienas nomas maksu?', 'Stundas likmi piemēro, ja iznomātājs ir ieslēdzis stundas nomu un izvēlētais periods nepārsniedz norādīto ilgumu. Pārējos gadījumos piemēro dienas likmi pēc 24 stundu periodiem vai ar fiksētu atgriešanas laiku atbilstoši sludinājumam. Pirms apstiprināšanas pārbaudiet cenas aprēķinu par izvēlēto periodu.'],
                ['Как рассчитывается почасовая и посуточная аренда?', 'Почасовой тариф применяется, если арендодатель его включил и выбранный период укладывается в установленный лимит. В остальных случаях действует посуточный тариф с периодами по 24 часа или с фиксированным временем возврата, в зависимости от объявления. Перед подтверждением проверьте расчёт за выбранный период.'],
                ['How are hourly and daily rentals priced?', 'The hourly rate applies when the provider enables hourly rental and your selected period is within its limit. Otherwise, the daily rate uses 24-hour periods or a fixed return time, as specified in the listing. Check the quote for your selected period before confirming.'],
            ],
        ],
    ],
    'bookings' => [
        ['Rezervācijas', 'Бронирование', 'Bookings'],
        [
            'book-vehicle' => [
                'catalog',
                ['Kā rezervēt transportlīdzekli?', 'Piesakieties ar nomnieka kontu, atveriet sludinājumu un izvēlieties saņemšanas un atgriešanas laiku. Pārbaudiet aprēķinu un noteikumus, apstipriniet rezervāciju un pārejiet uz apmaksu. Rezervācijas un apmaksas statusu var redzēt profilā.'],
                ['Как забронировать транспорт?', 'Войдите как арендатор, откройте объявление и выберите время получения и возврата. Проверьте расчёт и условия, подтвердите бронирование и перейдите к оплате. Статусы бронирования и оплаты доступны в профиле.'],
                ['How do I book a vehicle?', 'Sign in as a renter, open the listing and choose pickup and return times. Review the quote and terms, confirm the booking and continue to payment. You can check the booking and payment status in your profile.'],
            ],
            'payment-deadline' => [
                'bookings',
                ['Cik ilgi varu apmaksāt rezervāciju?', 'Pēc rezervēšanas transportlīdzeklis uz {hold_minutes} min. tiek īslaicīgi rezervēts jums. Atlikušais laiks redzams apmaksas taimerī. Līdz termiņa beigām varat atsākt apmaksu profila rezervāciju sadaļā. Ja termiņš beidzas, izveidojiet jaunu rezervāciju.'],
                ['Сколько времени даётся на оплату?', 'После бронирования транспорт удерживается за вами в течение {hold_minutes} мин. Оставшееся время видно на таймере оплаты. До истечения срока можно продолжить оплату в разделе бронирований в профиле. Если время вышло, создайте новое бронирование.'],
                ['How long do I have to pay for a booking?', 'The vehicle is held for {hold_minutes} min after booking. The payment timer shows the time remaining. You can resume payment from your profile’s bookings section before the deadline. If the hold expires, create a new booking.'],
            ],
            'pickup-return' => [
                'bookings',
                ['Kā saņemt un atgriezt transportlīdzekli?', 'Pārbaudiet rezervācijā norādīto laiku un saņemšanas adresi. Ja rezervācijā ir pieejami nodošanas un atgriešanas akti, atveriet tos profilā. Nodošanas laikā pārbaudiet transportlīdzekli kopā ar iznomātāju. Atgriešanas laikā iznomātājs fiksē faktisko saņemšanas laiku, un puses pārskata atgriešanas aktu.'],
                ['Как получить и вернуть транспорт?', 'Проверьте время и адрес получения в бронировании. Если для бронирования доступны акты передачи и возврата, откройте их в профиле. При получении осмотрите транспорт вместе с арендодателем. При возврате арендодатель фиксирует фактическое время приёма, а стороны проверяют акт возврата.'],
                ['How do I pick up and return the vehicle?', 'Check the booking for the scheduled times and pickup address. If handover and return reports are available for the booking, open them in your profile. Inspect the vehicle with the provider at pickup. At return, the provider records when the vehicle was received and both parties review the return report.'],
            ],
        ],
    ],
    'payments' => [
        ['Maksājumi un atmaksas', 'Платежи и возвраты', 'Payments and refunds'],
        [
            'payment-methods' => [
                null,
                ['Kādi apmaksas veidi ir pieejami?', 'Rezervāciju apmaksai izmanto Stripe testa režīmu. Apmaksas formā ir pieejama maksājumu karte. Google Pay tiek rādīts, ja Stripe to piedāvā konkrētajā pārlūkā un ierīcē. Testa maksājumos nauda netiek iekasēta.'],
                ['Какие способы оплаты доступны?', 'Бронирования оплачиваются через Stripe в тестовом режиме. В форме доступна оплата картой. Google Pay отображается, если Stripe предлагает его в вашем браузере и на вашем устройстве. При тестовом платеже деньги не списываются.'],
                ['Which payment methods are available?', 'Bookings use Stripe in test mode. The payment form accepts cards. Google Pay appears when Stripe offers it on your browser and device. Test payments do not charge real money.'],
            ],
            'refund-status' => [
                'bookings',
                ['Kur redzēt atmaksas statusu?', 'Atveriet rezervāciju profilā, lai pārbaudītu maksājuma, atcelšanas vai drošības naudas statusu. Kamēr Stripe apstrādā atmaksu, tā var būt redzama kā nepabeigta. Testa režīmā reāla nauda netiek atmaksāta.'],
                ['Где посмотреть статус возврата?', 'Откройте бронирование в профиле и проверьте статус платежа, отмены или залога. Пока Stripe обрабатывает возврат, он может отображаться как незавершённый. В тестовом режиме реальные деньги не возвращаются.'],
                ['Where can I see my refund status?', 'Open the booking in your profile to check the payment, cancellation or deposit status. A refund may appear as pending while Stripe processes it. Test refunds do not transfer real money.'],
            ],
            'invoice-recovery' => [
                'invoice',
                ['Kā atkārtoti saņemt rēķinu?', 'Atbalsta lapas sadaļā “Atgūt rēķinu” ievadiet rezervācijas numuru un ar to saistītā verificētā konta e-pastu. Ja apmaksātajai rezervācijai ir pieejams rēķins un e-pasts pieder vienai no rezervācijas pusēm, rēķinu nosūta uz šo adresi.'],
                ['Как повторно получить счёт?', 'Откройте раздел восстановления счёта на странице поддержки. Укажите номер бронирования и подтверждённый адрес почты связанного с ним аккаунта. Если для оплаченного бронирования есть счёт и адрес принадлежит одной из сторон, счёт отправят на эту почту.'],
                ['How do I recover an invoice?', 'Use the invoice recovery form on the support page. Enter the booking number and the verified email address of the associated account. If an invoice is available for the paid booking and the address belongs to a party to the booking, the invoice is sent to that address.'],
            ],
        ],
    ],
    'deposit' => [
        ['Drošības nauda', 'Залог', 'Security deposit'],
        [
            'deposit-amount' => [
                'catalog',
                ['Kur redzēt drošības naudas summu?', 'Ja iznomātājs transportlīdzeklim ir noteicis drošības naudu, summa ir redzama rezervācijas aprēķinā atsevišķi no nomas maksas un ir iekļauta kopējā apmaksas summā.'],
                ['Где указана сумма залога?', 'Если арендодатель установил залог для транспорта, он показан в расчёте отдельно от стоимости аренды и включён в общую сумму к оплате.'],
                ['Where can I see the deposit amount?', 'If the provider sets a deposit for the vehicle, it is shown separately from the rental price in the quote and included in the total payable.'],
            ],
            'deposit-refund' => [
                'bookings',
                ['Kad var atgūt drošības naudu?', 'Pēc transportlīdzekļa atgriešanas un atgriešanas akta parakstīšanas iznomātājs var ierosināt atmaksu. Ja ir pamats ieturējumam, piemēram, par bojājumiem vai novēlotu atgriešanu, iznomātājs var iesniegt pieprasījumu. Nomnieks to var apskatīt un apstrīdēt rezervācijas sadaļā.'],
                ['Когда можно получить залог обратно?', 'После возврата транспорта и подписания акта возврата арендодатель может инициировать возврат залога. Если есть основания для удержания, например повреждения или опоздание с возвратом, арендодатель может подать требование. Арендатор может просмотреть и оспорить его в бронировании.'],
                ['When can the deposit be returned?', 'Once the vehicle has been returned and the return report signed, the provider can initiate a deposit refund. If there are grounds to retain money, such as damage or a late return, the provider can submit a claim. The renter can view and dispute it in the booking.'],
            ],
        ],
    ],
    'agreements' => [
        ['Nomas līgumi', 'Договоры аренды', 'Rental agreements'],
        [
            'sign-agreement' => [
                'bookings',
                ['Kā apskatīt un parakstīt nomas līgumu?', 'Atveriet rezervācijas dokumentus profilā, lai apskatītu līgumu vai lejupielādētu PDF. Ja ieslēgts demonstrācijas režīms, abas puses var pārskatīt latviešu valodas līgumu un izpildīt testa parakstīšanas soļus. Pēc abu pušu testa parakstiem ir pieejams parakstītais PDF.'],
                ['Как посмотреть и подписать договор аренды?', 'Откройте документы бронирования в профиле, чтобы посмотреть договор или скачать PDF. Если включён демонстрационный режим, обе стороны могут ознакомиться с договором на латышском языке и пройти тестовое подписание. После двух тестовых подписей будет доступен подписанный PDF.'],
                ['How do I view and sign the rental agreement?', 'Open the booking documents in your profile to view the agreement or download the PDF. When demo mode is enabled, both parties can review the Latvian agreement and complete the test signing steps. The signed PDF is available once both test signatures are recorded.'],
            ],
        ],
    ],
    'cancellation' => [
        ['Rezervāciju atcelšana', 'Отмена бронирования', 'Booking cancellation'],
        [
            'unpaid-cancellation' => [
                'bookings',
                ['Kā atcelt neapmaksātu rezervāciju?', 'Atveriet rezervāciju profilā un izvēlieties atcelšanu, ja apmaksa vēl nav veikta. Neapmaksāta rezervācija zaudē spēku arī tad, kad beidzas apmaksas termiņš. Ja maksājums vēl tiek apstrādāts, vispirms pārbaudiet tā statusu.'],
                ['Как отменить неоплаченное бронирование?', 'Откройте бронирование в профиле и выберите отмену, если оплата ещё не прошла. Неоплаченное бронирование также истекает по окончании срока оплаты. Если платёж ещё обрабатывается, сначала проверьте его статус.'],
                ['How do I cancel an unpaid booking?', 'Open the booking in your profile and choose to cancel if it has not been paid. An unpaid booking also expires when the payment window ends. If a payment is still processing, check its status first.'],
            ],
            'paid-cancellation' => [
                'bookings',
                ['Kā atcelt apmaksātu rezervāciju un saņemt atmaksu?', 'Pirms transportlīdzekļa nodošanas rezervācijas skatā varat iesniegt atcelšanas pieprasījumu, ja šī darbība ir pieejama. Kamēr to izskata, rezervācija ir spēkā. Ja iznomātājs atceļ rezervāciju vai iznomātājs vai administrators apstiprina pieprasījumu, atmaksai iesniedz visu samaksāto summu, ieskaitot drošības naudu.'],
                ['Как отменить оплаченное бронирование и получить возврат?', 'До передачи транспорта откройте бронирование и подайте запрос на отмену, если действие доступно. Пока запрос рассматривается, бронирование действует. Если арендодатель отменит бронирование либо арендодатель или администратор одобрит запрос, к возврату направят всю уплаченную сумму, включая залог.'],
                ['How do I cancel a paid booking and get a refund?', 'Before handover, open the booking and request cancellation if the action is available. The booking stays active while the request is reviewed. If the provider cancels the booking or the provider or an administrator approves the request, the full paid amount, including the deposit, is submitted for refund.'],
            ],
        ],
    ],
    'providers' => [
        ['Iznomātājiem', 'Арендодателям', 'For providers'],
        [
            'list-vehicle' => [
                'fleet',
                ['Kā ievietot savu transportlīdzekli?', 'Piesakieties ar iznomātāja kontu un profila transportlīdzekļu sadaļā izveidojiet sludinājumu. Norādiet transportlīdzekļa datus, vadītāja apliecības kategoriju, nomas cenu un pievienojiet foto. Sludinājumu var saglabāt kā melnrakstu. Kad obligātie dati ir ievadīti, to var publicēt. Nepieejamos periodus var atzīmēt kalendārā.'],
                ['Как разместить свой транспорт?', 'Войдите как арендодатель и создайте объявление в разделе транспорта в профиле. Укажите данные транспорта, категорию прав и стоимость аренды, добавьте фотографии. Объявление можно сохранить как черновик и опубликовать после заполнения обязательных данных. Недоступные периоды можно отметить в календаре.'],
                ['How do I list my own vehicle?', 'Sign in as a provider and create a listing in your profile’s vehicle section. Enter the vehicle details, required licence category and rental price, and add photos. You can save the listing as a draft and publish it when the required information is complete. You can block unavailable periods in the calendar.'],
            ],
            'reviews' => [
                'bookings',
                ['Kā darbojas vērtējumi un atsauksmes?', 'Pēc sekmīgi pabeigtas nomas nomnieks rezervācijas skatā var novērtēt transportlīdzekli ar 1 līdz 5 zvaigznēm un atstāt komentāru. Publiskās atsauksmes un vidējo vērtējumu var apskatīt pie transportlīdzekļa vai iznomātāja publiskajā profilā.'],
                ['Как работают оценки и отзывы?', 'После успешно завершённой аренды арендатор может открыть бронирование, поставить транспорту от 1 до 5 звёзд и оставить комментарий. Публичные отзывы и среднюю оценку можно посмотреть у транспорта или в публичном профиле арендодателя.'],
                ['How do ratings and reviews work?', 'After a successfully completed rental, the renter can open the booking, rate the vehicle from 1 to 5 stars and leave a comment. Public reviews and average ratings are shown with the vehicle or on the provider’s public profile.'],
            ],
        ],
    ],
    'support' => [
        ['Drošība un atbalsts', 'Безопасность и поддержка', 'Safety and support'],
        [
            'chat' => [
                'messages',
                ['Kā sazināties ar iznomātāju?', 'Piesakieties ar nomnieka kontu un izmantojiet ziņas pogu, kur tā pieejama pie sludinājuma, iznomātāja profilā vai rezervācijā. Sarunu varat turpināt EasyRent ziņu sadaļā.'],
                ['Как связаться с арендодателем?', 'Войдите как арендатор и воспользуйтесь кнопкой сообщения там, где она доступна, например в объявлении, профиле арендодателя или бронировании. Продолжить разговор можно в разделе сообщений EasyRent.'],
                ['How do I contact a provider?', 'Sign in as a renter and use the message button where available on the listing, provider profile or booking. You can continue the conversation in EasyRent Messages.'],
            ],
            'late-damage' => [
                'bookings',
                ['Ko darīt, ja kavēju vai konstatēju bojājumu?', 'Pēc iespējas ātrāk informējiet iznomātāju EasyRent sarakstē. Ja kavējat saņemšanu, pārbaudiet rezervācijā norādīto gaidīšanas laiku un neierašanās noteikumus, ja tie ir pieejami. Bojājumus fiksējiet nodošanas vai atgriešanas aktā un pievienojiet foto, ja tas iespējams. Par novēlotu atgriešanu vai bojājumiem iznomātājs var iesniegt pretenziju, kuru var apskatīt rezervācijā.'],
                ['Что делать при опоздании или обнаружении повреждения?', 'Как можно скорее сообщите арендодателю в чате EasyRent. Если опаздываете на получение, проверьте время ожидания и условия неявки, если они указаны в бронировании. Зафиксируйте повреждения в акте передачи или возврата и приложите фото, если это возможно. За поздний возврат или повреждения арендодатель может подать требование, которое можно посмотреть в бронировании.'],
                ['What should I do if I am late or notice damage?', 'Message the provider in EasyRent as soon as possible. If you are late for pickup, check the booking for any grace period and missed pickup terms. Record any damage in the handover or return report and attach photos where possible. The provider can submit a claim for late return or damage, which you can review in the booking.'],
            ],
            'report' => [
                null,
                ['Kā iesniegt sūdzību par pārkāpumu?', 'Piesakieties kontā un izmantojiet ziņošanas pogu pie lietotāja, sludinājuma, atsauksmes vai ziņas, ja tā ir pieejama. Izvēlieties iemeslu un aprakstiet situāciju. Ziņojumu izskata administrācija.'],
                ['Как пожаловаться на нарушение?', 'Войдите в аккаунт и нажмите кнопку жалобы рядом с пользователем, объявлением, отзывом или сообщением, если она доступна. Выберите причину и опишите ситуацию. Жалобу рассмотрит администрация.'],
                ['How do I report a problem?', 'Sign in and use the report button next to a user, listing, review or message where available. Choose a reason and describe what happened. An administrator reviews the report.'],
            ],
            'contact-support' => [
                'support',
                ['Kā sazināties ar EasyRent atbalstu?', 'Atveriet atbalsta lapu un nosūtiet ziņojumu, norādot savu vārdu, e-pastu un jautājumu. Ja jautājums ir par nomu, pievienojiet rezervācijas numuru, ja tas jums ir pieejams.'],
                ['Как связаться с поддержкой EasyRent?', 'Откройте страницу поддержки и отправьте сообщение, указав имя, почту и вопрос. Если вопрос связан с арендой, укажите номер бронирования, если он у вас есть.'],
                ['How do I contact EasyRent support?', 'Open the support page and send a message with your name, email and question. For rental questions, include your booking number if you have it.'],
            ],
        ],
    ],
];
