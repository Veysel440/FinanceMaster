# 0066. Projeler

- Durum: Kabul edildi
- Tarih: 2026-12-23

## Bağlam

Kategori "neye harcadım?" sorusunu yanıtlar. "Tatil toplam kaça mal oldu?" ya da "araba ayda ne
tutuyor?" sorularının giderleri ise birkaç kategoriye dağılır.

## Karar

1. Proje iki türdür: süreli (tatil) ve sürekli (araba). Bitiş günü geçen proje bitmiş sayılır; geç
   gelen gider yine bağlanabilir.
2. İşlem en çok bir projeye bağlanır (`transactions.project_id`). Böylece hiçbir gider iki kez
   sayılmaz. İşlem kategorisinde kalır; bütçe, rapor ve bakiye değişmez.
3. Maliyet = bağlı giderler − bağlı gelirler (iadeler). Transfer ve kredi anaparası işlem
   olmadığından sayılmaz. Para birimleri toplanmaz.
4. Bölünmüş işlemin tamamı projeye girer; payları kendi kategorilerinde görünür (ADR 0038).
5. Süreli projede günlük ortalama, başlangıçtan bugüne ya da bitişe kadar geçen günlerdendir.
6. Sürekli projede aylık ortalama en çok son 12 bitmiş takvim ayındandır; boş aylar sıfırdır. İçinde
   bulunulan ay girmez, yarım ay ortalamayı düşük gösterirdi.
7. Proje silinince işlemler durur, yabancı anahtar yalnızca bağı kaldırır. Bağ geri gelmediği için
   silme ayrı sayfada onaylanır.

## Sonuçlar

- Aylar takvim ayıdır; maaş gününe göre bütçe dönemi (ADR 0039) kullanılmaz.
- Kullanıcı başına en çok 100 proje.
- Toplu bağlama, kural ve düzenli ödemeden bağlama: [ADR 0067](0067-projeye-baglama.md). Proje
  bütçesi: [ADR 0068](0068-proje-butcesi.md).

## Kodda

`Projects`, `ProjectReport`, `ProjectController` (web ve API); `ProjectsTest`.
