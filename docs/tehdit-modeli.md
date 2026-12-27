# Tehdit Modeli

Bu belge FinanceMaster'ın neyi koruduğunu, kime karşı koruduğunu, bugün
hangi önlemlerin yerinde olduğunu (kod ve test karşılıklarıyla) ve hangi
risklerin bilerek açık bırakıldığını anlatır. Yöntem STRIDE'dır:

- **S**poofing: kimlik taklidi
- **T**ampering: verinin kurcalanması
- **R**epudiation: inkâr
- **I**nformation disclosure: bilgi sızması
- **D**enial of service: hizmet engelleme
- **E**levation of privilege: yetki yükseltme

Son gözden geçirme: 2026-12. Mimari kararlar için bkz. [ADR'ler](adr/README.md).

---

## 1. Kapsam ve varlıklar

| Varlık | Neden değerli? |
|--------|----------------|
| Finansal kayıtlar (işlemler, hesaplar, transferler, bütçeler, hedefler) | Kişisel ve gizli; değiştirilirse kullanıcı yanlış karar verir |
| Kimlik bilgileri (parola özeti, oturum çerezi, API token'ı) | Ele geçirilirse hesabın tamamı ele geçer |
| E-posta adresi | Hesabın kurtarma kanalı; kişisel veri |
| Dışa aktarma dosyası | Bütün finansal geçmiş tek dosyada; indirildikten sonra kullanıcının sorumluluğunda |
| Denetim kaydı | Kim neyi değiştirdi sorusunun tek cevabı |
| Yedekler ve yedek gizli anahtarı | Bütün veritabanı tek dosyada; çoğu zaman sunucu dışına kopyalanır |
| Sunucu kaynakları (CPU, bellek, veritabanı, e-posta kotası) | Tükenirse hizmet durur ya da kötüye kullanılır |

Kapsam dışı: barındırma altyapısı (işletim sistemi, ağ, veritabanı sunucusu
sertleştirmesi), kullanıcının kendi cihazının güvenliği.

## 2. Aktörler

| Aktör | Yetenek |
|-------|---------|
| **Anonim ziyaretçi** | Herkese açık uç noktalar: giriş, kayıt, e-posta onayı, demo |
| **Kayıtlı kullanıcı (meraklı ya da kötü niyetli)** | Kendi oturumuyla bütün API'yi çağırabilir; başka kullanıcının verisine ulaşmaya çalışabilir |
| **Demo ziyaretçisi** | Geçici hesapla API'yi çağırabilir; demo altyapısını kötüye kullanmaya çalışabilir |
| **Oturumu çalan saldırgan** | Kullanıcının açık oturumunu ya da token'ını ele geçirmiş |
| **Kötü niyetli site** | Kullanıcının tarayıcısında, başka bir sekmede çalışır (CSRF, tıklama kaçırma) |
| **Ele geçirilmiş bağımlılık** | npm/composer paketi içinden kod çalıştırır |
| **Yedek deposuna erişen** | Yedek dosyalarını okuyabilir, değiştirebilir ya da silebilir; sunucuya erişimi yok |

## 3. Güven sınırları

```
 Tarayıcı (Blade ya da SPA)        Laravel                        Veritabanı / E-posta
 ┌──────────────────────┐  HTTPS   ┌─────────────────────────┐    ┌───────────────┐
 │ HttpOnly oturum      │ ───────► │ CORS → güvenlik başlığı │──► │ MySQL         │
 │ çerezi + XSRF-TOKEN  │  ①       │ → kimlik → hız sınırı   │ ③  │ (para, oturum,│
 │                      │ ◄─────── │ → yetki (Policy)        │    │  denetim)     │
 └──────────────────────┘          │ → doğrulama → Action    │──► │ SMTP          │
        ▲                          └─────────────────────────┘ ④  └───────────────┘
        │ ② e-postadaki bağlantı       ▲      ▲      │
        └── kullanıcının e-posta       │ ⑥    │ ⑤    │ ⑦
            kutusu            Mobil uygulama  │   HIBP, Trunçgil, TCMB,
                              (Bearer         │   EVDS, OpenFIGI
                              belirteç)       │   Expo (bildirim)
                                     CSV/Excel/PDF ekstre
```

1. Tarayıcı ↔ API: bütün girdiler güvenilmez.
2. E-posta bağlantısı: başka cihazda, oturumsuz açılabilir.
3. API ↔ veritabanı: tek uygulama kullanıcısı; yetki uygulamada uygulanır.
4. API → e-posta: dışarıya ileti gönderen tek kanal.
5. Yüklenen ekstre dosyası: içeriği tamamen kullanıcı kontrolünde.
6. Mobil uygulama ↔ API: çerez yok, Bearer belirteç; girdiler tarayıcıdaki gibi güvenilmez.
7. API → dış kaynaklar: yalnızca parola özetinin ilk 5 karakteri (HIBP) ve herkese açık veri istekleri
   gider, finansal veri gitmez. Anlık bildirim açıksa Expo'ya telefonun adresi ve bildirimin türü gider.
   Gelen yanıt güvenilmez.

## 4. STRIDE analizi

### 4.1 Kimlik doğrulama ve oturum

| Tehdit | Önlem (yerinde) | Kanıt |
|--------|-----------------|-------|
| **S** Sızmış ya da çok yaygın parolayla hesap açmak | Kayıt, parola değiştirme ve sıfırlamada Have I Been Pwned denetimi (k-anonimlik: SHA-1 özetinin yalnızca ilk 5 karakteri gönderilir); servis 3 sn içinde yanıt vermezse parola kabul edilir ve hata günlüğe yazılır | `PasswordPolicyTest` (11 test) |
| **S** Parola deneme (brute force) | `POST /login`: (adres + IP) başına 5/dk ve IP başına 20/dk; `POST /register` 10/dk; hatalı girişte "e-posta veya şifre hatalı" (hangisinin yanlış olduğu söylenmez) | `TwoFactorTest::test_login_is_limited_per_account_and_per_ip` |
| **S** Tek hesabın çok sayıda IP'den denenmesi | Hesap başına (adresin SHA-256'sı) saatte 30 başarısız deneme; hak doğrulamadan önce atomik ayrılır, başarılı girişte geri verilir; 10. başarısız denemede sahibine bir kez e-posta (`FAILED_LOGINS`). Var olmayan adres de aynı sayılır | `IdentityPrivacyTest::test_one_account_cannot_be_guessed_from_many_ips`, `test_account_limit_does_not_reveal_whether_the_address_exists`, `test_successful_logins_do_not_use_up_the_account_limit`, `test_repeated_failed_logins_warn_the_owner_once` |
| **I** Yanıt süresinden hesabın varlığını anlamak | Kayıtlı olmayan adres için de bir şifre özeti denetlenir (önbellekteki sahte özet, aynı sürücü ve maliyet) | `IdentityPrivacyTest::test_unknown_email_still_costs_a_password_hash_check` |
| **S** Sızmış ya da oltalanmış parolayla giriş | İsteğe bağlı TOTP iki adımlı doğrulama; anahtar `APP_KEY` ile şifreli, kod tekrar kullanılamaz, doğrulama belirteci 5 dk ve 5 deneme | ADR 0014, `TwoFactorTest` (28 test), `TotpTest` |
| **S** Parolayı bilen birinin yeni belirteçlerle 6 haneli kodu taraması | Hesap başına 15 dakikada 10 yanlış kod; sonra 429 ve sahibine e-posta (`TWO_FACTOR_LOCKED`); doğru kod sayacı sıfırlar | `IdentityPrivacyTest::test_two_factor_guessing_locks_the_account_temporarily` |
| **S** İki adımlı doğrulama açılır ya da kapatılırken içeride kalan saldırgan | İkisinde de isteği yapan cihaz dışındaki bütün API belirteçleri ve oturumlar kapanır | `IdentityPrivacyTest::test_enabling_two_factor_ends_other_sessions` |
| **S** Ele geçirilmiş oturumla mevcut şifreyi tahmin etmek | "Mevcut şifre" isteyen bütün uçlar (`CurrentPassword` kuralı) ortak sayaç kullanır: 15 dakikada 5 yanlış şifrede bütün oturumlar kapanır, denetim kaydı yazılır, sahibine e-posta (`PASSWORD_GUESSING`) | `IdentityPrivacyTest::test_guessing_the_current_password_ends_every_session` |
| **S** Kurtarma kodlarının çalınması | Yalnızca bir kez gösterilir; veritabanında SHA-256 özeti, şifreli; kullanılınca silinir ve kullanıcı e-postayla uyarılır | `TwoFactorTest::test_recovery_code_logs_in_once_and_warns_user` |
| **S** Parola sıfırlama bağlantısının ele geçirilmesi | Belirteç bcrypt özeti, 60 dk, tek kullanımlık; sayfa belirteci adres çubuğundan siler, `no-referrer`; sıfırlama oturum açmaz ve 2FA'yı kapatmaz | ADR 0013, `PasswordResetTest` (20 test) |
| **I** Parola sıfırlamayla hesap keşfi | Kayıtlı/kayıtsız adrese aynı yanıt; bağlantı kuyrukta hazırlanır (süre farkı yok); hatalı belirteç ile kayıtsız adres aynı hatayı alır | `PasswordResetTest::test_response_does_not_reveal_whether_account_exists` |
| **R** "Şifremi ben değiştirmedim" | Parola değişikliği/sıfırlaması, 2FA açma/kapama, kurtarma kodu kullanımı denetim kaydına yazılır ve kullanıcıya e-posta gider | `AccountSecurityNotification` |
| **S** Oturum çerezinin XSS ile çalınması | Çerez `HttpOnly`; ön yüz token saklamaz | ADR 0007 |
| **S** Çalınan ya da yedeği açılan telefondan belirtecin alınması | iOS Anahtar Zinciri / Android Keystore; yedeğe ve başka cihaza taşınmaz; belirteç 30 günde biter, çıkışta silinir | [ADR 0082](adr/0082-mobil-uygulama.md) |
| **I** Kilidi açık telefonu eline alanın kayıtları görmesi | İsteğe bağlı uygulama kilidi: açılışta ve bir dakikadan uzun arkada kalınca yüz, parmak izi ya da ekran şifresi; arkadayken ekran örtülür; kapatmak da doğrulama ister | ADR 0083, `mobile/tests/hesap.test.mjs` |
| **I** Anlık bildirimden finansal bilgi sızması (kilit ekranı, Expo, Apple, Google) | İletide yalnızca bildirimin türü vardır; tutar, hesap, kategori ve kişi adı yoktur | ADR 0083, `PushNotificationTest` |
| **I** Çıkış yapılmış ya da başkasına geçmiş telefona bildirim gitmesi | Adres oturum satırına bağlıdır, oturumla birlikte silinir; aynı telefonda yeni hesap adresi devralır; süresi dolmuş oturuma gönderilmez | `PushNotificationTest` |
| **S** Oturum sabitleme | Girişte oturum kimliği yenilenir | `ApiAuthController::authenticatedResponse` |
| **S** CSRF (başka siteden istek) | Sanctum stateful + `XSRF-TOKEN`; `SameSite=Lax`; CORS yalnızca `CORS_ALLOWED_ORIGINS` | `SecurityHeadersTest::test_cors_allows_only_configured_origins` |
| **S** Çalınan oturumla hesabın kalıcı ele geçirilmesi | E-posta değişikliği parola + yeni adres doğrulaması ister, eski adres bilgilendirilir; onayda bütün oturum ve token'lar silinir | `EmailChangeTest` (16 test) |
| **S** E-posta değişikliğiyle başkasına oltalama postası göndermek | Doğrulama postası kullanıcı metni (adı bile) içermez; bir adrese 24 saatte en çok 3 bağlantı gider | `IdentityPrivacyTest::test_email_change_mail_has_a_fixed_greeting`, `test_one_address_receives_a_limited_number_of_change_links` |
| **S** Parola değiştikten sonra eski oturumların sürmesi | API token'ları silinir; öteki cihazların oturum satırları hemen silinir (`SESSION_DRIVER=database`; ADR 0049) | `PasswordAndProfileTest` |
| **I** Parolanın ya da tek kullanımlık kodun sızması | Bcrypt (12 tur); giriş/kayıt/parola/iki adımlı doğrulama/e-posta onayı/SMS gövdeleri tamamen `[REDACTED]` | `ApiLoggingTest` |
| **I** Günlükte kişisel veri (ad, e-posta, arama metni, kural deseni) | API günlüğü tam adresi ve gövdeyi yazmaz: alan adları kalır, değer yalnızca kişisel olmayan alanlarda (sayfa, tür, para birimi, kimlik numarası) ve kısa kod biçimindeyse yazılır. Yavaş sorgu günlüğü bağlı değerleri yazmaz | `IdentityPrivacyTest::test_api_log_keeps_field_names_but_not_personal_values`, `ApiLoggingTest::test_query_string_values_are_not_logged_but_page_size_is`, `test_free_text_in_an_allowed_field_is_still_redacted`, `IdentityPrivacyTest::test_slow_query_log_does_not_contain_bound_values` |
| **I** Profil fotoğrafındaki konum ve cihaz bilgisi | Yüklemede EXIF/XMP/IPTC, yorum ve PNG metin parçaları atılır (yeniden kodlamadan, bölüm bölüm); yalnızca yön bilgisi korunur; bozuk dosya reddedilir | `ImageMetadataTest`, `IdentityPrivacyTest::test_uploaded_photo_loses_its_location_metadata`, `test_unreadable_photo_is_rejected_and_not_stored` |

### 4.2 Yetkilendirme (yatay yetki yükseltme, IDOR)

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **E** Başka kullanıcının kaydını kimlikle okumak/değiştirmek | Her model için Policy (`OwnedResourcePolicy`); sorgular `user_id` ile süzülür; başkasının kaydı için 404/403 | `tests/Feature/Security/AuthorizationTest.php` |
| **E** Başkasının hesabına işlem/transfer/içe aktarma yazmak | `ownActiveAccount` doğrulama kuralı; transferde sahiplik kilit altında yeniden denetlenir | `TransferApiTest`, `ImportTest::test_cannot_import_into_someone_elses_account` |
| **E** Ortak (varsayılan) kategori üzerinden başkasının harcamasını görmek | Bütçe toplamları her zaman `user_id` ile süzülür | `BudgetIntegrityTest`, `BudgetListTest` |
| **T** İstekle başkasının bütçe dönemini değiştirmek, kuralı toplu atamayla yazmak | Kullanıcı yalnızca oturumdan alınır; kural `$fillable` dışındadır ve tek eylemden (`ChangeBudgetPeriod`) değişir | ADR 0039, `BudgetPeriodTest::test_request_cannot_name_another_user`, `test_rule_is_not_mass_assignable` |
| **T** Başkasının devir kuralını değiştirmek ya da istekle başka kullanıcı ve kategori göstermek | Bütçe yalnızca oturumdaki kullanıcıyla aranır (yoksa 404) ve politika denetler; kategori ve para birimi istekten değil bütçeden alınır, kural toplu atamaya kapalıdır | ADR 0041, `BudgetRolloverTest::test_other_users_budget_looks_missing`, `test_request_cannot_name_another_user_or_category`, `test_rule_on_a_shared_category_does_not_affect_another_user` |
| **I/T** Başkasının portföy kaydını okumak ya da değiştirmek, alışı başkasının hesabına yazmak | Kayıt yalnızca oturumdaki kullanıcıyla aranır (yoksa 404) ve politika denetler; hesap sahiplik, tür ve para birimiyle doğrulanır, kilit altında yeniden bakılır | ADR 0040, `PortfolioPageTest::test_other_users_records_look_missing`, `test_only_own_open_tl_accounts_can_be_linked`, `test_request_cannot_name_another_user_or_transfer` |
| **E** Toplu atama ile korumalı alan yazmak (`is_demo`, `user_id`, `email_verified_at`) | `$fillable` beyaz listesi; korumalı alanlar yalnızca `forceFill` ile kodda yazılır | `DemoModeTest::test_demo_flag_cannot_be_set_through_registration` |
| **E** Başka kullanıcının e-posta onay bağlantısını kullanmak | Belirteç yalnızca kendi kaydını bulur; özeti saklanır | `EmailChangeTest` |
| **E** Başka kullanıcının idempotency yanıtını tekrar oynatmak | Anahtarlar kullanıcıya özel | `IdempotencyTest::test_keys_are_scoped_per_user` |
| **E** Başkasının kategori kuralını görmek, değiştirmek, uygulamak ya da kuralla başkasının kayıtlarını değiştirmek | Kurallar `user_id` ile bulunur (yoksa 404); hesap ve kategori sahiplik kuralıyla doğrulanır; uygulama yalnızca kural sahibinin kayıtlarını tarar ve kilitlediği kayıtları `user_id` ile yeniden süzer; öneri ucunda başkasının hesabı yok sayılır | `TransactionRuleTest::test_rules_of_another_user_are_invisible`, `test_apply_skips_installments_and_other_users_transactions`, `test_suggestion_prefers_rules_and_ignores_foreign_accounts` |
| **E** Başkasının hesabına SMS'le kayıt yazmak ya da öğrenilmiş SMS biçimini görmek/silmek | Hesap istekte `ownActiveAccount`, eylemde kullanıcının etkin hesaplarıyla iki kez denetlenir; kategori kendi ya da ortak olmalı; kalıplar `user_id` ile bulunur (yoksa 404); önizleme kart son dört hanesini yalnızca kullanıcının hesaplarında arar | ADR 0021, `SmsCaptureTest::test_cannot_use_another_users_account_or_category`, `test_patterns_are_listed_and_deleted_per_user` |
| **E** Başkasının taksit planını görmek, kapatmak, silmek ya da başkasının kartına taksit yazmak | Planlar `user_id` ile bulunur (yoksa 404); kart `ownActiveAccount` + `credit_card` kuralıyla doğrulanır ve kayıtta kilit altında yeniden denetlenir; kategori kendi ya da ortak olmalı | `CreditCardTest::test_plans_of_another_user_are_invisible`, `test_cannot_use_someone_elses_card_or_category` |

### 4.3 Finansal bütünlük

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **T** Yuvarlama hatası, birim karışması | Tamsayı alt birim + `Money`; farklı birim işlemi istisna | ADR 0001, `MoneyTest` |
| **T** Çift tıklama/yeniden denemeyle çift kayıt | `Idempotency-Key` | ADR 0004 |
| **T** Yarıda kalan işlemle tutarsız veri | Para yazan her işlem tek DB işleminde; denetim ve uyarı aynı işlemde | `RecoveryTest::test_failed_transfer_rolls_back_completely` |
| **T** Eşzamanlı transferde kilitlenme/yarış | Kimlik sırasıyla `FOR UPDATE` | ADR 0003 |
| **T** Tekrarlayan işlemin iki kez yazılması | (kural, tarih) tekil dizini + kural kilidi | ADR 0008 |
| **T** Toplu kural uygulamasının yarım kalması ya da denetimsiz değişiklik | Tek DB işlemi; kural ve kayıtlar kilitlenir, kilit altında yeniden denetlenir; her kayıt için önce/sonra denetim satırı; bir seferde en çok 500 kayıt, `throttle:10,1` | ADR 0019, `TransactionRuleTest::test_apply_writes_one_audit_row_per_transaction_with_before_and_after` |
| **T** Zamanlayıcıyla geleceğin taksitlerini erken yazmak | `finance:post-installments --date` yalnızca geçmiş ya da bugünkü, geçerli bir günü kabul eder; taşan günler (2026-02-30) reddedilir. Kartın hâlâ plan sahibine ait olduğu kilit altında denetlenir | `CreditCardTest::test_scheduler_refuses_future_or_malformed_dates`, `test_scheduler_skips_a_plan_whose_card_no_longer_belongs_to_its_owner` |
| **T** Aynı SMS'i iki kez kaydetmek; SMS'le girilen harcamanın ekstreden yeniden gelmesi | Kullanıcıya özel HMAC izi, (kullanıcı, iz) tekil dizini + ön denetim; kayıt tek DB işleminde, `Idempotency-Key` zorunlu (428); içe aktarma `source = sms` kayıtları ±1 gün içinde tekrar sayar | ADR 0021, `SmsCaptureTest::test_same_sms_cannot_be_recorded_twice`, `test_commit_requires_an_idempotency_key_and_replays_safely`, `test_statement_import_recognises_an_sms_record_one_day_apart` |
| **T** İstemcinin SMS sınıfını ya da tutarını değiştirerek yanlış kayıt yazdırması | Kayıtta her SMS sunucuda yeniden çözümlenir; iptal SMS'i yalnızca ters kayıt (ADR 0071), diğerleri yalnızca kayıt olabilir; tutar hesabın biriminde olmalı | ADR 0021, `SmsCaptureTest::test_reversal_keeps_the_purchase_and_writes_a_linked_negative_expense`, `test_foreign_currency_needs_an_amount_in_the_account_currency` |
| **T** Eşzamanlı giderlerle bütçe uyarısını kaçırtmak | Bütçe satırı kilitlenir; MySQL READ COMMITTED: kilitten sonraki toplam commit edilmiş giderleri görür | ADR 0005, `BudgetConcurrencyTest`, `FinancialIntegrityTest::test_mysql_connections_read_committed_rows_after_a_lock` |
| **R/T** Bütçe dönemini değiştirip eski toplamları ya da uyarıları iz bırakmadan oynatmak | Kullanıcı satırı kilitlenir, kural kilitli satırdan okunur; her değişiklik `budget.period` olarak denetim kaydına yazılır; dakikada 20 istek | ADR 0039, `BudgetPeriodTest::test_changes_lock_the_user_row_first`, `test_changes_are_rate_limited` |
| **R/T** Devir kuralıyla bütçe sınırını ve uyarıları iz bırakmadan oynatmak | Kullanıcı satırı kilitlenir; her değişiklik `budget.rollover` olarak denetim kaydına yazılır; dakikada 20 istek | ADR 0041, `BudgetRolloverTest::test_changes_lock_the_user_and_are_rate_limited`, `test_form_sets_changes_and_removes_the_rule` |
| **I** Taksit denemesinde başkasının kartını seçmek ya da tutarı adresten, günlükten okumak | Kart yalnızca kullanıcının etkin kredi kartlarından seçilir ve her açılışta yeniden aranır; tutar adreste taşınmaz, gizlilik modunda formda da gösterilmez; dakikada 60 istek | ADR 0042, `InstallmentTrialTest::test_stored_trial_never_reaches_another_users_card`, `test_save_link_fills_the_real_form_without_the_amount_in_the_url`, `test_privacy_mode_hides_amounts_and_chart` |
| **T** Kredi taksitini ya da elden borcu iki kez ödetmek, bağlı transferi tek başına silmek | (kredi, taksit no) tekildir; hesap ve kredi satırı kilitlenir; kalandan fazlası reddedilir; bağlı kayıtlar 409 döner ve veritabanında `RESTRICT`tir | ADR 0043, `DebtConcurrencyTest::test_the_same_installment_is_posted_once`, `test_a_debt_is_not_repaid_twice`, `DebtPagesTest::test_linked_records_cannot_be_changed_alone` |
| **I** Başkasının borcunu görmek, borçlu kişinin adını günlükten, bildirimden ya da ekrandan okumak | Kayıtlar sahibe göre aranır, yabancı kayıt 404'tür; ad transfer açıklamasına ve uygulama içi bildirime yazılmaz, gizlilik modunda gizlenir; deneme tutarları adreste taşınmaz | ADR 0043, `DebtPagesTest::test_other_users_records_look_missing`, `test_reminders_cover_loans_and_people`, `test_privacy_mode_hides_names_and_amounts` |
| **T** Aynı altını eşzamanlı iki kez satıp hesaba fazladan para yazmak; portföye bağlı transferi tek başına silmek | Hesap ve kullanıcı satırı kilitlenir, defter baştan yürütülür; bağlı transfer 409 ile ve `RESTRICT` kısıtıyla korunur; kayıt ile transferi tek işlemde değişir ve denetim kaydına girer | ADR 0040, `PortfolioConcurrencyTest::test_two_sales_of_the_same_gold_leave_one`, `PortfolioPageTest::test_linked_transfer_cannot_be_deleted_alone` |
| **T** Taksit işlemini elle silip ya da tutarını değiştirip plan toplamını ve ekstreyi bozmak | Tutar, tarih, tür ve hesap kilitli; tek başına silme yok (`409 installment_managed`), değişiklik kilitli taze satırda denetlenir | ADR 0018, `FinancialIntegrityTest::test_installment_transaction_cannot_be_deleted_directly`, `test_installment_transaction_amount_date_type_and_account_are_locked` |
| **T** Zamanlayıcıyla geleceğin tekrarlarını erken yazmak | `finance:generate-recurring --date` yalnızca geçmiş ya da bugünkü, geçerli bir günü kabul eder | ADR 0008, `FinancialIntegrityTest::test_generate_recurring_rejects_future_and_invalid_dates` |
| **T** Yarıda kalan anahtarı başka gövdeli istekle devralmak | Devir yalnızca 10 dakikadan eski, tamamlanmamış ve gövde özeti aynı anahtarda, koşullu UPDATE ile tek isteğe | ADR 0004, `FinancialIntegrityTest::test_stale_key_is_not_handed_to_a_different_request`, `test_stale_in_progress_key_can_be_taken_over` |
| **D** Çok sayıda kural ya da uç takvim ayıyla takvimi/tahmini yavaşlatmak | Kullanıcı başına en çok 300 tekrar kuralı (kullanıcı kilidi altında sayılır); takvim ayı bugünden ±5 yıl | ADR 0008, `FinancialIntegrityTest::test_recurring_rules_are_limited_per_user`, `test_calendar_month_is_bounded` |
| **D** Çok sayıda taksit planıyla özet/takvim/tahmini yavaşlatmak | Kullanıcı başına en çok 300 aktif plan; kart dönem toplamları kart sayısından bağımsız iki sorguda | ADR 0018, `CreditCardTest::test_active_plans_are_limited_per_user` |
| **T** Taksidin iki kez yazılması ya da toplamın kayması | (plan, taksit no) tekil dizini + plan kilidi; kuruş bölüşümünde artan ilk taksite eklenir, toplam her zaman tutara eşit | ADR 0018, `InstallmentScheduleTest`, `CreditCardTest` |
| **R** "Bu kaydı ben değiştirmedim" | Yalnızca eklenebilir denetim kaydı (önce/sonra, istek kimliği, IP) | ADR 0006 |
| **E** İçe aktarma Action'ını istek doğrulaması olmadan (başka bir çağırandan) başkasının hesabına ya da kategorisine, arşivli hesaba yazdırmak | Action hesabı kullanıcı + etkin koşuluyla paylaşımlı kilitle okur, kategorileri tek sorguda denetler; tutar pozitif, tür gelir/gider olmalı | ADR 0009, `AutoEntryTest::test_bulk_import_still_rejects_foreign_categories_and_archived_accounts` |
| **T** Toplu içe aktarmanın denetim kaydı ya da bütçe uyarısı bırakmaması | Her satıra `transaction.created` denetim kaydı (toplu yazılır); etkilenen bütçeler bir kez, kimlik sırasıyla kilitlenip eşik kararından geçer | ADR 0009, `AutoEntryTest::test_bulk_import_writes_audit_rows_and_one_alert_per_budget` |
| **T** SMS iptalinin kullanıcının onayladığı değil, arada girilen başka bir harcamayı geri alması | İptal kalemi önizlemedeki harcamanın kimliğini taşır; sunucu yine kullanıcı, hesap, tutar, taksitsizlik ve süre kurallarıyla denetler | ADR 0021, `AutoEntryTest::test_reversal_targets_the_purchase_the_user_confirmed`, `test_reversal_target_must_be_a_matching_purchase_of_the_user` |
| **T** Hesaplar arası transferin ekstreden ikinci kez gider/gelir olarak girmesi | Önizleme hesabın aynı gün ve tutardaki transferini tekrar sayar (`duplicate_reason: transfer`) | ADR 0009, `AutoEntryTest::test_statement_rows_matching_own_transfers_are_duplicates` |

### 4.4 Güvenilmeyen girdi ve kaynak tüketimi

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **D** Çok sayıda kural ya da kalıpla içe aktarmayı yavaşlatmak | Kullanıcı başına 200 kural, kalıp 100 karakter; düzenli ifade yok (ReDoS yok); kelime dizinli eşleştirme, satır başına maliyet kural sayısıyla büyümez | ADR 0019, `TransactionRuleTest::test_rule_count_is_limited_per_user` |
| **D** Bozuk/kötü niyetli CSV ile CPU/bellek tüketimi | 2 MB, ikili dosya reddi, kayıt başına 4096 bayt, 50 sütun, 2000 satır; doğrusal ayrıştırma | ADR 0009, `ImportTest` |
| **D** PDF sıkıştırma bombası (küçük dosya, yüzlerce MB'a açılan akışlar) | Kütüphaneden önce bütün zlib akışlarının açılmış boyutu belleğe yazılmadan sayılır (toplam 48 MB, en çok 3000 akış); bütçenin ölçemediği LZW/RunLength ve ASCII85/Hex zincirleri reddedilir; akış başına 8 MB | ADR 0020, `PdfImportTest::test_compression_bomb_is_rejected_before_parsing`, `test_filters_the_bomb_budget_cannot_measure_are_rejected` |
| **D** Kötü niyetli PDF yapısıyla CPU/bellek tüketimi | 4 MB, 50 sayfa, 100 000 metin parçası, iç içe derinlik 64, hücre başına 1024 bayt (karesel kopyalama yok), 50 sütun; şifreli PDF reddedilir; biçim uzantıdan değil içerikten anlaşılır | ADR 0020, `PdfImportTest` |
| **D** Kötü niyetli PDF'in web sürecini tüketmesi ya da dosya okuması | Ayrı süreç: 128 MB bellek, 20 sn, yalnızca izinli klasörler (`open_basedir`); bütün kullanıcılar için aynı anda en çok 2 ayrıştırma | ADR 0031, `PdfImportTest` |
| **D/I** Kötü niyetli Excel: sıkıştırma bombası, XXE, paket dışını gösteren bağlantı | Parça başına 16 MB, 500 parça, 200 000 ortak metin; DOCTYPE ve dış bağlantı reddedilir | ADR 0030, `XlsxImportTest::test_doctype_xxe_and_entity_expansion_are_rejected`, `test_relationships_cannot_point_outside_the_package`, `test_compression_bombs_and_oversized_packages_are_rejected` |
| **T** İndirilen CSV'de açıklamanın Excel'de formül olarak çalışması | Formül başlatan karakterle başlayan metnin önüne kesme işareti konur; Excel dosyasında metin hücresidir | ADR 0029, `TransactionExportTest::test_formula_injection_is_neutralised_in_csv_and_inert_in_xlsx` |
| **T** Hatalı kodun ya da elle SQL'in bozuk transfer, bölme ya da borç kaydı bırakması | Veritabanı kısıtları; satırlar arası kuralları `finance:ledger:check` salt okunur denetler | ADR 0070, ADR 0071, `CheckLedgerTest::test_each_broken_rule_is_reported_and_left_as_is` |
| **I** Banka SMS'indeki kişisel verinin (kart parçası, ad, bakiye) saklanması ya da doğrulama kodunun bir yere yazılması | SMS metni saklanmaz: veritabanında yalnızca `APP_KEY`'den kullanıcıya özel türetilen anahtarla HMAC izi ve biçimin HMAC'i; `/sms*` istek gövdeleri günlükte `[REDACTED]`; OTP SMS'i önizlemede içeriksiz reddedilir, kayıtta 422 | ADR 0021, `SmsCaptureTest::test_sms_text_is_not_stored_in_receipts_or_patterns`, `test_otp_is_rejected_and_nothing_of_it_is_returned`, `ApiLoggingTest::test_sms_bodies_are_never_logged` |
| **D** Düşmanca SMS metniyle CPU tüketimi | SMS en çok 1000 karakter, istekte en çok 50; tek geçişli sözcükleyici, düzenli ifade yalnızca kelime içinde; geçersiz UTF-8 ve kontrol karakteri reddedilir; önizleme 30/dk, kayıt 10/dk | ADR 0021, `SmsParserTest::test_random_and_hostile_input_never_throws_and_stays_fast`, `SmsCaptureTest::test_request_limits` |
| **I** Ekstredeki kişisel bilgilerin (kart no, adres) saklanması | Ekstre kalıcı saklanmaz: ayrıştırma süreci için yalnızca sahibinin okuyabildiği (0600) geçici dosya yazılır, iş bitince silinir, kalan olursa zamanlayıcı temizler (ADR 0031); yanıtta yalnızca tarihli satırlar ve özet tutarlar döner; öğrenilen şablonda yalnızca sütun adları ve eşleme saklanır, başkası göremez; başlıksız dosyanın uydurma ya da veri gibi görünen başlıkları (ekstre satırı) şablon olmaz | ADR 0020, `StatementTemplateTest::test_templates_are_private_to_their_owner`, `AutoEntryTest::test_headerless_file_keeps_its_first_row_and_is_not_learned_as_a_template` |
| **T** Yüklenen dosyayla kod çalıştırma | Ekstre web'den erişilemeyen geçici klasörde durur ve silinir (`ImportTempFilesTest::test_directory_and_files_are_private_to_the_owner`); profil fotoğrafı `image|mimes:jpg,jpeg,png|max:2048`, rastgele adla saklanır | `UpdateProfilePhotoRequest` |
| **D** API'ye istek yağdırma | Genel sınır: oturumlu 120/dk (kullanıcı), oturumsuz 30/dk (IP); uç nokta başına ek sınırlar | `AppServiceProvider` |
| **D** Bir harcamaya binlerce iade bağlayıp her düzenlemeyi ağırlaştırmak | Harcama başına en çok 50 ters kayıt | ADR 0071, `RefundTest::test_one_purchase_takes_a_limited_number_of_refunds` |
| **D** SMS kaydında `as_of` 0 göndererek bütün geçmişi okutmak | Yalnızca kalemlerin hesabı, günü ve tutarı okunur | `SmsCaptureTest::test_a_zero_as_of_reads_only_the_matching_records` |
| **D** Bütçe listesinde N+1 sorgu | Durumlar tek toplam sorgusunda | `BudgetListTest` |
| **D** Bir ucun hız sınırının başka bir uca taşması (meşru kullanıcının kilitlenmesi) | Her sayısal sınırın kendi öneki var (`throttle:N,M,önek`); önek yoksa Laravel sayacı yalnızca IP'ye ya da kullanıcıya bağlar | `RateLimitIsolationTest` (öneksiz sınır bulursa kalır) |
| **D** E-posta gönderimini spam aracına çevirmek | E-posta değişikliği parola ister ve `throttle:10,1`; şifre sıfırlama IP başına 5/dk, adres başına 5/saat, hesap başına 60 sn'de bir; demo hesaplarına e-posta gitmez, demo adres değiştiremez | `DemoModeTest`, `PasswordResetTest` |

### 4.4.1 Planlama, finansal sağlık ve içgörüler (ADR 0058–0065)

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **E** Başkasının içgörüsünü okumak, aboneliğini işaretlemek ya da faturasını kendi işlemine bağlamak | Kayıt yalnızca oturumdaki kullanıcıyla aranır (404), politika denetler; eşleştirmede kural ve işlem aynı kullanıcıya, hesap ve birime ait olmalıdır | `FinancialInsightsTest`, `SubscriptionCenterTest::test_api_summary_actions_and_isolation` |
| **T** Senaryo şablonunda başkasının düzenli kuralını göstermek | Kural sahiplik ve türle doğrulanır | `ScenarioTemplatesTest::test_invalid_template_values_are_rejected` |
| **I** Puan, süre ve içgörü metninin gizlilik modunda sızması | Metin gösterilirken üretilir, maskeli üretimde sayı yazılmaz; kayıtta metin yoktur | `PrivacyLeakTest`, `DashboardTodayTest` |
| **I** Yeni tabloların silmede ya da dışa aktarmada unutulması | Testler şemadaki bütün tabloları dolaşır | `AccountEraserTest`, `DataExportTest` |
| **D** Ağır hesapların tekrar tekrar istenmesi | Her uçta ayrı hız sınırı; içgörü günde bir kez hesaplanır; sorgu sayısı kayıt sayısıyla büyümez | `RateLimitIsolationTest`, `DashboardTodayTest` |

### 4.5 Tarayıcı tarafı

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **T** Tıklama kaçırma (çerçeve içine alma) | API ve ön yüzde `X-Frame-Options: DENY`; API ve sayfalarda `frame-ancestors 'none'` | `SecurityHeadersTest`, `WebAuthTest`, `next.config.ts` |
| **I** İçerik türü tahmini (MIME sniffing) | `X-Content-Type-Options: nosniff` | aynı |
| **I** Finansal yanıtların ara önbellekte kalması | Oturumlu API yanıtları `Cache-Control: no-store, private` | `SecurityHeadersTest::test_authenticated_responses_are_never_cached` |
| **I** Bağlantıdaki belirtecin Referer ile sızması | API `Referrer-Policy: no-referrer`; e-posta doğrulama ve şifre yenileme sayfaları `no-referrer` + belirteci adres çubuğundan siler | ADR 0011, ADR 0013 |
| **I** HTTPS'ten HTTP'ye düşürme | HTTPS isteklerinde HSTS (1 yıl) | `SecurityHeadersTest::test_hsts_is_sent_only_over_https` |
| **D** Alt dizindeki kurulumun alan adının öteki alt alanlarını bir yıl HTTPS'e bağlaması | Alt dizinde HSTS `includeSubDomains` içermez | `HostingModeTest::test_hsts_does_not_bind_sibling_subdomains_from_a_subdirectory` |
| **T** XSS | Blade `{{ }}` ve React metni kaçışlar; `dangerouslySetInnerHTML` kullanılmaz; API yalnızca JSON döner ve `default-src 'none'` CSP'si taşır | kod incelemesi |
| **I** Tutar, açıklama ya da sorgu değerinin uygulama günlüğüne düşmesi | Finans günlüğü yalnızca kimlik ve alan adı yazar; veritabanı hatası değersiz SQL ve hata koduyla, adres sorgusuz yazılır | `LogPrivacyTest` |
| **T** Onaysız kalıcı silme (JavaScript çalışmazsa) | Kredi, borç ve varlık silmede sunucu ayrı onay sayfası gösterir | `ConfirmDeletionTest` |
| **I** Paylaş menüsünden gelen SMS'in adres çubuğuna, geçmişe ya da önbelleğe düşmesi | Service worker yalnızca aynı kökenden `POST /paylas`'ı karşılar, metni IndexedDB'ye yazıp 303 ile `/sms?paylasim=1`'e (Next.js istemcisinde `?shared=1`) yönlendirir; kayıt bir kez okunup silinir, 10 dk'dan eskisi kullanılmaz; Cache Storage kullanılmaz | ADR 0021, `finance-master-frontend/scripts/sms-share.test.mjs` (7 test) |
| **T** Başka sitenin paylaşım adresine form göndermesi | En fazla önizleme kutusu dolar; kayıt oturum ve kullanıcının onayını ister | ADR 0021 |
| **T** XSS sızsa bile betiğin çalışması | İki web arayüzünde de istek başına nonce'lu CSP (Blade: `WebSecurityHeaders`): `script-src 'nonce-…' 'strict-dynamic'`, üretimde `eval` yok, satır içi olay işleyicileri engelli; `object-src`/`base-uri`/`frame-ancestors` kapalı (ADR 0017) | `WebAuthTest::test_pages_carry_a_nonce_based_policy_and_matching_inline_script`; Next.js: `finance-master-frontend/scripts/csp.test.mjs` (10 test), CI'da `check-csp.mjs` (next start + Docker) |

### 4.6 Demo modu

Ayrıntılı tasarım ADR 0012'dedir. Özet:

| Tehdit | Önlem |
|--------|-------|
| **T/I** Ziyaretçilerin birbirinin verisini görmesi/bozması | Ziyaretçi başına ayrı hesap |
| **S** Ortak demo hesabının ele geçirilmesi | Ortak hesap yok; rastgele parola; adres, parola ve 2FA değiştirilemez; sıfırlama bağlantısı gönderilmez |
| **D** Toplu demo hesabı açma | IP başına 3/10 dk; en fazla `DEMO_MAX_ACTIVE` etkin hesap; 24 saat sonra silme; hazır havuz sabit boyutlu (`DEMO_POOL_SIZE`), ziyaretçi isteğiyle büyümez |
| **E** Demo bayrağını kaldırıp kısıtlardan kurtulmak | `is_demo` toplu atamaya kapalı |

### 4.7 Veri dışa aktarma ve hesap silme

Ayrıntılı tasarım ADR 0015'tedir.

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **I** Açık kalmış ya da çalınmış oturumla bütün finansal geçmişi indirmek | Mevcut parola istenir; kullanıcı başına saatte 3 indirme; her indirme denetim kaydına yazılır ve e-postayla bildirilir | `DataExportTest::test_requires_authentication_and_current_password`, `test_export_is_limited_per_hour`, `test_export_is_audited_and_user_is_notified` |
| **I** Dışa aktarma dosyasında gizli alan ya da başkasının verisi | Parola özeti, belirteçler, 2FA anahtarı ve kurtarma kodları yazılmaz; her bölüm `user_id` ile süzülür | `DataExportTest::test_contains_no_secrets`, `test_contains_nothing_from_other_users` |
| **I** Erişim hakkının eksik karşılanması (KVKK md. 11) | Dosya profil fotoğrafını (data URI), açık oturumların cihaz/IP/son etkinlik bilgisini ve API belirteçlerinin adını ve tarihlerini de içerir; oturum içeriği ve belirteç özeti yazılmaz | `IdentityPrivacyTest::test_export_includes_photo_and_sessions` |
| **D** Büyük hesabın dışa aktarılmasıyla belleği tüketmek | Kayıtlar 500'lük parçalarla okunup akışa yazılır | `DataExportTest::test_large_history_is_streamed_in_chunks` |
| **T/D** Çalınan oturumla ya da yanlışlıkla hesabı silmek | Parola + 2FA açıksa kod; 7 gün bekleme; e-postayla haber ve iptal; bekleme süresince her sayfada uyarı | `AccountDeletionTest::test_two_factor_users_must_also_give_a_code`, `test_cancel_keeps_the_account` |
| **T** İptal ile silme işinin yarışması, yarım silme | Kullanıcı satırı kilitlenir, koşul kilit altında yeniden denetlenir; silme tek DB işlemidir | `AccountEraserTest::test_guard_can_veto_the_deletion`, `test_failure_rolls_back_everything` |
| **I** "Silindi" denen hesabın verisinin kalması | Tek silme yolu (`AccountEraser`), her tablo açıkça silinir (yabancı anahtarın basamaklı silmesine güvenilmez: demo temizliği kullanıcı satırını bırakır); test şemadaki bütün `user_id` tablolarını tarar ve kurulumun hepsini doldurduğunu doğrular; profil fotoğrafı, sıfırlama belirteçleri ve adresi taşıyan `failed_jobs` satırları da silinir | `AccountEraserTest::test_erase_leaves_no_row_of_the_user_in_any_table`, `IdentityPrivacyTest::test_purge_removes_templates_patterns_and_receipts`, `test_failed_jobs_are_pruned_and_removed_with_the_account` |
| **I** Silinen hesaba sonradan e-posta gitmesi ya da `failed_jobs`'a düşmesi | Kuyruktaki bildirim silinmiş alıcıyı atlar | `AccountDeletionTest::test_queued_notifications_of_a_deleted_account_are_dropped_not_failed` |
| **I** Başarısız kuyruk işlerinde ve süresi dolmuş belirteçlerde kişisel verinin birikmesi | `queue:prune-failed --hours=168` ve `sanctum:prune-expired --hours=24` her gün çalışır | `IdentityPrivacyTest::test_failed_jobs_are_pruned_and_removed_with_the_account` |
| **E** Silme tarihini toplu atamayla değiştirmek | `deletion_scheduled_at` `$fillable` dışında | `AccountDeletionTest::test_deletion_scheduled_at_cannot_be_mass_assigned` |

### 4.8 Dağıtım (Docker) ve yedekleme

Ayrıntı: [ADR 0016](adr/0016-docker-ve-sifreli-yedekleme.md).

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **I** Yedek deposundan ya da sunucudan yedeğin okunması | Açık anahtarla şifreleme (X25519 + XChaCha20-Poly1305); gizli anahtar sunucuda durmaz; düz metin döküm diske yazılmaz | `BackupCipherTest`, `BackupTest::test_backup_writes_encrypted_parts_and_signed_manifest` |
| **T** Yedeğin değiştirilmesi, kesilmesi, parçalarının yer değiştirmesi | Parça başına doğrulama etiketi, başlık ek veri olarak bağlı, `FINAL` etiketi; manifestte SHA-256 ve HMAC imzası | `BackupCipherTest` (bayt değiştirme, kesme, ekleme, sıra), `BackupTest` |
| **T** Bozuk ya da yarım yedeğin canlıya yüklenmesi | Önce bütün parçalar çözülüp doğrulanır, sonra yazılır; döküm sonu satırı aranır; canlıya yüklemeden önce güvenlik yedeği ve onay | `BackupTest`, `BackupToolsTest` |
| **E** Kötü niyetli arşivle dosya sistemine yazmak (`../.env`, sembolik bağ) | Ayrı geçici klasöre açılır; beklenen klasör dışı öğe, sembolik bağ ve özel dosya reddedilir | `BackupToolsTest::test_archive_with_unexpected_top_level_entry_is_rejected`, `test_symlinks_in_archive_are_rejected` |
| **I** Veritabanı parolasının süreç listesinde ya da hata iletisinde görünmesi | Parola 0600 seçenek dosyasında, değerler kaçışlı, iş bitince silinir; komutlar kabuksuz çalışır | `BackupToolsTest::test_wrong_database_password_fails_without_leaking_it`, `StreamingProcessTest` |
| **D** Yedeğin sessizce durması | Başarısızlıkta günlük + kuyruksuz e-posta; `withoutOverlapping`, `onOneServer` | `BackupTest` |
| **S** Sahte `X-Forwarded-For` ile hız sınırını atlatmak | `TRUSTED_PROXIES` yalnızca belirtilen vekile güvenir; boşsa başlık yok sayılır | `TrustedProxiesTest` |
| **E** Yüklenen dosyanın PHP olarak çalıştırılması | Caddy `/storage/*` yolunu yalnızca dosya olarak sunar; `nosniff` + CSP `sandbox` | CI Docker işi, `docker/app/Caddyfile` |
| **E** Konteynerden kaçış etkisinin büyümesi | Kök olmayan kullanıcı, salt okunur kod, `no-new-privileges`, MySQL kökü yalnızca `localhost` | `docker/app/Dockerfile`, `compose.yaml` |
| **I** Yazılım sürümünün sızması | `Server`, `X-Powered-By` gönderilmez | CI Docker işi |

### 4.9 Paylaşımlı sunucu (ADR 0033)

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **I** `.env` ve günlüklerin web'den okunması | Uygulama web kökünün dışında; `financemaster/.htaccess` ikinci kat; denetim komutu yanlış yeri ve izni bildirir | `HostingPackageTest::test_index_points_outside_web_root`, `HostingCheckTest::test_env_readable_by_others_is_found` |
| **I** Pakete gizli dosya girmesi | Son commit'ten izin listesi; yasak ad ve gizli değer taraması, bulunursa arşiv yazılmaz | `HostingPackageTest::test_forbidden_file_stops_the_package` |
| **I** Denetim çıktısının gizli bilgi taşıması | Yalnızca ayar adı yazılır; veritabanı sürücüsünün iletisi yazılmaz | `HostingCheckTest::test_output_never_contains_values` |
| **E** PDF yalıtımının sessizce kalkması | `proc_open` yoksa PDF reddedilir, web sürecinde ayrıştırılmaz | `HostingModeTest::test_pdf_without_processes_gets_clear_message` |
| **I** Fotoğraf rotasıyla başka dosyanın okunması | Ad deseni kapalı, `nosniff`, `default-src 'none'`; `local` diskin imzalı rotaları kapalı | `HostingModeTest::test_photo_is_served_without_symlink_and_path_is_locked` |
| **D** Zamanlayıcının sessizce durması | Hata ve sıfırdan farklı çıkış kodu bildirilir; patlayan görev ötekileri durdurmaz | `HostingModeTest::test_inline_failure_is_reported_releases_lock_and_next_task_still_runs` |
| **S** Başka sitenin paylaşım formuyla kullanıcıyı oturumdan düşürmesi | `POST /paylas` oturumsuz çalışır, çerez yazmaz, gövdeyi okumaz | `PwaTest::test_share_fallback_ignores_body_and_never_touches_session` |

### 4.10 Altın ve döviz kurları, hisse listesi, TÜFE (ADR 0034, 0077, 0081, 0028)

| Tehdit | Önlem | Kanıt |
|--------|-------|-------|
| **T** Kaynağın bozuk ya da saçma fiyat vermesi | Makas, tarih ve sıçrama denetimi; hatalı değer eskisinin üstüne yazılmaz | `FetchMarketRatesTest::test_absurd_jump_is_rejected_for_a_day_then_accepted` |
| **S** Kaynağın başka adrese yönlendirmesi | Yalnızca https, yönlendirme izlenmez; kur kaynağının metni gösterilmez, hisse adı HTML kaçışıyla yazılır | `FetchMarketRatesTest::test_redirect_and_oversized_body_are_refused` |
| **D** Dev yanıt ya da takılan kaynak | 256 KB sınırı; süre Trunçgil'de 5, TCMB kurunda 20, OpenFIGI ve EVDS'de 15 sn; sayfa açılışı kaynağı beklemez | `FetchMarketRatesTest::test_redirect_and_oversized_body_are_refused` |
| **D** Yenileme yolunun kaynağa istek yağdırmak için kullanılması | Sabit adres; kilitle dakikada en çok bir istek, IP başına sınır | `RatesPageTest::test_many_visitors_cause_at_most_one_request_a_minute_even_in_an_outage` |
| **T** Hisse listesinin eksik ya da bozuk gelmesi | Ya hep ya hiç yazılır; bir tür belirgin küçülürse reddedilir | `SyncStocksTest::test_incomplete_or_failed_fetch_changes_nothing`, `SyncStocksTest::test_shrunken_list_is_refused_unless_forced` |
| **T** Kullanıcının ortak listeyi kirletmesi | Yalnızca kod alınır, ad alınmaz; satırı kodu tam yazan görür; günlük sınır, haftalık temizlik | `StockPageTest::test_missing_code_can_be_added_once`, `StockPageTest::test_daily_limit_is_per_user_and_existing_codes_do_not_count` |
| **D** Elle eklenen kodun liste yenilemeyi durdurması | Yerinden olacak kodlar önce boşaltılır | `SyncStocksTest::test_code_added_by_hand_never_blocks_the_list` |
| **I** Grafik bağlantısının kullanıcı bilgisini dış siteye taşıması | TradingView yalnızca bağlantıdır, sayfaya kod ya da çerçeve gömülmez; adreste yalnızca hisse kodu vardır, `rel="noopener noreferrer"` | `StockPageTest::test_page_lists_every_stock_with_a_chart_link_and_no_trading` |
| **E** Açık sekmenin oturumu sonsuza dek uzatması | Yenileme parçası oturumsuz ve çerezsiz | `RatesPageTest::test_fragment_is_sessionless_and_localised` |

### 4.11 Tedarik zinciri ve süreç

| Tehdit | Önlem |
|--------|-------|
| **E** Bilinen açığı olan bağımlılık | CI'da `composer audit` ve `npm audit --audit-level=high` (Blade derlemesinde geliştirme paketleri dahil; Next.js ve mobilde `--omit=dev`) |
| **T** İnceleme dışı değişiklik | Değişiklikler PR ile; CI'da test, statik analiz (Larastan), biçim, tip, OpenAPI uyumu |

## 5. Bilerek açık bırakılan riskler ve öneriler

Önem sırasıyla:

1. **Sızmış parola denetimi dış servise bağlı.**
   - Durum: parola belirlenirken Have I Been Pwned'de aranır (en az 8
     karakter, NIST SP 800-63B). Servise ulaşılamazsa kayıt engellenmez,
     parola kabul edilir. Sunucunun HTTPS sertifika listesi (CA) eksikse
     denetim sessizce devre dışı kalır; yalnızca hata günlüğünde görünür.
     Daha önce belirlenmiş parolalar yeniden denetlenmez.
   - Öneri: hata günlüğünü izlemek; girişte de denetleyip kullanıcıyı
     parolasını değiştirmeye yönlendirmek.
2. **İki adımlı doğrulama isteğe bağlı ve oltalamaya dayanıklı değil.**
   - Durum: TOTP kodu gerçek zamanlı aktarılabilir; hem telefonunu hem
     kurtarma kodlarını kaybeden kullanıcı için self-servis yol yoktur.
     `APP_KEY` değişirse anahtarlar çözülemez (`APP_PREVIOUS_KEYS` gerekir).
   - Öneri: WebAuthn/passkey ve yeni cihaz uyarısı (10. başarısız girişte
     hesap sahibine e-posta zaten gider).
3. **İki web arayüzünün CSP'sinde stiller için `'unsafe-inline'`.**
   - Durum: betikler nonce ile sıkı biçimde kısıtlı (ADR 0017), ama
     `style-src` satır içi stillere izin verir; sayfalar ve grafikler
     sunucuda `style="…"` yazar. Sızan HTML betik çalıştıramaz, yalnızca
     görünümü bozabilir ya da CSS seçicileriyle sınırlı veri sızdırmayı
     deneyebilir (dış kökene istek `img-src`/`connect-src` ile kapalıdır).
     Nonce her sayfanın istek anında üretilmesini gerektirir; sayfalar
     CDN'de önbelleklenemez.
   - Öneri: stil özniteliklerini sınıflara taşıyıp `style-src` için de
     nonce; ihlal raporlama (`report-to`).
4. **Kimlik günlüğünde e-posta adresi.**
   - Durum: tutar, açıklama ve istek gövdesi günlüğe yazılmaz (ADR 0050).
     Kimlik günlüğü giriş ve kayıt olaylarındaki e-posta adresini 30 gün
     saklar; hesap silinince temizlenmez, süresi dolunca döner (ADR 0015).
   - Öneri: günlük dosyalarına erişimi kısıtlamak.
5. **Denetim kaydı yalnızca uygulama katmanında eklenebilir-yalnız (append-only).**
   - Öneri: ayrı, yalnızca-ekleme yetkili veritabanı kullanıcısı ya da
     harici günlük hedefi.
6. **Veritabanı diskte şifresiz; yedekler aynı makinede.**
   - Durum: otomatik şifreli yedek ve geri yükleme provası var (ADR 0016),
     ama veritabanı diskte şifresiz durur (disk şifrelemesi barındırmaya
     bırakılmıştır) ve yedekler varsayılan olarak aynı makineye yazılır.
     Yedek gizli anahtarı kaybedilirse yedekler açılamaz. Manifest tablo
     satır sayılarını açık gösterir.
   - Öneri: yedek klasörünü başka bir depoya kopyalamak; gizli anahtarı
     iki ayrı yerde saklamak.
   - Silinen hesaplar yedeklerde kalır (en fazla 6 ay). Yedek geri
     yüklenirse, o tarihten sonra silinmiş hesaplar yeniden silinmelidir.
     Bunu otomatik yapan bir "silinen hesaplar" listesi tutulmuyor, çünkü
     liste kendisi kişisel veri olurdu.
7. **Demo kapasite denetimi kilitsiz.**
   - Durum: eşzamanlı isteklerde sınır birkaç hesap aşılabilir (ADR 0012).
8. **Paylaşımlı sunucuda yalıtım barındırıcıya bağlı.**
   - Durum: aynı makinedeki öteki hesaplardan ve panel erişiminden korunma
     barındırma firmasının işidir. Panelden alınan yedekler uygulamanın yedeği
     gibi şifreli değildir. Aynı alan adındaki başka bir sitede XSS olursa,
     tarayıcı ikisini aynı köken saydığı için FinanceMaster sayfalarına
     erişebilir; çerez yolu bunu önlemez.
   - Öneri: gerçek kullanıcı verisi için ayrı alan adı ya da alt alan; alt
     dizin yalnızca tanıtım için.
9. **Uygulama kilidi kapalı gelir ve gerçek telefonda denenmedi.**
   - Durum: kilidi açmamış kullanıcının açık telefonunu eline alan kayıtları görebilir.
     Android'in "son uygulamalar" görüntüsü örtüden önce alınabilir
     ([ADR 0083](adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)).
   - Öneri: mağazaya çıkmadan Android ve iPhone'da denemek.
10. **Hisse listesinin gösterim izni teyit edilmedi.**
    - Durum: OpenFIGI kimlik numaralarını kamu malı sayar, kod ve ad
      alanlarını açıkça anmaz. Özellik bu yüzden kapalı gelir.
    - Öneri: herkese açmadan önce yazılı teyit almak (ADR 0077).

## 6. Canlıya alma denetim listesi

- [ ] `APP_ENV=production`, `APP_DEBUG=false` (hata ayrıntısı dışarı sızmaz)
- [ ] `APP_URL`, `FRONTEND_URL` HTTPS adresleri
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN` ve
      `SANCTUM_STATEFUL_DOMAINS` (Next.js kullanılıyorsa) gerçek alan adları
- [ ] `CORS_ALLOWED_ORIGINS` yalnızca ön yüz adresi (joker yok)
- [ ] Ters vekil sunucunun arkasındaysa `TRUSTED_PROXIES` yalnızca o
      vekilin adresi (IP tabanlı hız sınırları ve denetim kaydındaki IP
      için); `*` kullanılmaz
- [ ] `DEMO_MODE` yalnızca tanıtım sunucusunda `true`; tanıtım sunucusunda
      `REGISTRATION_ENABLED=false` (gerçek finansal veri girilmez)
- [ ] Herkese açık sunucuda `compose.public.yaml`: 8080 dışarıya kapalı,
      `TRUSTED_PROXIES=172.30.0.10` (yalnızca ön kapı)
- [ ] Zamanlayıcı (`schedule:run`) ve kuyruk işçisi çalışıyor: bütçe
      uyarıları, tekrarlayan işlemler, taksitler, kredi ve ödeme
      hatırlatıcıları, kurlar, demo temizliği, anahtar temizliği, zamanı
      gelen hesapların silinmesi (`finance:delete-scheduled-accounts`),
      şifre sıfırlama ve güvenlik e-postaları
- [ ] `php artisan finance:ledger:check` ve `finance:ops:check` 0 ile çıkıyor;
      paylaşımlı sunucuda `finance:hosting:check` de. `OPS_ALERT_EMAIL` ayarlı
- [ ] Gizlilik bildirimi (`/gizlilik`) bu kurulumun ayarlarıyla uyumlu:
      günlük saklama süreleri, hesap silme bekleme süresi
      (`ACCOUNT_DELETION_GRACE_DAYS`), yedek saklama süresi; veri sorumlusu
      adresi `PRIVACY_CONTACT` ile verilmiş (Next.js imajında derleme
      değişkeni `PRIVACY_CONTACT_EMAIL`)
- [ ] Sunucu `api.pwnedpasswords.com` adresine HTTPS ile bağlanabiliyor
      (sızmış parola denetimi; hata günlüğünde `cURL error` yok)
- [ ] `APP_KEY` yedekli; döndürülürse eskisi `APP_PREVIOUS_KEYS` içinde
      (iki adımlı doğrulama anahtarları onunla şifreli)
- [ ] E-posta gönderimi (`MAIL_*`) çalışıyor; SPF/DKIM ayarlı
- [ ] Veritabanı kullanıcısının yetkileri yalnızca uygulama şeması
- [ ] `BACKUP_ENABLED=true`, `BACKUP_PUBLIC_KEY` ayarlı; gizli anahtar
      sunucuda değil, iki ayrı yerde saklanıyor
- [ ] `BACKUP_ALERT_EMAIL` ayarlı; yedek klasörü başka bir depoya
      kopyalanıyor
- [ ] Geri yükleme provası (`finance:backup:restore --database=…_restore_check`)
      en az ayda bir yapılıyor
- [ ] `STOCKS_ENABLED=true` ise OpenFIGI'nin yazılı teyidi alınmış
- [ ] `composer audit` / `npm audit` temiz
