# 0084. Kart borcundan çıkış planı

- Durum: Kabul edildi
- Tarih: 2026-12-30

## Bağlam

"Fazladan ödersem?" ([ADR 0043](0043-borc-ve-krediler.md)) yalnızca kredileri hesaplıyordu. Kartın faizi ve asgari
ödemesi kapsam dışıydı ([ADR 0018](0018-kredi-karti-ve-taksit.md)). Banka ekstresi de borcun asgari ödemeyle ne zaman
biteceğini ve toplam ne kadar faiz tutacağını göstermez.

## Karar

1. `/cards/borc-plani` iki yolu yan yana koyar: yalnızca asgariyi ödemek ve ayda belli bir tutar ödemek. Birden çok
   kartta artan para önce en yüksek faize ya da önce en küçük borca gider; iki sıra aynı sonucu
   veriyorsa bir kez gösterilir. Bitiş ayı son ödemenin ayıdır; bekleyen taksitler de sayılır.
2. Aylık hesap kuruşla, tam sayıyladır (`CardPayoffPlan`):

   ```text
   dönem borcu = geçen aydan kalan + kalanın faizi + o ayın yeni ekstresi
   ```

   Tamamı ödenen ekstreye faiz işlemez. Yeni ekstreler bugünkü borçtan ve bekleyen taksitlerden gelir
   (`CardOverview::dueDates`); karta yeni harcama yapılmadığı varsayılır.
3. Vadesi geçmiş borç sıradaki ödemeye eklenir ve o güne kadar bir aylık faiz işler. Hesabın açılış borcunun vadesi
   bilinmez; gecikmiş sayılmaz ([ADR 0069](0069-kart-odeme-dagitimi.md)).
4. Tutar asgarilere yetmiyorsa plan gösterilmez, en az gereken tutar yazılır. Gecikme faizi hesaplanmaz.
5. Oranlar tek yerdedir (`CardRules`):

   | Kural | Değer | Kaynak |
   |---|---|---|
   | Asgari ödeme | limit ≤ 100.000 TL: %20, ≤ 200.000 TL: %30, üstü: %40 | [BDDK 11605](https://www.bddk.org.tr/Mevzuat/DokumanGetir/1353), 19.11.2026 |
   | Azami aylık akdi faiz | borç < 40.000 TL: %3,08, ≤ 200.000 TL: %3,58, üstü: %4,08 | [TCMB](https://tcmb.gov.tr/wps/wcm/connect/TR/TCMB+TR/Main+Menu/Istatistikler/Bankacilik+Verileri/Kredi_Karti_Islemlerinde_Uygulanacak_Azami_Faiz_Oranlari), 1.1.2027 |
   | Vergi | faizin %30'u (KKDF %15, BSMV %15) | Aşağıdaki nota bakın |

   Oranlar değişince elle güncellenir. Kullanıcı kartının kendi oranını yazabilir (en çok %10).
6. Limiti girilmemiş kartın asgarisi bilinmez; hesaba girmez, limiti istenir. Yalnızca TL kartlar hesaplanır.
7. Sonucun altında borcun 12, 24, 36 ve 48 aya yapılandırılmış hâli durur (`Restructuring`): aylık taksit ve borcun
   üstüne ödenen. Kurallar [BDDK 11619](https://www.bddk.org.tr/Mevzuat/DokumanGetir/1360) kararındandır (17.12.2026):
   en çok 48 ay, bekleyen taksitler dahil, talep üç ay içinde, taksit asgari ödemeye eklenir, borcun yarısı bitene kadar
   limit artmaz. Aylık akdi faiz en çok TCMB'nin Aralık 2026 referans oranıdır: %2,94.
   - Birden çok kart varsa toplam ve kart kart gösterilir; yazılan tutara sığan taksitler işaretlenir.
   - Bölüm 17 Mart 2027'den sonra kendiliğinden kalkar.
   - Kartın bu haktan yararlanıp yararlanmadığını uygulama bilmez ve söylemez; koşulu yazar, karar bankanındır.
8. Telefon ekranı (`borctan-cikis.tsx`) hesabı yapmaz, sonucu `POST /cards/payoff` ucundan alır. Başvuru süresi bitince uç
   `restructuring` alanını boş gönderir, bölüm telefonda da uygulama güncellenmeden kalkar.
9. Deneme veritabanına yazılmaz; son deneme oturumda durur, tutar adreste görünmez.
10. Seçilen plan izlenir (`card_payoff_plans`, kullanıcı başına bir plan; `TrackedPayoff`). Saklanan: aylık tutar, sıra, yazılan
    oranlar, plandaki kartlar, başlangıç ayı ve planın her ay sonunda bıraktığı borç. Durum saklanmaz, her istekte bulunur:

    ```text
    beklenen = planın geçen ay sonunda bıraktığı borç
    geride   = bugünkü borç + bekleyen taksitler − beklenen > 100 TL
    ```

    - İçinde bulunulan ay karşılaştırılmaz: ödemesi henüz yapılmamış olabilir.
    - Yanında bugünkü borçla yeniden hesaplanan bitiş ayı ve sıradaki ödeme durur. Plan kendiliğinden değişmez; kullanıcı yeni bir
      deneme kaydederse eskisinin yerine geçer.
    - Kesimden sonra karta yapılan ödeme ilk ayın payından düşülür: ayın ödemesi ikinci kez istenmez. Bu, denemede de geçerlidir.
11. Harcama Planım ([ADR 0059](0059-harcama-plani.md)) izlenen kartlar için bütün ekstreyi değil, planın o ayki ödemesini ayırır.
    Tutar artık asgarilere yetmiyorsa ya da borç bittiyse eski kural geçerlidir. Nakit akışı ve taksit denemesi değişmez.
12. Uygulama ödeme yapmaz, işlem yazmaz; planı bırakmak kartları ve kayıtları değiştirmez.

## Notlar

- **Vergi oranı:** BSMV'yi %15'e çıkaran 7345 sayılı karar "tüketici kredisi" der, kredi kartını adıyla anmaz; bazı
  siteler %10 yazar. Basındaki iki hesap örneği toplam %30 ile uyuşuyor. Gerçek bir ekstreyle
  karşılaştırılmadı.
- **Varsayım:** asgari ödeme 100 TL'nin altına inmez. Yoksa yalnızca asgari ödenen borç kuruşlara bölünüp bitmezdi.

## Sonuçlar

- Sonuç tahmindir: banka faizi gün gün işletir, nakit avansın faizi ayrıdır. Sayfa bunu yazar, öneride bulunmaz.
- Yapılandırma, birinci taksitin bir ay sonra ödeneceğini varsayar. Aynı karardaki gecikmiş ihtiyaç kredileri hesaba
  girmez: onlar için bir faiz tavanı yoktur.
- Bankanın işlettiği faiz işlem olarak girilmezse gerçek borç olduğundan az görünür; durum da o kadar iyimserdir.
- Birden çok kartta, o ay borcu tamamen kapanan kartın ödemesi ay dönene kadar diğer kartların payından düşülmez.

## Kodda

`app/Domain/Card/CardRules.php`, `CardPayoffPlan.php`, `Restructuring.php`; `app/Services/Cards/CardPayoff.php`, `TrackedPayoff.php`; `CardPayoffController`, `TrackedPayoffController`;
`tests/Unit/Card/CardPayoffPlanTest.php`, `RestructuringTest.php`, `tests/Feature/Web/CardPayoffTest.php`, `tests/Feature/Api/CardPayoffApiTest.php`
