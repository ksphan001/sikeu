# Panduan Mengatasi Masalah Cetak (Printing) pada Android WebView

Secara default, Android WebView tidak mendukung pemanggilan fungsi cetak `window.print()` langsung dari web, dan seringkali gagal atau tidak merespon saat menangani unduhan file PDF laporan (karena tidak adanya `DownloadListener` bawaan). 

Berikut adalah solusi lengkap yang dibagi menjadi **Sisi Aplikasi Android (Java/Kotlin)** dan **Sisi Web Frontend (PHP/HTML/JS)**.

---

## Solusi 1: Sisi Aplikasi Android (Konfigurasi Native WebView)

Pengembang aplikasi Android perlu menambahkan kode berikut di dalam Activity Android mereka agar WebView mengenali perintah cetak dan proses unduhan file PDF.

### A. Mendukung Cetak via Javascript Interface (Rekomendasi Utama)

1. **Buat Class `WebAppInterface` di Android Studio:**
   ```java
   import android.app.Activity;
   import android.content.Context;
   import android.print.PrintAttributes;
   import android.print.PrintDocumentAdapter;
   import android.print.PrintManager;
   import android.webkit.JavascriptInterface;
   import android.webkit.WebView;

   public class WebAppInterface {
       private Context mContext;
       private WebView mWebView;

       public WebAppInterface(Context c, WebView webView) {
           mContext = c;
           mWebView = webView;
       }

       // Fungsi ini akan dipanggil oleh JavaScript di Web Frontend
       @JavascriptInterface
       public void printPage() {
           Activity activity = (Activity) mContext;
           activity.runOnUiThread(new Runnable() {
               @Override
               public void run() {
                   PrintManager printManager = (PrintManager) mContext.getSystemService(Context.PRINT_SERVICE);
                   String jobName = "SIKeu_Laporan_Cetak";
                   
                   // Membuat adapter dokumen cetak dari WebView
                   PrintDocumentAdapter printAdapter = mWebView.createPrintDocumentAdapter(jobName);
                   
                   if (printManager != null) {
                       printManager.print(jobName, printAdapter, new PrintAttributes.Builder().build());
                   }
               }
           });
       }
   }
   ```

2. **Daftarkan Interface tersebut ke WebView Anda:**
   ```java
   WebView webView = findViewById(R.id.webview);
   
   // Aktifkan JavaScript
   webView.getSettings().setJavaScriptEnabled(true);
   
   // Tambahkan Javascript Interface dengan nama objek "AndroidInterface"
   webView.addJavascriptInterface(new WebAppInterface(this, webView), "AndroidInterface");
   ```

---

### B. Menangani Unduh PDF Laporan (Jika Cetak Menggunakan File PDF)

Bila klik cetak langsung mengunduh/membuka file PDF secara dinamis dari PHP, WebView akan diam (freeze). Tambahkan `DownloadListener` agar sistem Android melempar file PDF ke Google Chrome atau aplikasi PDF Reader:

```java
webView.setDownloadListener(new DownloadListener() {
    @Override
    public void onDownloadStart(String url, String userAgent, String contentDisposition, String mimetype, long contentLength) {
        // Alihkan URL unduhan ke browser eksternal Android
        Intent i = new Intent(Intent.ACTION_VIEW);
        i.setData(Uri.parse(url));
        startActivity(i);
    }
});
```

---

## Solusi 2: Sisi Web Frontend (Penyesuaian Tombol Cetak)

Di sisi web backend (dalam berkas `.twig` atau `.html`), kita sesuaikan tombol Cetak agar mendeteksi apakah pengguna sedang mengakses dari WebView Android atau browser standar.

Ubah skrip tombol Cetak Anda menggunakan struktur logika JavaScript berikut:

```javascript
function lakukanCetak() {
    // 1. Cek apakah objek AndroidInterface tersedia (diakses lewat WebView Android)
    if (window.AndroidInterface && typeof window.AndroidInterface.printPage === 'function') {
        // Panggil fungsi cetak native Android
        window.AndroidInterface.printPage();
    } else {
        // 2. Jika diakses melalui browser biasa (Chrome, Firefox, Safari)
        window.print();
    }
}
```

### Contoh Penerapan pada Tombol Laporan:
```html
<!-- Tombol Cetak di View -->
<button onclick="lakukanCetak()" class="btn btn-primary d-print-none">
    <i class="icon-print"></i> Cetak Laporan
</button>
```

---

## Ringkasan Alur Kerja Solusi
```mermaid
graph TD
    A[Pengguna klik Cetak Laporan] --> B{Deteksi: Apakah dalam Android WebView?}
    B -- Ya (window.AndroidInterface aktif) --> C[Panggil AndroidInterface.printPage()]
    C --> D[Android native PrintManager dipanggil]
    D --> E[Tampil dialog cetak Android bawaan & cari printer]
    
    B -- Tidak (Browser biasa) --> F[Panggil window.print()]
    F --> G[Tampil dialog print browser standar]
```
## Solusi 3: Cetak Langsung Tanpa Tampilan Preview di Mobile (Direct Printing)

