<?php

return [
    'about' => [
        'lv' => ['Par mums', <<<'TEXT'
EasyRent ir kvalifikācijas projekts, kas vienuviet apvieno transportlīdzekļu meklēšanu kartē un nomas pārvaldību. Nomnieki var atrast piedāvājumus pēc vietas, datumiem un transportlīdzekļa veida, salīdzināt sludinājumus un apskatīt iznomātāju profilus. Iznomātāji var publicēt savus piedāvājumus un pārvaldīt pieejamību kalendārā.

## Noma vienuviet

Rezervācijas skatā abas puses var sekot nomas gaitai un pieejamajiem dokumentiem. Jautājumus par konkrētu transportlīdzekli var apspriest EasyRent ziņās, kur šāda iespēja ir pieejama.

## Projekta demonstrācija

EasyRent izmanto Stripe testa maksājumus. Atbalstītajās demonstrācijas vidēs identitātes pārbaude un dokumentu parakstīšana ir simulētas. Izmēģinot tās, izmantojiet paredzētos testa datus.
TEXT],
        'ru' => ['О нас', <<<'TEXT'
EasyRent — квалификационный проект, который объединяет поиск транспорта на карте и управление арендой. Арендаторы могут искать предложения по месту, датам и типу транспорта, сравнивать объявления и просматривать профили арендодателей. Арендодатели могут размещать предложения и управлять доступностью в календаре.

## От поиска до возврата

В бронировании обе стороны могут следить за ходом аренды и просматривать доступные документы. Вопросы о конкретном транспорте можно обсудить в сообщениях EasyRent, если для объявления доступна переписка.

## Демонстрация проекта

EasyRent использует тестовые платежи Stripe. В поддерживаемых демонстрационных средах проверка личности и подписание документов симулируются. Для этих сценариев используйте предусмотренные тестовые данные.
TEXT],
        'en' => ['About us', <<<'TEXT'
EasyRent is a qualification project that brings vehicle search and rental management together. Renters can search by location, dates and vehicle type, compare listings and browse provider profiles. Providers can publish listings and manage availability in a calendar.

## From search to return

Both parties can open a booking to follow its progress and view available documents. Questions about a vehicle can be discussed in EasyRent Messages where messaging is available.

## Project demonstration

EasyRent uses Stripe test payments. In supported demo environments, identity checks and document signing are simulated. Use the designated test details when trying these features.
TEXT],
    ],
    'how-to-rent' => [
        'lv' => ['Kā nomāt transportlīdzekli', <<<'TEXT'
1. Atveriet karti, izvēlieties vietu un nomas periodu. Sašauriniet meklēšanu pēc transportlīdzekļa veida vai vadītāja apliecības kategorijas.
2. Atveriet piedāvājumu. Salīdziniet saņemšanas vietu, cenu un prasības vadītājam. Ja tiek prasīta drošības nauda, pārbaudiet tās summu un noteikumus.
3. Ienāciet ar nomnieka kontu, apstipriniet e-pastu un aizpildiet profilu. Ja rezervācijas gaitā tiek prasīta demonstrācijas identitātes pārbaude, izpildiet norādītās testa darbības.
4. Pārbaudiet rezervācijas kopsummu un, ja testa apmaksa ir pieejama, pabeidziet to līdz norādītajam termiņam. Atveriet rezervāciju profilā un pārliecinieties, ka tās statuss ir atjaunināts.
5. Saskaņojiet saņemšanu ar iznomātāju. Pirms izbraukšanas un atdodot transportlīdzekli, pārbaudiet tā stāvokli un kopā fiksējiet atšķirības pieejamajos aktos. Dokumentus un atcelšanas darbības meklējiet rezervācijas skatā.
TEXT],
        'ru' => ['Как арендовать транспорт', <<<'TEXT'
1. Откройте карту, выберите место и период аренды. Уточните поиск по типу транспорта или категории водительских прав.
2. Откройте объявление. Сравните место получения, стоимость и требования к водителю. Если предусмотрен залог, проверьте его сумму и условия.
3. Войдите как арендатор, подтвердите почту и заполните профиль. Если при бронировании запрашивается демонстрационная проверка личности, пройдите указанные тестовые шаги.
4. Проверьте итоговую сумму. Если тестовая оплата доступна, завершите её до указанного срока. Откройте бронирование в профиле и проверьте статус.
5. Согласуйте получение с арендодателем. Осмотрите транспорт перед поездкой и при возврате, вместе зафиксируйте расхождения в доступных актах. Документы и действия по отмене находятся в бронировании.
TEXT],
        'en' => ['How to rent a vehicle', <<<'TEXT'
1. Open the map and choose your location and rental period. Narrow the search by vehicle type or driving licence category.
2. Open a listing. Compare the pickup location, price and driver requirements. If a security deposit applies, check its amount and terms.
3. Sign in as a renter, verify your email and complete your profile. If booking asks for a demo identity check, follow the test steps shown.
4. Check the booking total and complete the test payment by the deadline if payment is available. Open the booking in your profile to check its status.
5. Arrange collection with the provider. Inspect the vehicle before departure and at return, and record any differences together in the available reports. Open the booking to find its documents and cancellation actions.
TEXT],
    ],
    'how-to-list' => [
        'lv' => ['Kā pievienot transportlīdzekli', <<<'TEXT'
1. Izveidojiet iznomātāja kontu vai piesakieties ar esošu kontu. Apstipriniet e-pastu un aizpildiet iznomātāja profilu.
2. Profila transportlīdzekļu sadaļā izveidojiet sludinājumu. Norādiet transportlīdzekļa veidu, marku, modeli, reģistrācijas numuru, saņemšanas vietu un nepieciešamo vadītāja apliecības kategoriju.
3. Iestatiet nomas cenu un pieejamās tarifa izvēles. Ja piemērojams, aprakstiet apdrošināšanu, pašrisku un drošības naudu. Augšupielādējiet skaidrus transportlīdzekļa fotoattēlus un sakārtojiet tos.
4. Saglabājiet melnrakstu, ja dati vēl jāpapildina. Kad obligātie lauki un fotoattēli ir vietā, publicējiet sludinājumu, lai tas būtu redzams katalogā.
5. Pārbaudiet publicēto piedāvājumu un atzīmējiet kalendārā datumus, kuros transportlīdzeklis nebūs pieejams.
TEXT],
        'ru' => ['Как добавить транспорт', <<<'TEXT'
1. Создайте аккаунт арендодателя или войдите в существующий. Подтвердите почту и заполните профиль арендодателя.
2. Создайте объявление в разделе транспорта профиля. Укажите тип, марку, модель, регистрационный номер, место получения и необходимую категорию прав.
3. Задайте цену и доступные варианты тарифа. Если применимо, укажите страхование, франшизу и залог. Загрузите чёткие фотографии транспорта и расположите их в нужном порядке.
4. Сохраните черновик, если ещё нужно дополнить данные. Когда заполнены обязательные поля и добавлены фотографии, опубликуйте объявление для показа в каталоге.
5. Проверьте опубликованное предложение и отметьте в календаре даты, когда транспорт недоступен.
TEXT],
        'en' => ['How to list a vehicle', <<<'TEXT'
1. Create a provider account or sign in to an existing one. Verify your email and complete the provider profile.
2. Create a listing in your profile’s vehicle section. Enter the vehicle type, make, model, registration number, pickup location and required driving licence category.
3. Set the rental price and available rate options. Describe insurance, excess and deposit where applicable. Upload clear photos of the vehicle and put them in order.
4. Save a draft if you still need to add details. When the required fields and photos are in place, publish the listing to make it visible in the catalogue.
5. Review the published listing and block any dates when the vehicle will be unavailable.
TEXT],
    ],
    'for-providers' => [
        'lv' => ['Informācija iznomātājiem', <<<'TEXT'
## Piedāvājumi un kalendārs

Transportlīdzekļu sadaļā varat labot sludinājumus, mainīt to redzamību un pārvaldīt fotoattēlus. Kalendārā pārbaudiet rezervētos periodus un bloķējiet laikus, kuros transportlīdzeklis nav pieejams.

## Rezervācijas un maksājumi

Izmantojiet profila rezervāciju sarakstu, lai pārbaudītu datumus, apmaksas un atcelšanas statusu. Strādājiet ar rezervācijā redzamo statusu, arī tad, ja maksājums vai atmaksa vēl tiek apstrādāta. Platforma izmanto Stripe testa režīmu. Ja rezervācijai ir drošības nauda, sekojiet tās statusam un izmantojiet rezervācijā pieejamās darbības.

## Līgums, nodošana un atgriešana

Atveriet rezervācijas dokumentus, lai pārskatītu līgumu un pieejamos aktus. Fiksējiet transportlīdzekļa stāvokli kopā ar nomnieku, izmantojiet fotoattēlus, ja vajadzīgs, un pārbaudiet, vai abas puses redz vienu un to pašu informāciju. Demonstrācijas vidē var būt pieejama testa parakstīšana.
TEXT],
        'ru' => ['Информация для арендодателей', <<<'TEXT'
## Объявления и календарь

В разделе транспорта можно редактировать объявления, менять их видимость и управлять фотографиями. В календаре проверяйте забронированные периоды и блокируйте время, когда транспорт недоступен.

## Бронирования и платежи

В списке бронирований профиля проверяйте даты, оплату и статус отмены. Ориентируйтесь на статус в бронировании, в том числе пока платёж или возврат ещё обрабатывается. Платформа использует тестовый режим Stripe. Если предусмотрен залог, следите за его статусом и пользуйтесь доступными действиями в бронировании.

## Договор, передача и возврат

Откройте документы бронирования, чтобы ознакомиться с договором и доступными актами. Зафиксируйте состояние транспорта вместе с арендатором, приложите фотографии при необходимости и убедитесь, что обе стороны видят те же сведения. В демонстрационной среде может быть доступно тестовое подписание.
TEXT],
        'en' => ['Information for providers', <<<'TEXT'
## Listings and calendar

Use your vehicle section to edit listings, change visibility and manage photos. Check booked periods in the calendar and block times when a vehicle is unavailable.

## Bookings and payments

Use the booking list in your profile to check dates, payment and cancellation status. Follow the status shown in the booking, including while a payment or refund is processing. The platform uses Stripe test mode. If a security deposit applies, follow its status and use the actions available in the booking.

## Agreement, handover and return

Open the booking documents to review the agreement and available inspection reports. Record the vehicle’s condition together with the renter, attach photos where needed and check that both parties see the same details. Test signing may be available in a demo environment.
TEXT],
    ],
    'safety' => [
        'lv' => ['Drošība', <<<'TEXT'
## Pirms rezervācijas

Pārbaudiet iznomātāja profilu, atsauksmes, saņemšanas vietu un vadītāja apliecības prasības. Ja sludinājumā norādīta apdrošināšana, pārskatiet arī pašrisku un drošības naudu. Demonstrācijas verifikācijas atzīme nozīmē, ka ir izpildīts testa scenārijs.

## Konts un saziņa

Izmantojiet unikālu paroli un pārbaudiet adresi, pirms ievadāt pierakstīšanās datus. EasyRent izmanto e-pasta apstiprināšanu un pārbauda piekļuvi rezervācijām un sarunām. Izmantojiet platformas ziņas, ja tās ir pieejamas, un nesūtiet paroles, autentifikācijas kodus, karšu datus vai dokumentu kopijas. Testa apmaksai izmantojiet paredzētos testa datus.

## Nodošana un problēmu ziņošana

Apskatiet transportlīdzekli kopā ar otru pusi un fiksējiet esošos bojājumus aktā. Izmantojiet pieejamo ziņošanas pogu aizdomīga satura gadījumā vai rakstiet atbalstam. Moderatori var izskatīt ziņojumus un ierobežot kontus vai satura redzamību.
TEXT],
        'ru' => ['Безопасность', <<<'TEXT'
## Перед бронированием

Проверьте профиль арендодателя, отзывы, место получения и требования к категории прав. Если в объявлении указано страхование, проверьте также франшизу и залог. Отметка о демонстрационной проверке означает прохождение тестового сценария.

## Аккаунт и переписка

Используйте уникальный пароль и проверяйте адрес сайта перед входом. EasyRent подтверждает почту и проверяет доступ к бронированиям и переписке. Общайтесь в сообщениях платформы, где они доступны, и не отправляйте пароли, коды входа, данные карт или копии документов. Для тестовой оплаты используйте предусмотренные тестовые данные.

## Передача и жалобы

Осмотрите транспорт вместе со второй стороной и отметьте существующие повреждения в акте. Если видите подозрительный контент, воспользуйтесь кнопкой жалобы, где она доступна, или напишите в поддержку. Модераторы могут разбирать жалобы и ограничивать аккаунты или видимость материалов.
TEXT],
        'en' => ['Safety', <<<'TEXT'
## Before booking

Check the provider profile, reviews, pickup location and licence requirements. If the listing describes insurance, check the excess and deposit too. A demo verification badge indicates completion of a test scenario.

## Account and messages

Use a unique password and check the site address before signing in. EasyRent verifies email addresses and checks access to bookings and conversations. Use platform messaging where available and avoid sending passwords, sign-in codes, card details or copies of documents. Use the designated test details for test payments.

## Handover and reporting

Inspect the vehicle with the other party and record existing damage in the report. Use the report button where available for suspicious content, or contact support. Moderators can review reports and restrict accounts or content visibility.
TEXT],
    ],
];
