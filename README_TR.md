# Article Rankings (Makale Sıralamaları)

[English](README.md)

**OJS 3.4 ve 3.5** için açık kaynak generic eklenti (ikisi için tek paket). Aynı eklentinin OJS 3.3 için ayrı bir paketi vardır.

Article Rankings, derginize en çok okunan, en çok indirilen ve hızla yükselen makaleleri listeleyen bir sayfa ekler. Okurlar dönemi değiştirebilir; listeyi bölüme, yayın yılına ya da sayıya ve dile göre süzebilir.

## Ekran görüntüleri

![Article Rankings yönetim sayfası ve canlı önizleme](docs/screenshots/management.png)

![Sıralama sayfası, sıralama tablosu görünümü](docs/screenshots/ranking-table.png)

Aynı sayfanın öbür dört görünümü (yönetim sayfasından seçilir):

| Podyum ve liste | Kart ızgarası |
|:---:|:---:|
| ![Sıralama sayfası, podyum ve liste görünümü](docs/screenshots/podium.png) | ![Sıralama sayfası, kart ızgarası görünümü](docs/screenshots/cards.png) |
| **Çubuk grafik** | **Editoryal liste** |
| ![Sıralama sayfası, çubuk grafik görünümü](docs/screenshots/bars.png) | ![Sıralama sayfası, editoryal liste görünümü](docs/screenshots/editorial.png) |

## Özellikler

- **Sıralama sayfası:** `/index.php/<dergi>/rankings`. Temanızın üst ve alt bölümleri içinde görünür.
- **Dört sıralama:** en çok okunan (özet sayfası görüntüleme), en çok indirilen (galley dosyası indirme), toplam (ikisi birlikte) ve hızla yükselen (son 30 gün, önceki 30 güne göre).
- **Dönemler:** bu ay, son 30 gün, bu yıl, geçen yıl, tüm zamanlar ve kullanım kaydı olan daha eski her yıl.
- **Filtreler:** bölüm, yayın yılı ya da sayı, makale dili. Tek seçeneği olan filtre gösterilmez. Dönem ile yayın yılı / sayı listeleri birbirine bağlıdır: her biri yalnız ötekinde kullanımı olan seçenekleri gösterir; seçim hemen uygulanır. JavaScript çalışmıyorsa aynı form **Uygula** düğmesiyle çalışır. Bölüm, yıl / sayı ya da dil seçiliyken **Filtreleri temizle** tam listeye döner.
- **Beş görünüm**, ayarlardan seçilir: sıralama tablosu (varsayılan), podyum ve liste, kart ızgarası, çubuk grafik ve editoryal liste (sıra değişimiyle: ▲ ▼ YENİ).
- **İki renk modu:** renkli (varsayılan) ve tema uyumlu (sade: saydam zemin, ince çerçeve, temanın kendi metin rengi; açık ve koyu temalara uyar).
- **Vurgu rengi** temanın bağlantı renginden alınır ya da sizin seçtiğiniz renk olur.
- **"Makale Sıralamaları" yönlendirme menü türü**, *Ayarlar › Web Sitesi › Ayar › Yönlendirme Menüleri*'nde hazırdır. İsterseniz eklenti birincil menünün sonuna bir kez bağlantı ekler.
- **Yönetim sayfası:** editör arayüzünün sol menüsünde. Ayar değiştikçe güncellenen canlı önizleme içerir.
- **İsteğe bağlı kenar bloğu:** bir sıralamanın ilk makaleleri ve "Tümünü gör" bağlantısı. Başka bir bloğun yerine geçmez.
- **Türkçe, İngilizce ve İspanyolca** arayüz. Başka bir arayüz dilinde eklentinin metinleri İngilizce görünür, ham anahtar görünmez; OJS'nin kendi metinleri o dilde kalır.

## Sayıların anlamı

Sayılar, OJS'nin kullanım istatistiklerinde kaydettiği özet sayfası görüntüleme ve galley dosyası indirme sayılarıdır. **Tekil okur sayısı değildir.** Sayfa bunu kısa bir notla, son güncelleme zamanıyla birlikte söyler.

Yalnız yayında olan makaleler listelenir. Eğilim çizgileri tamamlanmış son 12 ayı gösterir; içinde bulunulan ay, çizgi sahte bir düşüşle bitmesin diye dışarıda bırakılır.

## Başarım

- Sayfa, ziyaretçi beklerken istatistik tablosunu toplamaz. Sonuçlar OJS'nin `cache` klasöründe önbellekte tutulur ve seçtiğiniz süreden eski olunca yenilenir (1, 6, 12 ya da 24 saat; varsayılan 24).
- Süre dolduğunda ziyaretçiler önbellekteki sıralamayı görmeye devam eder; yenileme yanıttan sonra yapılır.
- Yönetim sayfasındaki "Önbelleği şimdi yenile" de yanıttan sonra çalışır: editör beklemez, sayfa yenileme bitince sonucu gösterir.
- Sekme ve filtre değişiklikleri yalnız önbellekteki veriyi yeniden sıralar. Bilinmeyen ya da uydurma parametreler varsayılan listeye düşer. Geçerli her filtre birleşimi bir kez sıralanıp küçük bir liste olarak saklanır; en çok 400 liste tutulur (en uzun süredir kullanılmayanlar önce silinir) ve her sekmenin varsayılan listesi hiç silinmez. Filtreleri tek tek gezen bir bot, ziyaretçilerin çoğunun okuduğu listeleri önbellekten atamaz.
- Yenileme başarısız olursa ya da sunucu onu durdurursa (PHP süre ya da bellek sınırı) sonraki otomatik deneme 15 dakika bekler, sonra 30, 60 dakika… en çok bir gün. PHP süre sınırına yaklaşan yenileme kendini durdurur. Nedeni yönetim sayfasında yazar; "Önbelleği şimdi yenile" hemen yeniden dener.
- PHP'nin yanıtı erken kapatamadığı sunucularda (mod_php, CGI) yenileme, sitenin kendisine giden kısa bir isteğe devredilir. Bu istek yalnız `config.inc.php` içindeki `base_url` adresinin sunucusuna ve yalnız o sunucu bu sunucuysa gider; değilse yenileme sayfa gönderildikten sonra aynı istekte yapılır.
- **Cron ve zamanlanmış görev gerekmez.** Eklentiyi etkinleştirmek yeter.
- Eklenti etkinleştirildikten hemen sonra, ilk hesaplama sürdüğü kısa süre boyunca sayfa "Sıralamalar hazırlanıyor" der ve kendini yeniden yükler.

