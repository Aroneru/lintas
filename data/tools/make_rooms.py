"""Create the room data template (XLSX and CSV) and clearly fake rooms for development.

usage: uv run --with openpyxl data/tools/make_rooms.py data/seed/osm/buildings.csv data/templates data/seed
"""
import csv, pathlib, random, sys
from openpyxl import Workbook, load_workbook
from openpyxl.comments import Comment
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation

CAMPUSES = ["Dramaga", "Baranangsiang", "Gunung Gede", "Cilibende", "Taman Kencana", "Sukabumi", "Lainnya"]
TYPES = ["kelas", "auditorium", "lab komputer", "laboratorium", "studio", "rapat", "lapangan", "lainnya"]
ACCESS = ["ya", "tidak", "tidak tahu"]
STATUS = ["aktif", "renovasi", "tidak dipakai"]
COLUMNS = [  # name, required, explanation, width, allowed values
    ("kode_ruang", True, "Kode ruang persis seperti yang tertulis di jadwal.", 18, None),
    ("kampus", True, "Pilih dari daftar.", 17, CAMPUSES),
    ("gedung", True, "Nama atau kode gedung. Kalau ada beberapa gedung dengan nama yang sama, tulis juga zonanya: Wing 7, zona FPIK.", 24, None),
    ("lantai", True, "Angka. Lantai dasar = 1, basement = -1.", 10, None),
    ("kapasitas", True, "Jumlah kursi untuk kuliah biasa, bukan kapasitas ujian.", 12, None),
    ("jenis_ruang", True, "Pilih dari daftar.", 18, TYPES),
    ("fasilitas", False, "Pisahkan dengan koma. Contoh: AC, proyektor, papan tulis.", 36, None),
    ("akses_kursi_roda", False, "Bisakah kursi roda masuk tanpa melewati tangga? Pilih dari daftar.", 19, ACCESS),
    ("kode_lain", False, "Kode lain untuk ruang yang sama, jika ada. Pisahkan dengan koma.", 18, None),
    ("pengelola", False, "Unit yang mengelola ruang ini.", 26, None),
    ("status", False, "Pilih dari daftar. Jika kosong, ruang dianggap aktif.", 15, STATUS),
    ("catatan", False, "Hal lain yang perlu kami ketahui.", 38, None),
]
EXAMPLES = [
    ["A 1.05", "Dramaga", "Gedung A", 1, 60, "kelas", "AC, proyektor, papan tulis", "ya", "", "Bagian Sarana", "aktif", ""],
    ["A 2.01", "Dramaga", "Gedung A", 2, 40, "lab komputer", "AC, proyektor, 40 komputer", "tidak tahu", "LAB-201", "Bagian Sarana", "aktif", "Hanya untuk praktikum"],
    ["B 1.02", "Cilibende", "Gedung B", 1, 24, "laboratorium", "wastafel, lemari asam", "tidak", "", "", "renovasi", "Dipakai lagi mulai Februari"],
]
NUMBERS = ("lantai", "kapasitas")
ROWS = 1000                  # rows prepared for input
FAKE = {"cilibende": ("CLB", 14), "gunung-gede": ("GNG", 16), "dramaga": ("DRM", 16), "baranangsiang": ("BRN", 6), "sukabumi": ("SKB", 8)}
FAKE_ZONES = {"CCR", "FAPERTA", "FMIPA-T", "FPIK", "FEM"}
SEATS = {"kelas": [40, 50, 60, 80, 100], "lab komputer": [36, 40], "laboratorium": [24, 30], "auditorium": [200]}

BODY, BOLD, WHITE = Font(name="Arial", size=10), Font(name="Arial", size=10, bold=True), Font(name="Arial", size=10, bold=True, color="FFFFFF")
REQUIRED, OPTIONAL, INPUT = PatternFill("solid", fgColor="1F4E5F"), PatternFill("solid", fgColor="6B7C85"), PatternFill("solid", fgColor="FFF9DB")
LINE = Border(*(Side(style="thin", color="D5DADD"),) * 4)


def header(ws, row):
    for i, (name, required, explanation, width, _) in enumerate(COLUMNS, 1):
        cell = ws.cell(row, i, name)
        cell.font, cell.fill, cell.border = WHITE, REQUIRED if required else OPTIONAL, LINE
        cell.alignment = Alignment(vertical="center")
        cell.comment = Comment(("Wajib diisi. " if required else "Boleh kosong. ") + explanation, "Template")
        ws.column_dimensions[get_column_letter(i)].width = width
    ws.row_dimensions[row].height = 22


