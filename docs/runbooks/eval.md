# Evaluation Runbook — PlanOptima

## Forecasting Metrics (Bab 2.9.1, Tabel 3.8)

### Temporal Split

- Train 60%, val 20%, test 20% chronological no shuffle, rolling-origin
- Model selection AIC/BIC on train, weights on val, final eval on test
- Compare naïve, seasonal naïve, single models, ensemble

### Metrics Formulas

- MAE eq2.40 `1/N sum|e|`
- RMSE eq2.41 `sqrt 1/N sum e^2` sensitive large error
- MAPE conditional eq2.42 `100/V+ sum|e|/D` where V+ = D>0, report coverage |V+|/N*100, Table 2.3 example: actual 100,120,0,80,160 pred 90,110,10,90,150 => MAE 10, RMSE 10, WAPE 10.87%, MAPE conditional 9.27% coverage 80% (4/5)
- WAPE eq2.43 `sum|e|/sum|D|*100` includes zero, None if total zero
- MASE eq2.44 `mean|e_test| / mean|Dt - Dt-s| train` s=7 seasonal, fallback s=1, None if denom ~0, MASE<1 better than baseline
- Coverage eq2.47 `mean(Dk <= Dhat+e_alpha)*100` for risk buffer alpha 0.9

No universal MAPE threshold auto guarantees readiness.

### Example Table 2.3 Verification

From test data:
```
Periode Actual Ramalan e |e|
1 100 90 10 10
2 120 110 10 10
3 0 10 -10 10
4 80 90 -10 10
5 160 150 10 10
Jumlah 460 450 10 50
MAE=10 RMSE=10 WAPE=10.87% MAPE conditional 9.27% coverage 80%
```
Test `test_mape_conditional_coverage` asserts 9.27% coverage 80% WAPE 10.87%.

### ARIMA Evaluation

- ADF adfuller autolag AIC p<0.05 reject H0 unit root
- KPSS kpss regression c nlags auto p>0.05 stationary
- Cross verification: stationary if ADF reject AND KPSS not reject
- Differencing cap d<=1 to avoid over-differencing
- Grid p,q in [0,3] AIC/BIC min, aic_full DataFrame pattern Context7
- Residual white noise Ljung-Box QLB eq2.11 mean 0 var constant

### LSTM Evaluation

- Loss MAE eq2.19 median conditional
- Early stopping val_loss patience 10 max 100 epoch
- If operational need quantile for service level alpha 90% need quantile loss or residual calibration e_alpha, MAE itself not interval
- Architecture 4-layer not auto correct for short UMKM, need val temporal

### Ensemble Evaluation

- Parallel combination eq2.20 Yens=wA*YA+wL*YL wA+wL=1
- Weight inverse error eq2.22 wi=(1/Ei)/sum, eps 1e-8 prevent div zero, MAE or RMSE can be used when many zero, MAPE only when denominator positive coverage reported
- Bias check: var reduction depends on cov not just error individual eq2.23 `Var(eE)=wA^2 sigmaA^2 + wL^2 sigmaL^2 +2 wA wL sigmaAL`
- If cov very high, combination benefit small
- Min-var weight eq2.24 `wA=clip((sigmaL^2 - sigmaAL)/(sigmaA^2+sigmaL^2-2cov),0,1)` when denom positive, clip [0,1], estimation unstable short validation, equal weight and inverse remain baseline, selection is validation problem not guarantee improvement
- Illustration: MAE val ARIMA 8 LSTM 12 eps negligible wA 0.6 wL 0.4, if ARIMA 620 LSTM 700 ensemble 0.6*620+0.4*700=652
- Buffer: quantile residual 90% val 90 units, inventory sellable 50, batch 20, eq2.38 Q*=20*ceil((652+90-50)/20)=20*ceil(34.6)=700 additional 90 assumption quantile must be from measured residual

## Simulation-Optimization Evaluation (Tabel 3.8)

- ANN: MSE smaller better, MAE smaller better, R2 near 1 better per output separately
- Paper avg R2 0.994, ours 0.98 at 75% split, yield 0.97-0.98 toper 0.99 cost 0.97
- GA: Fitness convergence near target, Optimality Gap if optimum known from complete enumeration or solver proving optimal Eq2.36 Gap=(CGA-C*)/max(C*,eps)*100%, if only best found available call difference vs reference not certified optimal gap, GA multiple seeds for variation cost feasibility time

