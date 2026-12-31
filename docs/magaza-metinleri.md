# Mağaza metinleri

App Store Connect ve Play Console'a yapıştırılacak metinler. Karakter sınırlarını `mobile/tests/magaza.test.mjs` denetler.
Yalnızca telefonda gerçekten bulunan özellikler yazılıdır; bir özellik eklenince metin de güncellenir. Adımların tamamı
[mağazaya çıkış rehberindedir](magazaya-cikis.md).

- **Ad** Apple'da benzersiz olmalıdır. Doluysa ":" işaretinden sonrasını değiştir. Telefonun ana ekranında "Finance Master" yazar.
- **Kategori:** iki mağazada da Finans / Finance. **Fiyat:** ücretsiz. Uygulama içi satın alma yoktur.

## Ad (iki mağaza, en çok 30 karakter)

```text ad-tr
Finance Master: Bütçe Defteri
```

```text ad-en
Finance Master: Budget Ledger
```

## Alt başlık (Apple, en çok 30 karakter)

```text altbaslik-tr
Gelir, gider ve hedeflerin
```

```text altbaslik-en
Spending, cards and goals
```

## Kısa açıklama (Google, en çok 80 karakter)

```text kisa-tr
Gelirini, giderini, kartlarını, borçlarını ve hedeflerini tek defterde tut.
```

```text kisa-en
Keep your income, spending, cards, debts and goals in one personal ledger.
```

## Açıklama (iki mağaza, en çok 4000 karakter)

```text aciklama-tr
Finance Master, paranın nereye gittiğini görmen için tuttuğun kişisel bir defterdir. Kayıtları sen girersin; uygulama banka hesabına bağlanmaz, para göndermez ve senin adına işlem yapmaz.

GÜNLÜK KAYIT
• Gelir ve giderini birkaç dokunuşla yaz, ara, düzelt; bir harcamayı kategorilere böl, iadesini kaydet.
• Banka SMS'ini yapıştır: tutar, tarih ve işyeri okunur, sen onaylayınca kaydedilir. Uygulama SMS'lerini kendiliğinden okumaz ve bunun için izin istemez.
• Banka ekstreni CSV, Excel ya da PDF olarak seç; satırları gözden geçirip onayla. Kayıtlarını ekstrendeki bakiyeyle karşılaştır.

PLAN
• Kategorilere aylık bütçe koy, ne kadar kaldığını gör.
• Hedefler için para biriktir; istersen her ay kendiliğinden kaydedilsin.
• Kira, fatura ve abonelik gibi düzenli ödemeleri takvimde ve nakit akışında izle.
• Aboneliklerini bir arada gör: sonraki ödeme, zam, ücretsiz denemenin bitişi.
• Harcama planın bugün ne kadar harcayabileceğini, acil durum fonun kaç ay yeteceğini göstersin.
• Kredi kartı dönemlerini, taksitlerini ve ekstre borcunu takip et.
• "Kiram artarsa ne olur?" gibi soruları senaryolarla dene; gerçek kayıtların değişmez.

BORÇ VE VARLIK
• Kredilerinin ödeme planını, kişilerle alacak ve borcunu tut.
• Altın ve döviz birikimini güncel kurla gör.
• Net varlığının aylık geçmişini izle.

ANLAMAK İÇİN
• Önceki dönemle kıyaslı raporlar, kategori dağılımı ve yıl özeti.
• Finansal sağlık puanı ve kendi kayıtlarından çıkan içgörüler.
• Kendi harcamalarına göre kişisel enflasyon.
• Tatil ya da tadilat gibi projelerin toplam maliyeti.
• Altın ve döviz kurları; Borsa İstanbul hisselerinde arama ve borsa kavramları. Uygulamada alım satım yapılmaz.

GİZLİLİK
• Reklam ve izleme kodu yoktur.
• Finansal kayıtların telefona yazılmaz; bağlantı şifrelidir.
• Uygulamayı yüzünle, parmak izinle ya da ekran şifrenle kilitle.
• Hesabını iki adımlı doğrulamayla koru.
• Tutarları tek dokunuşla gizle.
• Bütün verini indir ya da hesabını sil: ikisi de uygulamanın içinde.

Türkçe ve İngilizce. Birden çok para birimi. Kullanmak için ücretsiz bir hesap ve internet bağlantısı gerekir.

Finance Master bir banka, ödeme kuruluşu ya da yatırım danışmanı değildir. Gösterilen kurlar ve hesaplar bilgi içindir, yatırım tavsiyesi değildir.
```

