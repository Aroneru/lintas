"""The files that people fill in: an Excel file with a guide, the input sheet, examples and lists, and the same columns as CSV.

Used by make_rooms.py and make_schedule_template.py.
"""
import csv, pathlib
from typing import NamedTuple
from openpyxl import Workbook, load_workbook
from openpyxl.comments import Comment
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation

BODY, BOLD, WHITE = Font(name="Arial", size=10), Font(name="Arial", size=10, bold=True), Font(name="Arial", size=10, bold=True, color="FFFFFF")
REQUIRED, OPTIONAL, INPUT = PatternFill("solid", fgColor="1F4E5F"), PatternFill("solid", fgColor="6B7C85"), PatternFill("solid", fgColor="FFF9DB")
LINE = Border(*(Side(style="thin", color="D5DADD"),) * 4)


class Column(NamedTuple):
    name: str
    required: bool
    explanation: str
    width: int
    choices: list[str] = []
    numbers: tuple[int, int] | None = None  # the lowest and the highest
    several: bool = False                   # a cell can have more than one of the choices


def header(ws, row, columns):
    for i, column in enumerate(columns, 1):
        cell = ws.cell(row, i, column.name)
        cell.font, cell.fill, cell.border = WHITE, REQUIRED if column.required else OPTIONAL, LINE
        cell.alignment = Alignment(vertical="center")
        cell.comment = Comment(("Wajib diisi. " if column.required else "Boleh kosong. ") + column.explanation, "Template")
        ws.column_dimensions[get_column_letter(i)].width = column.width
    ws.row_dimensions[row].height = 22


def guide(ws, title, lines, columns):
    ws.title = "Petunjuk"
    ws.cell(1, 1, title).font = Font(name="Arial", size=14, bold=True)
    for r, text in enumerate(lines, 2):
        ws.cell(r, 1, text).font = BODY
    top = len(lines) + 3
    for c, text in enumerate(("Kolom", "Wajib", "Penjelasan", "Pilihan"), 1):
        cell = ws.cell(top, c, text)
        cell.font, cell.fill, cell.border = WHITE, REQUIRED, LINE
    for r, column in enumerate(columns, top + 1):
        for c, text in enumerate((column.name, "ya" if column.required else "tidak", column.explanation, ", ".join(column.choices)), 1):
            cell = ws.cell(r, c, text)
            cell.font, cell.border, cell.alignment = BOLD if c == 1 else BODY, LINE, Alignment(wrap_text=True, vertical="top")
    for letter, width in zip("ABCD", (21, 9, 58, 62)):
        ws.column_dimensions[letter].width = width
    ws.sheet_view.showGridLines = False


def rules(ws, options, columns, rows):
    """Lists to choose from, and limits for numbers."""
    lists = 0
    for column, letter in zip(columns, map(get_column_letter, range(1, len(columns) + 1))):
        if column.choices:
            lists += 1
            source = get_column_letter(lists)
            options.cell(1, lists, column.name).font = BOLD
            for r, value in enumerate(column.choices, 2):
                options.cell(r, lists, value).font = BODY
            options.column_dimensions[source].width = 20
            rule = DataValidation(type="list", formula1=f"Pilihan!${source}$2:${source}${len(column.choices) + 1}", allow_blank=True)
            rule.error = "Pilih salah satu nilai dari daftar."
        elif column.numbers:
            low, high = column.numbers
            rule = DataValidation(type="whole", operator="between", formula1=str(low), formula2=str(high), allow_blank=True)
            rule.error = f"Isi dengan angka bulat antara {low} dan {high}."
        else:
            continue
        rule.errorTitle, rule.showErrorMessage = "Nilai tidak sesuai", not column.several
        ws.add_data_validation(rule)
        rule.add(f"{letter}2:{letter}{rows + 1}")


def write_template(folder, name, title, lines, sheet, columns, examples, rows=1000):
    """Write <name>.xlsx, with so many rows prepared for input, and <name>.csv."""
    path, names = pathlib.Path(folder) / name, [column.name for column in columns]
    path.parent.mkdir(parents=True, exist_ok=True)
    wb = Workbook()
    guide(wb.active, title, lines, columns)
    entry, sample, options = wb.create_sheet(sheet), wb.create_sheet("Contoh"), wb.create_sheet("Pilihan")
    header(entry, 1, columns)
    header(sample, 2, columns)
    sample.cell(1, 1, "Semua data di lembar ini fiktif dan tidak akan diimpor.").font = BOLD
    for r, row in enumerate(examples, 3):
        for c, value in enumerate(row, 1):
            cell = sample.cell(r, c, value or None)
            cell.font, cell.border = BODY, LINE
    for r in range(2, rows + 2):
        for c, column in enumerate(columns, 1):
            cell = entry.cell(r, c)
            cell.font, cell.fill, cell.border = BODY, INPUT, LINE
            if not column.numbers:
                cell.number_format = "@"  # or Excel makes 1.1 of the code 1.10, and a date of 3-10
    rules(entry, options, columns, rows)
    entry.freeze_panes, sample.freeze_panes = "B2", "B3"
    entry.auto_filter.ref = f"A1:{get_column_letter(len(columns))}{rows + 1}"
    for ws in (wb["Petunjuk"], entry, sample):
        ws.page_setup.orientation, ws.page_setup.paperSize, ws.page_setup.fitToWidth, ws.page_setup.fitToHeight = "landscape", 9, 1, 0
        ws.sheet_properties.pageSetUpPr.fitToPage = True
    wb.save(path.with_suffix(".xlsx"))
    with open(path.with_suffix(".csv"), "w", newline="", encoding="utf-8-sig") as fh:
        csv.writer(fh).writerow(names)

    # checks: the sheets agree with each other, and the examples with the rules
    wb = load_workbook(path.with_suffix(".xlsx"))
    assert wb.sheetnames == ["Petunjuk", sheet, "Contoh", "Pilihan"]
    assert [c.value for c in wb[sheet][1]] == names == [c.value for c in wb["Contoh"][2]]
    assert len(wb[sheet].data_validations.dataValidation) == sum(bool(c.choices or c.numbers) for c in columns)
    assert all(len(row) == len(columns) for row in examples)
    for row in examples:
        check_row(dict(zip(names, row)), columns)


def check_row(row, columns):
    for column in columns:
        value = row[column.name]
        assert value != "" or not column.required, (column.name, row)
        if value != "" and column.choices:
            assert all(part.strip() in column.choices for part in (str(value).split(";") if column.several else [value])), (column.name, row)
        if value != "" and column.numbers:
            assert column.numbers[0] <= int(value) <= column.numbers[1], (column.name, row)