### Example Table 2.4 Bottleneck

3 stations manual rate 80,100,60 unit per worker per hour, ratio conversion 1, H effective 8h, setup transfer ignored, wage Rp150k per worker per day, max workers 5, budget Rp800k per day.

Capacity = min(80w1,100w2,60w3)*8

Candidate B (2,1,2) capacities 1280,800,960 => bottleneck station2 800 units, cost 5*150k=750k, layak target 700, cost lowest among feasible, global optimality requires checking all allowed configs.

Target production can remain 700 even capacity 800, 100 remaining not necessarily added stock.

## Target Conversion Evaluation (Eq 2.37-2.39)

- Q* deterministic ceil max 0 Dhat+S-I Eq2.37 buffer decision level not always same percent, for perishable shelf life limits I usable, orders already covered in forecast not double count
- Q* risk batch Eq2.38 b>0 batch size, eα quantile alpha residual val same horizon, alpha 0.90 = service level per period ~90% after calibration different from fill rate, claim must check actual coverage especially when demand changes
- Disaggregation Eq2.39 Dhat_day=pi_day*Dhat_week pi_day proportion historical train or operational calendar, uniform division by 7 only if each day same proportion and all operational, rounding after allocation evaluated vs daily capacity
- Horizon forecast period stock period cost capacity must same to avoid mismatch
- For evaluation: FR feasible rate Nfeasible/Nruns*100% Eq2.46, Coverage freq actual <= planning bound Eq2.47, for inventory decision check production available + inventory not forecast only
- Usability dashboard not replace accuracy or cost impact proof, operational impact needs comparison on comparable conditions

## Overall System Evaluation

- Ablation: ARIMA alone, LSTM alone, ensemble equal, ensemble weighted val, then GA surrogate vs simulator direct on small space complete check
- Differentiates benefit combination forecasting from acceleration evaluation config
- When data too short for LSTM, simple validated model remains rational operational choice
- Dashboard usability eval via user involvement, but doesn't replace accuracy

## Commands for Evaluation

```bash
# Fast metrics unit tests
uv run --python 3.12 pytest tests/test_forecast_metrics.py tests/test_forecast_converter.py -v

# E2E forecast train produces metrics.json with MAE RMSE MAPE_cond coverage WAPE MASE
cat data/butter-bun/forecast/metrics.json | jq

# Check pi_day sum
cat data/butter-bun/forecast/pi_day.json | jq 'to_entries | map(.value) | add' # should 1

# Check ensemble weights method
cat data/butter-bun/forecast/ensemble_weights.json | jq

# Check forecasts
cat data/butter-bun/forecast/forecasts.json | jq '.y_ensemble'
```

## Hasil Evaluasi Aktual — 2026-12-10 (line `butter-bun`)

> Tanggal laporan: 2026-12-10. Artefak forecasting line `butter-bun` sudah ada dari pelatihan blocking sebelumnya pada 2026-12-10 18:41 (file di `simulation-service/data/butter-bun/forecast/`, mtime 18:41:26–18:41:34 +0700); sesi ini **tidak** melatih ulang dan **tidak** menulis artefak secara manual. Bagian di bawah adalah output skrip yang ditempel apa adanya (verbatim), lalu interpretasi jujur dan walkthrough usability tingkat HTTP.

### Provenans dataset

- `dataset_raw.csv` (61 baris data + header, `date,demand`, 2025-01-01 s.d. 2025-03-02) byte-identik dengan pola seed di `simulation-service/examples/curl_examples.sh` (heredoc `/tmp/demand.csv` yang sama: nilai 95/100/105/110/115/120/125/130 bergantian, satu baris nol valid di 2025-01-03). Ini **bukan** data permintaan UMKM riil — ini data contoh sintetik untuk verifikasi pipeline. `dataset_cleaned.csv` mempertahankan baris nol tersebut sebagai demand valid 0 (bukan hilang) dan memperluas ke kolom preprocessing (`is_missing`, `is_holiday`, `is_zero`, `is_weekend`).
- Karena itu semua angka di bawah membuktikan pipeline berjalan dan terukur pada data contoh terkontrol, bukan kualitas peramalan pada permintaan UMKM apa pun.

### Output skrip ablation (verbatim)

Perintah reproduksi (dari `simulation-service/`):