```text aciklama-en
Finance Master is a personal ledger that shows you where your money goes. You enter the records yourself: the app does not connect to your bank, does not send money and never acts on your behalf.

EVERYDAY RECORDS
• Add, search and correct income and expenses in a few taps; split a purchase between categories or record its refund.
• Paste a bank SMS: the amount, date and merchant are read, and saved once you confirm. The app never reads your messages on its own and does not ask for permission to.
• Pick a bank statement as CSV, Excel or PDF, review the rows and confirm. Check your records against the balance on your statement.

PLANNING
• Set monthly budgets by category and see what is left.
• Save towards goals; let it be recorded automatically every month if you like.
• Follow recurring payments such as rent, bills and subscriptions on a calendar and in your cash flow.
• See your subscriptions in one place: next payment, price rises, the end of a free trial.
• Let the spending plan show what you can spend today, and the emergency fund how many months it covers.
• Keep track of credit card periods, instalments and statement balances.
• Try questions like "what if my rent goes up?" with scenarios; your real records never change.

DEBTS AND ASSETS
• Keep loan payment plans, and what you owe or are owed by people.
• See your gold and foreign currency savings at current rates.
• Follow the monthly history of your net worth.

UNDERSTANDING
• Reports compared with the previous period, category breakdowns and a year in review.
• A financial health score and insights drawn from your own records.
• Your personal inflation, based on what you actually buy.
• The total cost of projects such as a holiday or a renovation.
• Gold and currency rates; a search of Borsa Istanbul stocks and an explanation of market terms. Nothing can be bought or sold in the app.

PRIVACY
• No ads and no tracking code.
• Your financial records are not written to the phone; the connection is encrypted.
• Lock the app with your face, fingerprint or screen passcode.
• Protect your account with two-step verification.
• Hide amounts with one tap.
• Download all of your data or delete your account, both inside the app.

Turkish and English. Multiple currencies. A free account and an internet connection are required.

Finance Master is not a bank, a payment institution or an investment adviser. Rates and calculations are for information only and are not investment advice.
```

## Anahtar kelimeler (Apple, en çok 100 bayt; Türkçe harfler 2 bayt sayılır)

```text anahtar-tr
bütçe,gider,harcama,takip,para,kredi kartı,taksit,borç,altın,döviz,fatura,birikim,abonelik
```

```text anahtar-en
expense,tracker,money,savings,debt,loan,installments,bills,cash flow,net worth,gold,currency
```

## Tanıtım metni (Apple, en çok 170 karakter)

```text tanitim-tr
Kayıtlarını sen gir, gerisini defter toplasın: bütçe, kart ve taksit, hedef, borç, net varlık. Reklam yok, izleme yok.
```

```text tanitim-en
You enter the records, the ledger adds them up: budgets, cards and instalments, goals, debts and net worth. No ads, no tracking.
```

## Sürüm notu (Google, en çok 500 karakter; Apple ilk sürümde istemez)

```text surum-tr
İlk sürüm.
```

```text surum-en
First release.
```

## İnceleme notu (yalnızca İngilizce; Apple'da en çok 4000 bayt)

Google'da aynı metin "App access" bölümüne girer. `<…>` yerleri mağazada doldurulur; hesap bilgisi depoya yazılmaz.

```text inceleme-en
WHAT IT IS
Finance Master is a personal bookkeeping app. Users type in their own income and expenses and see budgets, reports and plans. It is a record-keeping tool, comparable to a spreadsheet.

WHAT IT DOES NOT DO
- No bank connection, no payments, no money transfers, no lending, no trading, no brokerage.
- "Make a transfer" only records a move between two accounts the user typed in. No real money moves.
- No investment advice. Exchange and gold rates are shown for information only.
- "Stocks" is a searchable list of company codes and names. The app shows no stock prices and no buy or sell function; "Open chart" opens TradingView's public web page outside the app.
- The financial health score, insights and spending plan are fixed calculations on the user's own records. No AI service is used.
- No in-app purchases, no ads, no analytics or tracking SDKs.

SIGNING IN
Email: <review account email>
Password: <review account password>
The account already contains sample records. Two-step verification is off.

WHERE THINGS ARE
- New entry: the round + button on every tab.
- Language (Turkish/English), app lock and hiding amounts: Menu > Settings.
- Profile, password, photo and two-step verification: Menu > Settings > Profile and security.
- Account deletion: Menu > Settings > Your data and account > I want to delete my account. There is a waiting period of <7> days, during which the user can log in and cancel.
- Deletion can also be started on the web: https://<server>/hesap-silme

PERMISSIONS
- Face ID / fingerprint: only for the optional app lock. The check is done by the operating system; the app receives only success or failure.
- Notifications: optional, asked for only when the user turns them on in Settings. They contain no amounts or names.
- "From SMS": the user pastes a message by hand. The app has no SMS permission.
- Photo and statement files: chosen one at a time in the system file picker. The app has no photo library, camera or storage permission.
```

## Apple'a göndermeden önce sorulacak soru

Para yönetimi uygulamaları için kural (App Review Guidelines 3.2.1 viii), uygulamayı hizmeti veren finans kurumunun
göndermesini ister. Bu uygulama finans hizmeti vermez, ama kuralın metni bunu açıkça ayırmaz. Geliştirici hesabı açılınca
[App Review'a](https://developer.apple.com/contact/app-store/) sor; yanıtı sakla.

```text soru-en
Hello,

I am an individual developer preparing my first submission and would like to confirm how guideline 3.2.1(viii) applies.

My app, Finance Master, is a personal bookkeeping tool. Users type in their own income and expenses; the app shows budgets, reports, instalment plans and reminders. It does not connect to bank accounts, hold or move money, offer loans, trade, or give investment advice. Exchange and gold rates are displayed for information only. There are no ads or in-app purchases.

Does 3.2.1(viii) apply to a record-keeping app like this, or may it be submitted from an individual developer account?

Thank you.
```
