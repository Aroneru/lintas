"""Create the room data template (XLSX and CSV) and clearly fake rooms for development.

usage: uv run --with openpyxl data/tools/make_rooms.py data/seed/osm/buildings.csv data/templates data/seed
"""
import csv, pathlib, random, sys
from template import Column, check_row, write_template

CAMPUSES = ["Dramaga", "Baranangsiang", "Gunung Gede", "Cilibende", "Taman Kencana", "Sukabumi", "Lainnya"]
TYPES = ["kelas", "auditorium", "lab komputer", "laboratorium", "studio", "rapat", "lapangan", "lainnya"]
ACCESS = ["ya", "tidak", "tidak tahu"]
STATUS = ["aktif", "renovasi", "tidak dipakai"]
COLUMNS = [
    Column("kode_ruang", True, "Kode ruang persis seperti yang tertulis di jadwal.", 18),
    Column("kampus", True, "Pilih dari daftar.", 17, CAMPUSES),
    Column("gedung", True, "Nama atau kode gedung. Kalau ada beberapa gedung dengan nama yang sama, tulis juga zonanya: Wing 7, zona FPIK.", 24),
    Column("lantai", True, "Angka. Lantai dasar = 1, basement = -1.", 10, numbers=(-5, 60)),
    Column("kapasitas", True, "Jumlah kursi untuk kuliah biasa, bukan kapasitas ujian.", 12, numbers=(1, 5000)),
    Column("jenis_ruang", True, "Pilih dari daftar.", 18, TYPES),
    Column("fasilitas", False, "Pisahkan dengan koma. Contoh: AC, proyektor, papan tulis.", 36),
    Column("akses_kursi_roda", False, "Bisakah kursi roda masuk tanpa melewati tangga? Pilih dari daftar.", 19, ACCESS),
    Column("kode_lain", False, "Kode lain untuk ruang yang sama, jika ada. Pisahkan dengan koma.", 18),
    Column("pengelola", False, "Unit yang mengelola ruang ini.", 26),
    Column("status", False, "Pilih dari daftar. Jika kosong, ruang dianggap aktif.", 15, STATUS),
    Column("catatan", False, "Hal lain yang perlu kami ketahui.", 38),
]
GUIDE = [
    "Isi data ruang di lembar \"Ruang\", satu baris untuk satu ruang. Lembar lain tidak perlu diubah.",
    "Judul kolom berwarna gelap wajib diisi. Judul kolom abu-abu boleh dikosongkan.",
    "Isi hanya sel berwarna kuning muda. Jangan mengubah judul kolom atau urutannya.",
    "Jangan menulis nama orang, nomor telepon, atau data pribadi lain di file ini.",
    "Lihat lembar \"Contoh\" untuk contoh pengisian. Semua data di lembar itu fiktif.",
]
EXAMPLES = [
    ["A 1.05", "Dramaga", "Gedung A", 1, 60, "kelas", "AC, proyektor, papan tulis", "ya", "", "Bagian Sarana", "aktif", ""],
    ["A 2.01", "Dramaga", "Gedung A", 2, 40, "lab komputer", "AC, proyektor, 40 komputer", "tidak tahu", "LAB-201", "Bagian Sarana", "aktif", "Hanya untuk praktikum"],
    ["B 1.02", "Cilibende", "Gedung B", 1, 24, "laboratorium", "wastafel, lemari asam", "tidak", "", "", "renovasi", "Dipakai lagi mulai Februari"],
]
FAKE = {"cilibende": ("CLB", 14), "gunung-gede": ("GNG", 16), "dramaga": ("DRM", 16), "baranangsiang": ("BRN", 6), "sukabumi": ("SKB", 8)}
FAKE_ZONES = {"CCR", "FAPERTA", "FMIPA-T", "FPIK", "FEM"}
SEATS = {"kelas": [40, 50, 60, 80, 100], "lab komputer": [36, 40], "laboratorium": [24, 30], "auditorium": [200]}


def fake_rooms(buildings):
    """Invented rooms placed on real building shapes, so the map has something to show."""
    rng, rows = random.Random(20261218), []
    for campus, (short, count) in FAKE.items():
        usable = [b for b in buildings if b["campus"] == campus and (not b["name"] or b["building"] == "university") and (campus != "dramaga" or b["zone"] in FAKE_ZONES)]
        chosen = sorted(usable, key=lambda b: -int(b["footprint_m2"]))[: max(2, count // 4)]
        for i in range(count):
            building = chosen[i % len(chosen)]
            letter, floor = "ABCDEFGH"[i % len(chosen)], 1 + (i // len(chosen)) % 3
            kind = "auditorium" if i == 0 else rng.choice(["kelas"] * 5 + ["lab komputer", "laboratorium", "laboratorium"])
            rows.append(dict(zip([c.name for c in COLUMNS], [
                f"SIN-{short}-{letter}{floor}.{i // len(chosen) + 1:02d}", campus.replace("-", " ").title(), f"Gedung Fiktif {letter}", floor, rng.choice(SEATS[kind]), kind,
                "AC, proyektor", rng.choice(ACCESS), "", "", "aktif", "DATA SINTETIS, bukan ruang IPB yang sebenarnya"])) | {"sintetis": "ya", "osm_building": building["osm_id"]})
    return rows


if __name__ == "__main__":
    buildings, templates, seed = map(pathlib.Path, sys.argv[1:4])
    write_template(templates, "template-data-ruang", "Template data ruang", GUIDE, "Ruang", COLUMNS, EXAMPLES)
    with open(buildings, encoding="utf-8") as fh:
        rows = fake_rooms(list(csv.DictReader(fh)))
    with open(seed / "rooms_synthetic.csv", "w", newline="", encoding="utf-8") as fh:
        w = csv.DictWriter(fh, rows[0])
        w.writeheader()
        w.writerows(rows)
    for row in rows:
        check_row(row, COLUMNS)
    assert len({r["kode_ruang"] for r in rows}) == len(rows) and all(r["kode_ruang"].startswith("SIN-") and r["sintetis"] == "ya" for r in rows)
    print(f"template: {len(COLUMNS)} columns; synthetic rooms: {len(rows)}", {c: sum(r["kampus"] == c for r in rows) for c in CAMPUSES})