```bash
uv run --python 3.12 python examples/ablation.py --line butter-bun
```

Output lengkap skrip pada 2026-12-10:

# Ablation butter-bun

- Tanggal run: 2026-12-10
- Line: butter-bun
- Dataset: N=61 (2025-01-01 s.d. 2025-03-02)
- Reproduksi: `uv run --python 3.12 python examples/ablation.py --line butter-bun`

## Metrik per model (set validasi)

| Model | MAE | RMSE | MAPE kondisional (cakupan) | WAPE | MASE |
|---|---:|---:|---:|---:|---:|
| ARIMA | 9.13 | 10.64 | 8.23% (100.00%) | 7.96 | 1.13 |
| LSTM | 4.39 | 7.33 | 3.77% (100.00%) | 3.84 | 0.54 |
| Ensemble | 4.57 | 7.22 | 3.96% (100.00%) | 3.99 | 0.56 |

> Ambang MAPE: <10% "sangat tinggi", 10–20% "baik" — selalu dibaca bersama cakupan MAPE kondisional |V+|/N (contoh Tabel 2.3: 9.27% @ 80%); tanpa cakupan, angka MAPE tidak berdiri sendiri.

## Metode ensemble

| Metode | MAE validasi |
|---|---:|
| Equal weight (0.5/0.5) | 6.35 |
| Inverse error | 5.51 |
| Min-variance | 4.57 |
- Metode terpilih: min_variance (wA=0.10, wL=0.90)

## GA/ANN

- ANN avg R²: 0.9747
- Rencana produksi terakhir: gap=1110.00, cost=6210.00 (rb Rp), toper=22.93

Spot-check silang terhadap artefak mentah (dijalankan sesi ini, bukan disalin dari catatan lama):

- `jq .arima` pada `forecast/metrics.json` → MAE 9.12527346651386, MAPE kondisional 8.228348697453388, cakupan 100 → dibulatkan skrip menjadi 9.13 / 8.23% (100.00%). Cocok.
- `jq .lstm` → MAE 4.394889729907931, MAPE 3.7684529700150646 → 4.39 / 3.77%. Cocok.
- `jq .ensemble` → MAE 4.567042871399008, MAPE 3.9568515777520137 → 4.57 / 3.96%. Cocok.
- `jq` pada `forecast/ensemble_weights.json` → `wA=0.09778057470510144`, `wL=0.9022194252948985`, `method=min_variance`, `mae_equal=6.3520596882986595`, `mae_inverse=5.513077372016696`, `mae_minvar=4.567042871399008` → tabel metode 6.35 / 5.51 / 4.57 dan bobot 0.10 / 0.90. Cocok.
- `jq .avg_r2` pada `data/butter-bun/metrics.json` → 0.9746608121725617 → 0.9747. Cocok.

### Interpretasi (jujur, ambang selalu bersama cakupan)