Jika Anda ingin pengguna Android **langsung mendapatkan dialog printer** setelah mengeklik tombol cetak tanpa harus diarahkan ke halaman preview surat/laporan terlebih dahulu, ada 2 metode yang dapat digunakan:

---

### Metode A: Memuat Halaman Cetak di WebView Tersembunyi (Sisi Android Studio)
Ini adalah **metode paling direkomendasikan & profesional**. WebView utama tetap menampilkan dashboard/iuran, sementara Android akan membuat WebView cadangan di latar belakang secara dinamis untuk memuat konten F4/A4 laporan, lalu mencetaknya begitu halaman selesai dimuat.

1. **Tambahkan fungsi `printUrl` pada `WebAppInterface` Java Anda:**
   ```java
   @JavascriptInterface
   public void printUrl(final String url) {
       final Activity activity = (Activity) mContext;
       activity.runOnUiThread(new Runnable() {
           @Override
           public void run() {
               // Membuat WebView tersembunyi (tidak dimasukkan ke layout XML)
               WebView tempWebView = new WebView(mContext);
               tempWebView.getSettings().setJavaScriptEnabled(true);
               
               tempWebView.setWebViewClient(new WebViewClient() {
                   @Override
                   public void onPageFinished(WebView view, String url) {
                       // Begitu halaman laporan selesai dimuat di latar belakang, langsung cetak!
                       PrintManager printManager = (PrintManager) mContext.getSystemService(Context.PRINT_SERVICE);
                       String jobName = "SIKeu_Laporan_Langsung";
                       PrintDocumentAdapter printAdapter = view.createPrintDocumentAdapter(jobName);
                       
                       if (printManager != null) {
                           printManager.print(jobName, printAdapter, new PrintAttributes.Builder().build());
                       }
                   }
               });
               
               // Muat halaman cetak laporan
               tempWebView.loadUrl(url);
           }
       });
   }
   ```

2. **Pemicu di JavaScript Web Frontend:**
   ```javascript
   function cetakLangsung(urlLaporan) {
       if (window.AndroidInterface && typeof window.AndroidInterface.printUrl === 'function') {
           // Kirim URL laporan langsung ke Android untuk dimuat di latar belakang
           window.AndroidInterface.printUrl(urlLaporan);
       } else {
           // Fallback browser desktop: buka di window/tab baru biasa
           window.open(urlLaporan, '_blank');
       }
   }
   ```
   *Penerapan Tombol:*
   ```html
   <button onclick="cetakLangsung('{{ base_url }}/portal/iuran/cetak-tunggakan?tahun={{ tahun }}')" class="btn btn-primary">
       Direct Print Laporan
   </button>
   ```

---

### Metode B: Menggunakan Iframe Tersembunyi (Sisi Web Frontend)
Metode ini murni dilakukan dari sisi kode web, tidak perlu merubah konfigurasi di Android Studio. Kita memuat halaman cetak di dalam `iframe` yang disembunyikan menggunakan CSS, lalu memicu cetak pada jendela iframe tersebut.

1. **Tambahkan Script JavaScript berikut di Halaman Web:**
   ```javascript
   function cetakLewatIframe(urlLaporan) {
       // Hapus iframe lama jika ada
       var oldFrame = document.getElementById('print-iframe-helper');
       if (oldFrame) {
           oldFrame.parentNode.removeChild(oldFrame);
       }

       // Buat elemen iframe baru yang tersembunyi
       var iframe = document.createElement('iframe');
       iframe.id = 'print-iframe-helper';
       iframe.src = urlLaporan;
       
       // Sembunyikan iframe agar tidak merusak visual halaman utama
       iframe.style.position = 'fixed';
       iframe.style.width = '0px';
       iframe.style.height = '0px';
       iframe.style.border = 'none';
       iframe.style.bottom = '0px';
       iframe.style.right = '0px';
       
       document.body.appendChild(iframe);

       // Tunggu hingga iframe selesai memuat isi halaman cetak
       iframe.onload = function() {
           // Jalankan fungsi cetak pada konten di dalam iframe
           iframe.contentWindow.focus();
           iframe.contentWindow.print();
       };
   }
   ```

2. **Penerapan Tombol di Twig/HTML:**
   ```html
   <button onclick="cetakLewatIframe('{{ base_url }}/portal/iuran/cetak-tunggakan?tahun={{ tahun }}')" class="btn btn-primary">
       Cetak Laporan (Direct)
   </button>
   ```

> [!NOTE]
> Metode B (Iframe) sangat praktis karena tidak mengubah kode native Android, namun pastikan setelan WebView di Android Anda sudah mendukung pencetakan dasar `window.print()` (seperti yang dijelaskan pada **Solusi 1A**). Jika ingin hasil yang paling mulus tanpa hambatan security sandbox di beberapa HP Android, pilihlah **Metode A**.

