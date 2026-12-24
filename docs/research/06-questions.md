# Questions to confirm the real rules

The questions are in Indonesian so you can send them as they are. The right-hand column is for you: it says what the answer changes.

## Ask these first

These eight answers change the design. The rest can wait until Milestone 3.

| # | Pertanyaan | What it decides |
|---|---|---|
| 1 | Kelas 2 SKS berlangsung pukul 08.00–09.40 atau 08.00–09.50? Apakah sama di semua fakultas dan Sekolah Vokasi? | The time grid. PPKU's published schedule has 09.00–09.50 for one unit and 08.00–09.40 for two |
| 2 | Pada jam berapa tidak boleh ada kuliah, termasuk istirahat siang dan salat Jumat? | Daily and Friday breaks |
| 3 | ~~Apakah hari Sabtu dipakai?~~ **Ya, ada jadwal di hari Sabtu** (konfirmasi IPB, 18 Desember 2026), **untuk sebagian mata kuliah, tergantung jadwal yang ditetapkan** (22 Desember 2026). Masih perlu: dari pukul berapa sampai pukul berapa? | Days in the grid: six, and any course can get a Saturday class. Until the hours are known, Saturday has the weekday hours |
| 4 | Jika satu kelas diajar beberapa dosen, apakah semua hadir di setiap pertemuan atau bergantian per minggu? | Whether team teaching blocks every lecturer every week |
| 5 | Berapa jeda minimum yang dianggap wajar untuk pindah kampus, dan dengan kendaraan apa? | Which travel mode sets the hard limit. Until then it is the faster of walking and ojol |
| 6 | Bolehkah kami mendapat ekspor resmi data ruang (kode, gedung, lantai, kapasitas, jenis)? Siapa pengelolanya? | Real room data instead of synthetic rooms |
| 7 | Apa arti kode ruang seperti CA, CB, CC, dan D.1.13? Apakah satu ruang bisa punya dua kode, misalnya ICCR105 dan CCR 1.05? **Sebagian sudah diketahui** (22 Desember 2026): CA dan CB adalah gedung di Cilibende, dan Gedung Delta ada di Gunung Gede. Masih perlu: di mana Gedung CC, gedung mana yang Delta, dan apa arti D.1.13? | Import rules and the alias table. CA and CB are named on the map |
| 8 | Apakah jadwal disusun sebelum atau sesudah data KRS tersedia? | Whether student conflicts come from curriculum plans or enrolments |

## Bagian akademik (academic office)

| # | Pertanyaan | What it decides |
|---|---|---|
| 9 | Siapa yang menyusun jadwal: pusat, fakultas atau sekolah, atau program studi? Siapa yang menyetujui dan menerbitkan? | Roles and the approval flow |
| 10 | Apa format jadwal yang dipakai sekarang? Bisakah diekspor ke CSV atau XLSX? Boleh kami lihat contoh tanpa nama orang? | The import adapter |
| 11 | Jam berapa kuliah paling pagi dan paling akhir? Apakah ada kelas malam? | Grid limits. IPB's guide says 07.00–18.00, or until 22.00 with the Rector's approval |
| 12 | Berapa lama satu blok praktikum? Apakah selalu setiap minggu? | Block lengths and week patterns. The rule is 170 minutes per SKS per week |
| 13 | Apakah ada praktikum yang harus dijadwalkan setelah kuliahnya? | An ordering rule |
| 14 | Apakah mahasiswa atau dosen pernah dijadwalkan di Bogor dan Sukabumi pada hari yang sama? | The Sukabumi hard rule |
| 15 | Apakah ada batas jam kuliah per hari untuk mahasiswa atau dosen? | A daily load limit |
| 16 | Bolehkah satu unit memakai ruang milik unit lain? Siapa yang diprioritaskan? | Room ownership rules |
| 17 | Bagaimana bentrok mata kuliah mayor, minor, penunjang, dan mengulang ditangani sekarang? | Weights for student conflicts |
| 18 | Bagaimana aturan kuliah pengganti? Siapa yang menyetujui, dan apa batas waktunya? | The make-up class request |
| 19 | Setelah jadwal terbit, perubahan apa yang masih boleh dilakukan, dan sampai kapan? | Cost of changes in repair |
| 20 | Siapa yang berwenang mengizinkan uji coba dan pemakaian data? Apakah IPB punya pejabat pelindungan data pribadi? | Permission before any real data is used |

## Dosen (lecturers)