- **Per model vs ambang MAPE.** Ketiga model berada di bawah 10% sehingga, dalam label Tabel 3.8, ketiganya masuk kategori "sangat tinggi" — **tetapi** MAPE di sini adalah MAPE kondisional (hanya hari `D>0`) dengan cakupan 100.00% pada validasi ini. Cakupan 100% berarti tidak ada hari nol yang terbuang dari penyebut pada set validasi yang dipakai metrik, sehingga angkanya tidak mengecil karena pengecualian. Bacaan ini tidak boleh dipindahkan ke dataset yang banyak hari nolnya tanpa melaporkan cakupan |V+|/N-nya (contoh Tabel 2.3: 9.27% pada cakupan 80% tidak sebanding langsung dengan 9.27% pada cakupan 100%). Urutan kualitas pada validasi ini jelas: LSTM (MAE 4.39) paling rendah, ensemble (4.57) di tengah, ARIMA (9.13) paling tinggi; MASE <1 untuk LSTM dan ensemble (0.54 / 0.56) dan >1 untuk ARIMA (1.13) konsisten dengan urutan MAE itu.
- **Catatan fallback LSTM (penting).** Artefak yang ada adalah `lstm_model_fallback.pkl` dengan `lstm_history.json` mencatat `"fallback": "mlp"` (MLP windowed, bukan LSTM TensorFlow). Jadi baris "LSTM" di atas pada run ini adalah model fallback MLP-window yang terlatih karena TensorFlow tidak tersedia di lingkungan ini — bukan bukti tentang LSTM_TF. Skrip ablation hanya membaca `metrics.json`; ia tidak membedakan keduanya. Klaim apa pun tentang "LSTM" pada run ini harus menyebut fallback ini.
- **Metode ensemble terpilih vs alternatif.** Metode yang dipilih sistem adalah `min_variance` (wA 0.0978 / wL 0.9022) dengan MAE validasi 4.57 — paling rendah di antara ketiga metode ensemble yang dibandingkan (equal 6.35, inverse 5.51). Itu konsisten: min-variance memang menimbang jauh lebih berat ke model dengan varians error lebih kecil di validasi ini. **Pembacaan jujurnya:** MAE ensemble terpilih (4.57) masih *sedikit di atas* LSTM-saja pada metrik yang sama (4.39; selisih 0.17, ~4% relatif). Pada run ini kombinasi tidak mengalahkan model tunggal terbaiknya — ia hanya mengungguli dua metode pembobotan ensemble lainnya. Estimasi min-variance dari validasi pendek memang dikenal tidak stabil (lihat bagian Ensemble Evaluation di atas), jadi keunggulan 4.57 vs 5.51/6.35 pada satu split ini bukan jaminan perbaikan di data lain.
- **GA/ANN.** ANN avg R² = 0.9747 (dari `data/butter-bun/metrics.json`, rata-rata tiga split 0.9665/0.9752/0.9823) — dekat paper 0.994 tetapi di bawahnya; ini indikator surrogate, bukan bukti optimalitas GA. Rencana produksi terakhir (`plan_latest.json`, dibuat 2026-12-10T11:41:51Z): gap 1110 terhadap target 780 (output 1890), cost 6210 (rb Rp), toper 22.93. Gap sebesar itu berarti rencana terakhir *tidak* memenuhi targetnya (over-target besar) — angka ini dilaporkan apa adanya dari artefak, bukan disajikan sebagai keberhasilan optimasi. Tidak ada klaim optimality-gap di sini (lihat "belum diukur" di bawah).
- **Belum diukur (tidak diestimasi).** Feasible-rate GA atas banyak run, optimality-gap GA-vs-simulator/enumerasi, dan perbandingan biaya/waktu vs perencanaan manual sebelumnya — ketiganya **belum ada baseline terdokumentasi** di repo, sehingga sesi ini menyatakan ketiganya belum diukur dan tidak mengestimasi angka apa pun untuk itu. Satu run `plan_latest.json` bukan feasible-rate dan bukan gap tersertifikasi.

### Usability walkthrough (tingkat HTTP, bukan klik browser)

Metode (dinyatakan jujur): sesi ini menjalankan aplikasi yang sudah berjalan (Laravel :8000 + FastAPI :8010, keduanya merespons saat walkthrough) dan menelusuri kedua jalur peran dengan `curl` + cookie jar (GET halaman login → ekstrak token CSRF dari HTML → POST login/signup/approve → GET tiap halaman → periksa teks hasil render). **Tidak ada klik browser, tidak ada pengujian dengan pengguna eksternal.** Akun seed memakai kata sandi dev repo (`password` pada `web/database/seeders/DatabaseSeeder.php`); nama/aksi di bawah sesuai respons HTTP aktual sesi ini.

Disclaimer: **tidak ada pengguna UMKM eksternal yang berpartisipasi; walkthrough penulis ini tidak menggantikan pengujian pengguna (user testing) dengan Production Manager/Admin sesungguhnya.** Temuan hanya membuktikan rute, login, dan render halaman bekerja pada data contoh yang sudah ada — bukan kemudahan pakai, keterpahaman, atau kesesuaian alur kerja pabrik.

