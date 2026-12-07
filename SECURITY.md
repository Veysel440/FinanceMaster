# Güvenlik politikası / Security policy

## Açık bildirme

Bir güvenlik açığı bulduysan lütfen **herkese açık issue açma**. Deponun
**Security → Report a vulnerability** sayfasından gizli olarak bildir.
Bildirimde şunlar yardımcı olur: etkilenen uç ya da sayfa, yeniden üretme
adımları, beklenen ve gözlenen davranış, olası etki.

- İlk yanıt hedefi: 7 gün içinde.
- Doğrulanan açıklar düzeltilir, sürüm notlarında (CHANGELOG) bildirene
  teşekkür edilir (istemezse adı yazılmaz).
- Canlı tanıtım sunucusunda yalnızca kendi demo hesabınla dene; başka
  ziyaretçilerin verisine erişmeye, hizmeti aksatmaya (DoS) ya da otomatik
  tarama ile yük bindirmeye çalışma.

## Reporting a vulnerability

Please **do not open a public issue**. Use **Security → Report a
vulnerability** on this repository to report privately. Include the
affected endpoint or page, steps to reproduce and the impact. Expect a
first response within 7 days. On the public demo server, test only with
your own demo account; no denial of service, no access to other visitors'
data, no high-volume automated scanning.

## Kapsam ve tasarım

Güvenlik modeli, bilinen ve bilerek açık bırakılan riskler:
[docs/tehdit-modeli.md](docs/tehdit-modeli.md). Önemli kararların
gerekçeleri: [docs/adr/](docs/adr/README.md).

Desteklenen sürüm: yalnızca `master` dalının son hâli.