| # | Pertanyaan | What it decides |
|---|---|---|
| 21 | Pernahkah Anda mengajar berurutan di kampus berbeda? Dari mana ke mana, naik apa, dan berapa menit? | Real travel times |
| 22 | Berapa jeda yang Anda perlukan agar tidak terlambat? | The buffer |
| 23 | Mana yang paling penting bagi Anda: tidak pindah kampus, jadwal padat tanpa jeda kosong, hari tertentu kosong, atau jam tertentu? Mohon urutkan. | Soft constraint weights |
| 24 | Informasi ketersediaan apa yang tidak ingin Anda perlihatkan kepada orang lain? | Privacy of availability |
| 25 | Bagaimana Anda mencari waktu dan ruang untuk kuliah pengganti sekarang? | The suggestion feature |
| 26 | Apakah Anda perlu waktu persiapan di ruang atau laboratorium sebelum kelas? | Setup time |

## Mahasiswa (students)

| # | Pertanyaan | What it decides |
|---|---|---|
| 27 | Anda kuliah di kampus mana saja dalam seminggu, dan naik apa? | Mode assumptions |
| 28 | Dalam sebulan terakhir, berapa kali Anda terlambat karena pindah kampus atau gedung? Dari mana ke mana? | Size of the problem |
| 29 | Di Dramaga, perpindahan gedung mana yang tidak cukup dengan jeda yang ada? | Which routes to measure first |
| 30 | Berapa lama biasanya Anda menunggu bus kampus atau bus Si Bolang? | Waiting time |
| 31 | Pernahkah Anda batal mengambil mata kuliah karena jadwalnya bentrok? Mata kuliah jenis apa? | Student conflict weights |
| 32 | Saat membuka jadwal di HP, informasi apa yang paling Anda cari? | The next-class card |
| 33 | Apakah Anda memerlukan rute tanpa tangga atau waktu jalan yang lebih lama? Bagaimana sebaiknya aplikasi menanyakannya? | Accessible routes and privacy |

## Pengelola ruang dan transportasi (room managers and campus transport)

| # | Pertanyaan | What it decides |
|---|---|---|
| 34 | Apa saja rute, halte, dan jarak waktu antarbus di Dramaga saat ini? | Campus bus times |
| 35 | Pukul berapa saja bus Si Bolang berangkat dari setiap titik? | Whether the shuttle can be used between classes |
| 36 | Gerbang mana yang boleh dilewati pejalan kaki, motor, dan mobil? Pukul berapa dibuka? | Entry points for routing. Now: the main gate, the BNI gate and the Grab shelter in Dramaga |
| 37 | Bolehkah mahasiswa membawa motor sampai ke gedung fakultas di Dramaga? | Walking time at the Dramaga end. Now: no, only to the places in question 36 |
| 38 | Gedung Zeta berada di Kampus Cilibende atau Gunung Gede? | Two IPB pages disagree |
| 39 | Program studi apa saja yang berkuliah di Kampus Baranangsiang? | Who can get classes there, and who travels between Baranangsiang and other campuses |
| 40 | Apakah luas 14,5 hektare Kampus Gunung Gede sudah termasuk Cilibende? Kalau belum, bolehkah kami mendapat denah resmi beserta batas kampusnya? | The campus outline. The one from OpenStreetMap is 4 hectares smaller than IPB's figure, but together with Cilibende it almost matches |
| 41 | Bolehkah kami mendapat denah dengan nama gedung di Cilibende, Taman Kencana, Sukabumi, dan Gunung Gede, atau memakai data peta IPMaps untuk keperluan ini? | Real building names instead of invented ones such as "Gedung Fiktif A" |
| 42 | Di mana tepatnya Shelter Grab di FEM, dan apakah ojol boleh menurunkan penumpang di tempat lain di Dramaga? | Where rides to and from Dramaga start and end. The spot on my map is a guess |
| 43 | Koridor dan pintu mana di gedung-gedung fakultas Dramaga yang terkunci, dan pukul berapa? | Walking times. Lintas now assumes that people can walk through all buildings that touch |

## Routes to time yourself

Each needs a start and an end at a classroom door, not at a gate. Write down the date, time, mode and minutes. Three runs per route are enough to start. Someone with the scheduler role enters them on the page of the two places, under "Pengukuran".

1. Cilibende, Gedung CB, to Baranangsiang: on foot, then by ojol
2. Cilibende to Gunung Gede: on foot
3. Dramaga to Cilibende: by motorcycle at about 10.00, and again at about 16.00
4. Inside Dramaga: CCR to FPIK, CCR to FEM, SKHB to FMIPA, and FPIK to Fapet, on foot