| Langkah | Jalur & aksi HTTP | Hasil terverifikasi sesi ini | Status |
|---|---|---|---|
| PM-1 | `manager@planoptima.test` → `POST /login` | 302 ke `/dashboard`; sesi terautentikasi terbentuk | OK |
| PM-2 | `GET /dashboard` | 200; ringkasan tampil (prediksi 807, target 780, biaya Rp 6,21jt, waktu operasi 22,9 jam) | OK |
| PM-3 | `GET /data-permintaan` | 200; tabel 61 baris ter-render, baris 2025-01-03 ditandai demand valid 0 | OK |
| PM-4 | `GET /demand-forecasting` | 200; kartu evaluasi menampilkan ketiga model (ARIMA MAE 9,13 / LSTM 4,39 / Ensemble 4,57) dan bobot `wA 0,10 / wL 0,90 (min_variance)` yang sama dengan artefak | OK |
| PM-5 | `GET /rencana-produksi` | 200; form target produksi ter-render | OK |
| PM-6 | `GET /hasil-optimasi` | 200; halaman hasil ter-render (menampilkan rencana tersimpan terakhir di DB) | OK |
| PM-7 | `GET /riwayat-perencanaan` | 200; daftar riwayat rencana tampil dengan status | OK |
| ADM-1 | `admin@planoptima.test` → `POST /login` | 302 ke `/admin` | OK |
| ADM-2 | `GET /admin` | 200; ringkasan admin tampil (2 pengguna, FastAPI terhubung, aktivitas terbaru termasuk login sesi ini) | OK |
| ADM-3 | `POST /signup` akun throwaway "Walkthrough Test User" | 302 ke `/login`; DB: peran `production_manager`, `is_active=false` (menunggu) | OK |
| ADM-4 | `POST /login` sebagai akun throwaway (sebelum approve) | 302 kembali ke `/login` dengan pesan "Akun menunggu persetujuan admin."; tercatat sebagai login gagal (menunggu persetujuan) di log | OK |
| ADM-5 | `GET /admin/users` lalu `POST /admin/users/{id}/approve` | Daftar pengguna menampilkan akun throwaway; approve → 302 ke `/admin/users` dengan flash "Pengguna berhasil disetujui."; DB `is_active=true` | OK |
| ADM-6 | `POST /login` akun throwaway (sesudah approve) lalu `GET /dashboard` | 302 ke `/dashboard`; dashboard ter-render sebagai "Walkthrough Test User" | OK |
| ADM-7 | `GET /admin/monitoring` | 200; status FastAPI terhubung dan tabel pelatihan/rencana terbaru tampil | OK |
| ADM-8 | `GET /admin/activity-logs` | 200; baris login PM, login gagal menunggu, approve (`Kelola Pengguna User#3`), dan login throwaway sesi ini terlihat di daftar | OK |
| ADM-9 | `GET /admin/settings` | 200; halaman pengaturan dan teks status mode perawatan ("Mode perawatan nonaktif") ter-render. **Mode perawatan tidak diubah** (render saja, sesuai instruksi) | OK |

Defect/hambatan yang ditemukan metode ini: **tidak ditemukan hambatan pemblokiran** pada jalur yang ditelusuri (semua langkah di atas selesai dengan kode dan isi yang diharapkan, tanpa error 5xx atau kegagalan login/approve). Batasan metode: walkthrough HTTP tidak menilai tampilan visual, keterbacaan, kesalahan klik manusia, atau alur yang memerlukan interaksi JavaScript/browser (mis. grafik canvas, preview rencana via fetch) — hal-hal itu belum teruji oleh sesi ini dan tidak dinyatakan lulus.

## Future Evaluasi UMKM

- Need real historical demand and production parameters local calibration — tetap terbuka; dataset saat ini masih data contoh sintetik (lihat Provenans di atas), bukan permintaan UMKM riil.
- Pipeline ablation reports — SEBAGIAN ditutup 2026-12-10: ablation pipeline forecasting (ARIMA / LSTM-fallback / ensemble + tiga metode pembobotan) kini terukur pada artefak `butter-bun` (lihat "Hasil Evaluasi Aktual"). Belum mencakup ablation GA-surrogate-vs-simulator pada ruang kecil (disebut di Overall System Evaluation) dan belum pada data UMKM riil.
- GA feasibility rate after simulator verification — tetap terbuka/belum diukur (tidak ada baseline terdokumentasi untuk feasible-rate atas banyak run maupun optimality-gap; lihat Interpretasi).
- Cost and time comparison vs previous planning method — tetap terbuka/belum diukur (belum ada baseline terdokumentasi; tidak diestimasi oleh sesi ini).
- Usability test for Production Manager and Admin (Bab 4) — walkthrough HTTP kedua peran selesai 2026-12-10 (lihat tabel di atas), tetapi itu **bukan** pengujian pengguna: tetap perlu uji pengguna sesungguhnya dengan PM/Admin UMKM, tanpa pengguna eksternal yang berpartisipasi pada sesi ini.