def build_template(path):
    wb = Workbook()
    guide = wb.active
    guide.title = "Petunjuk"
    lines = [("Template data ruang", Font(name="Arial", size=14, bold=True)),
             ("Isi data ruang di lembar \"Ruang\", satu baris untuk satu ruang. Lembar lain tidak perlu diubah.", BODY),
             ("Judul kolom berwarna gelap wajib diisi. Judul kolom abu-abu boleh dikosongkan.", BODY),
             ("Isi hanya sel berwarna kuning muda. Jangan mengubah judul kolom atau urutannya.", BODY),
             ("Jangan menulis nama orang, nomor telepon, atau data pribadi lain di file ini.", BODY),
             ("Lihat lembar \"Contoh\" untuk contoh pengisian. Semua data di lembar itu fiktif.", BODY)]
    for r, (text, font) in enumerate(lines, 1):
        guide.cell(r, 1, text).font = font
    top = len(lines) + 2
    for c, text in enumerate(("Kolom", "Wajib", "Penjelasan", "Pilihan"), 1):
        cell = guide.cell(top, c, text)
        cell.font, cell.fill, cell.border = WHITE, REQUIRED, LINE
    for r, (name, required, explanation, _, allowed) in enumerate(COLUMNS, top + 1):
        for c, text in enumerate((name, "ya" if required else "tidak", explanation, ", ".join(allowed or [])), 1):
            cell = guide.cell(r, c, text)
            cell.font, cell.border, cell.alignment = BOLD if c == 1 else BODY, LINE, Alignment(wrap_text=True, vertical="top")
    for column, width in zip("ABCD", (21, 9, 58, 62)):
        guide.column_dimensions[column].width = width
    guide.sheet_view.showGridLines = False

    rooms, sample, options = wb.create_sheet("Ruang"), wb.create_sheet("Contoh"), wb.create_sheet("Pilihan")
    header(rooms, 1)
    header(sample, 2)
    sample.cell(1, 1, "Semua data di lembar ini fiktif dan tidak akan diimpor.").font = BOLD
    for r, row in enumerate(EXAMPLES, 3):
        for c, value in enumerate(row, 1):
            cell = sample.cell(r, c, value or None)
            cell.font, cell.border = BODY, LINE
    for r in range(2, ROWS + 2):
        for c in range(1, len(COLUMNS) + 1):
            cell = rooms.cell(r, c)
            cell.font, cell.fill, cell.border = BODY, INPUT, LINE
            if COLUMNS[c - 1][0] not in NUMBERS:
                cell.number_format = "@"  # or Excel makes 1.1 of the code 1.10, and a date of 3-10
    lists = 0
    for c, (name, _, _, _, allowed) in enumerate(COLUMNS, 1):
        letter = get_column_letter(c)
        if allowed:
            lists += 1
            source = get_column_letter(lists)
            options.cell(1, lists, name).font = BOLD
            for r, value in enumerate(allowed, 2):
                options.cell(r, lists, value).font = BODY
            options.column_dimensions[source].width = 20
            rule = DataValidation(type="list", formula1=f"Pilihan!${source}$2:${source}${len(allowed) + 1}", allow_blank=True)
            rule.error = "Pilih salah satu nilai dari daftar."
        elif name in NUMBERS:
            low, high = (-5, 60) if name == "lantai" else (1, 5000)
            rule = DataValidation(type="whole", operator="between", formula1=str(low), formula2=str(high), allow_blank=True)
            rule.error = f"Isi dengan angka bulat antara {low} dan {high}."
        else:
            continue
        rule.errorTitle, rule.showErrorMessage = "Nilai tidak sesuai", True
        rooms.add_data_validation(rule)
        rule.add(f"{letter}2:{letter}{ROWS + 1}")
    rooms.freeze_panes, sample.freeze_panes = "B2", "B3"
    rooms.auto_filter.ref = f"A1:{get_column_letter(len(COLUMNS))}{ROWS + 1}"
    for ws in (guide, rooms, sample):
        ws.page_setup.orientation, ws.page_setup.paperSize, ws.page_setup.fitToWidth, ws.page_setup.fitToHeight = "landscape", 9, 1, 0
        ws.sheet_properties.pageSetUpPr.fitToPage = True
    wb.save(path)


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
            rows.append(dict(zip([c[0] for c in COLUMNS], [
                f"SIN-{short}-{letter}{floor}.{i // len(chosen) + 1:02d}", campus.replace("-", " ").title(), f"Gedung Fiktif {letter}", floor, rng.choice(SEATS[kind]), kind,
                "AC, proyektor", rng.choice(ACCESS), "", "", "aktif", "DATA SINTETIS, bukan ruang IPB yang sebenarnya"])) | {"sintetis": "ya", "osm_building": building["osm_id"]})
    return rows


if __name__ == "__main__":
    buildings, templates, seed = map(pathlib.Path, sys.argv[1:4])
    templates.mkdir(parents=True, exist_ok=True)
    names = [c[0] for c in COLUMNS]
    build_template(templates / "template-data-ruang.xlsx")
    with open(templates / "template-data-ruang.csv", "w", newline="", encoding="utf-8-sig") as fh:
        csv.writer(fh).writerow(names)
    with open(buildings, encoding="utf-8") as fh:
        rows = fake_rooms(list(csv.DictReader(fh)))
    with open(seed / "rooms_synthetic.csv", "w", newline="", encoding="utf-8") as fh:
        w = csv.DictWriter(fh, rows[0])
        w.writeheader()
        w.writerows(rows)
    # checks: the files agree with each other and with the allowed values
    wb = load_workbook(templates / "template-data-ruang.xlsx")
    assert wb.sheetnames == ["Petunjuk", "Ruang", "Contoh", "Pilihan"]
    assert [c.value for c in wb["Ruang"][1]] == names == [c.value for c in wb["Contoh"][2]]
    assert len(wb["Ruang"].data_validations.dataValidation) == 6
    assert all(len(e) == len(COLUMNS) for e in EXAMPLES)
    for row in rows + [dict(zip(names, e)) for e in EXAMPLES]:
        for name, required, _, _, allowed in COLUMNS:
            assert row[name] != "" or not required, (name, row)
            assert not allowed or row[name] in allowed, (name, row)
    assert len({r["kode_ruang"] for r in rows}) == len(rows) and all(r["kode_ruang"].startswith("SIN-") and r["sintetis"] == "ya" for r in rows)
    print(f"template: {len(COLUMNS)} columns; synthetic rooms: {len(rows)}", {c: sum(r["kampus"] == c for r in rows) for c in CAMPUSES})