## Gereksinimler

- PHP 8.1 ya da 8.2 ile OJS 3.4.0.x veya PHP 8.2 ile OJS 3.5.0.x (sınanan: OJS 3.4 PHP 8.1 ve 8.2 ile, OJS 3.5 PHP 8.2 ile).
- OJS'de kullanım istatistikleri açık olmalı (OJS erişim günlüklerini her zamanki gibi işler; eklenti OJS'nin gösterdiği makale istatistiklerini okur).

## Kurulum

1. *Ayarlar › Web Sitesi › Eklentiler › Yeni Eklenti Yükle*: `articleRankings-ojs3.4-3.5-<sürüm>.tar.gz` dosyasını seçin. (OJS 3.3 için `articleRankings-ojs3.3-<sürüm>.tar.gz`. Öbür OJS hattının paketi eklenti listesinde "Article Rankings (Makale Sıralamaları): yanlış paket" diye görünür; orada silip doğru paketi yükleyin. OJS'yi 3.3'ten yükselttiyseniz eski paket de böyle görünür; aynı yolla değiştirin.)
2. Generic eklentiler listesinde **Article Rankings**'i etkinleştirin.
3. Görünümü, renkleri ve seçenekleri belirlemek için sol menüden **Makale Sıralamaları**'nı açın (ya da eklentinin yanındaki *Ayarlar*'a tıklayın).
4. Sayfayı menüye ekleyin: *Ayarlar › Web Sitesi › Ayar › Yönlendirme Menüleri*'nde bir menü öğesi ekleyin, Yönlendirme Menü Türü **Makale Sıralamaları**. Ya da yönetim sayfasında "Birincil menüye bağlantı ekle"yi açın.

## Ayarlar

Yönetim sayfasında (dergi yöneticileri ve site yöneticileri):

| Ayar | Seçenekler |
|---|---|
| Görünüm | sıralama tablosu, podyum ve liste, kart ızgarası, çubuk grafik, editoryal liste |
| Renk modu | renkli, tema uyumlu (sade) |
| Vurgu rengi | temadan ya da özel renk |
| Listedeki makale sayısı | 10, 20, 50 |
| Gösterilen sekmeler | en çok okunan, en çok indirilen, toplam, hızla yükselen |
| İlk açılan sekme ve dönem | herhangi bir sekme; bu ay, son 30 gün, bu yıl, geçen yıl, tüm zamanlar |
| Filtreler | bölüm, yayın yılı / sayı ve dil filtrelerini göster ya da gizle |
| Sayfa başlığı | derginin her dili için bir alan |
| Birincil menü bağlantısı | bir kez ekle / eklentinin eklediği bağlantıyı kaldır |
| Önbellek süresi | 1, 6, 12, 24 saat; "Önbelleği şimdi yenile" düğmesi |
| Kenar bloğu | sıralama, dönem, makale sayısı (3–10) |

Blok, öteki bloklar gibi *Ayarlar › Web Sitesi › Görünüm › Kenar Çubuğu*'ndan yerleştirilir.

## Devre dışı bırakma ve kaldırma

Eklentiyi devre dışı bırakmak, kendi eklediği menü bağlantısını ve derginin önbellek dosyalarını kaldırır. Menüye elle "Makale Sıralamaları" öğesi eklediyseniz onu da *Yönlendirme Menüleri*'nden kaldırın: OJS, kapalı bir eklentinin türündeki öğeleri göstermeye devam eder.

Ayarlar veritabanında kalır (`plugin_settings` tablosu, eklenti adı `articlerankingsplugin`); eklenti yeniden etkinleştirilince geri gelir. Eklentiyi sildikten sonra `cache/articleRankings/` klasörünü ve hiç iz kalmasın isterseniz bu ayar satırlarını da silebilirsiniz. Bir dergi silinince onun `cache/articleRankings/<dergi kimliği>/` klasörü de silinebilir.

Eklentinin eklediği menü bağlantısı, *Yönlendirme Menüleri*'nde adı değiştirilmemiş her dilde sayfa başlığındaki değişikliği izler.

## Gizlilik

Eklenti yalnız toplanmış sayıları okur. Kişisel veri saklamaz, başka sitelere bir şey göndermez.

## Lisans

Article Rankings açık kaynak bir yazılımdır; GNU Genel Kamu Lisansı v3 ile dağıtılır. Bkz. [LICENSE](LICENSE).

Geliştiren: [OJS Services](https://ojs-services.com).

Destek: https://ojs-services.com · bu depoda issue açın.
