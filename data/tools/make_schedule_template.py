"""Create the schedule template (XLSX and CSV).

usage: uv run --with openpyxl data/tools/make_schedule_template.py data/templates
"""
import sys
from template import Column, write_template

KINDS = ["kuliah", "praktikum", "responsi"]
DAYS = ["Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"]
ROOM_TYPES = ["kelas", "auditorium", "lab komputer", "laboratorium", "studio", "rapat", "lapangan", "lainnya"]
COLUMNS = [
    Column("kode_mk", True, "Kode mata kuliah.", 12),
    Column("nama_mk", True, "Nama mata kuliah. Kalau satu kode dipakai di beberapa baris, cukup isi namanya di salah satu baris.", 30),
    Column("jenis", True, "Pilih dari daftar.", 12, KINDS),
    Column("sks", False, "SKS untuk jenis ini saja. Kuliah 2 SKS dan praktikum 1 SKS ditulis di dua baris. Wajib diisi kalau jam_selesai kosong.", 7, numbers=(1, 12)),
    Column("semester", False, "Semester kelompoknya, misalnya 3. Wajib diisi kalau kelompok diisi.", 11, numbers=(1, 14)),
    Column("kelompok", False, "Kelompok mahasiswa, misalnya TPL A. Kelompok praktikum: TPL A P1. Kelas gabungan: TPL A; TPL B.", 24),
    Column("peserta", False, "Jumlah mahasiswa di kelas ini, untuk memeriksa apakah ruangnya cukup.", 10, numbers=(1, 5000)),
    Column("dosen", False, "Nama atau kode. Pisahkan dengan titik koma. Kalau bergantian, tulis minggunya: Ani Contoh (1-7); Budi Contoh (9-15).", 36),
    Column("hari", False, "Pilih dari daftar. Kosongkan hari dan jam kalau kelas ini belum dijadwalkan.", 10, DAYS),
    Column("jam_mulai", False, "Misalnya 08:00.", 11),
    Column("jam_selesai", False, "Misalnya 09:40. Kalau kosong, lamanya dihitung dari SKS.", 12),
    Column("ruang", False, "Kode ruang seperti di Lintas. Untuk kelas online tulis: daring. Untuk kelas di luar ruang tulis kampus dan zonanya: lapangan: Dramaga FAPERTA.", 24),
    Column("jenis_ruang", False, "Jenis ruang yang dibutuhkan. Kalau lebih dari satu jenis bisa dipakai: lab komputer; studio.", 18, ROOM_TYPES, several=True),
    Column("fasilitas", False, "Fasilitas yang dibutuhkan. Pisahkan dengan koma. Contoh: proyektor, 40 komputer.", 26),
    Column("minggu", False, "Minggu kalender, misalnya 1-7, 9-15. Minggu 8 adalah UTS. Kosongkan kalau kelasnya setiap minggu.", 12),
]
GUIDE = [
    "Isi jadwal di lembar \"Jadwal\", satu baris untuk satu kelas setiap minggu. Lembar lain tidak perlu diubah.",
    "Judul kolom berwarna gelap wajib diisi. Judul kolom abu-abu boleh dikosongkan, tetapi yang kosong tidak bisa diperiksa.",
    "Isi hanya sel berwarna kuning muda. Jangan mengubah judul kolom.",
    "Jangan menulis data mahasiswa, nomor pegawai, atau nomor telepon. Untuk dosen cukup nama atau kodenya.",
    "Lihat lembar \"Contoh\" untuk contoh pengisian. Semua data di lembar itu fiktif.",
]
EXAMPLES = [
    ["MK101", "Basis Data", "kuliah", 2, 3, "TPL A", 40, "Ani Contoh, M.T.", "Senin", "08:00", "09:40", "A 1.05", "kelas", "proyektor", ""],
    ["MK101", "Basis Data", "praktikum", 1, 3, "TPL A P1", 20, "Budi Contoh (1-7); Citra Contoh (9-15)", "Selasa", "13:00", "", "A 2.01", "lab komputer", "40 komputer", ""],
    ["MK102", "Statistika", "responsi", 1, 3, "TPL A; TPL B", 80, "Citra Contoh", "Rabu", "10:00", "10:50", "daring", "", "", "9-15"],
    ["MK201", "Budi Daya Tanaman", "praktikum", 1, 5, "PVT A P1", 20, "Dodi Contoh", "Sabtu", "08:00", "", "lapangan: Dramaga FAPERTA", "", "", ""],
    ["MK202", "Seminar", "kuliah", 1, 5, "PVT A", 40, "", "", "", "", "", "kelas", "", ""],
]

if __name__ == "__main__":
    write_template(sys.argv[1], "template-jadwal", "Template jadwal", GUIDE, "Jadwal", COLUMNS, EXAMPLES, rows=2000)
    print(f"template: {len(COLUMNS)} columns")
