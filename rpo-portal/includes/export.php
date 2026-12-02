<?php
/**
 * RPO Portal — Export helpers (CSV and real .xlsx, no external libraries)
 *
 * The .xlsx writer builds the OpenXML package with a tiny "stored" ZIP
 * writer, so it works on any PHP install — no Composer, no ZipArchive.
 */

/** Make a cell value safe for spreadsheet apps (blocks =, +, -, @ formula injection). */
function export_cell($v): string {
    $v = (string) ($v ?? '');
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v)) {
        return "'" . $v;
    }
    return $v;
}

/** Pretty-print DB values: enum slugs become Title Case. */
function export_prettify(string $column, $value) {
    if (in_array($column, ['status', 'category'], true) && is_string($value)) {
        return ucwords(str_replace('_', ' ', $value));
    }
    return $value;
}

/** Stream a single dataset as CSV (UTF-8 with BOM so Excel reads accents/ñ correctly). */
function export_csv_download(string $filename, array $columns, array $rows): void {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $columns);
    foreach ($rows as $row) {
        $line = [];
        foreach ($row as $k => $v) $line[] = export_cell(export_prettify((string) $k, $v));
        fputcsv($out, $line);
    }
    fclose($out);
}

/* ── Minimal ZIP writer (method 0 = stored) ─────────────────── */

function export_zip(array $files): string {
    $data = ''; $central = ''; $offset = 0; $count = 0;
    foreach ($files as $name => $content) {
        $crc  = crc32($content);
        $size = strlen($content);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0) . $name;
        $data .= $local . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21, $crc, $size, $size,
                         strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local) + $size;
        $count++;
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
    return $data . $central . $end;
}

function export_xml(string $s): string {
    // Strip characters that are illegal in XML 1.0, then escape.
    $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function export_col_letter(int $i): string {
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + (($i - 1) % 26)) . $s;
    return $s;
}

/** Safe UTF-8 truncation that doesn't depend on the mbstring extension. */
function export_truncate(string $s, int $chars): string {
    return preg_match('/^.{0,' . max($chars, 0) . '}/us', $s, $m) ? $m[0] : substr($s, 0, $chars);
}

function export_sheet_name(string $name, array &$used): string {
    $name = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name);
    $name = export_truncate(trim($name), 31);
    if ($name === '') $name = 'Sheet';
    $base = $name; $n = 2;
    while (in_array(strtolower($name), $used, true)) {
        $suffix = ' ' . $n++;
        $name = export_truncate($base, 31 - strlen($suffix)) . $suffix;
    }
    $used[] = strtolower($name);
    return $name;
}

/**
 * Build an .xlsx workbook.
 *
 * @param array $sheets list of ['title'=>string, 'columns'=>string[], 'rows'=>array[]]
 * @param string $note  optional line placed above each table (e.g. the date range)
 */
function export_xlsx_build(array $sheets, string $note = ''): string {
    $files = [];
    $ct  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wb  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $used = [];

    foreach (array_values($sheets) as $i => $sheet) {
        $n    = $i + 1;
        $name = export_sheet_name($sheet['title'], $used);
        $cols = $sheet['columns'];
        $keys = $sheet['rows'] ? array_keys($sheet['rows'][0]) : [];

        $rowsXml = ''; $r = 1;
        if ($note !== '') {
            $rowsXml .= '<row r="' . $r . '"><c r="A' . $r . '" s="3" t="inlineStr"><is><t>' . export_xml($note) . '</t></is></c></row>';
            $r += 2; // blank spacer row
        }
        $rowsXml .= '<row r="' . $r . '">';
        foreach ($cols as $c => $label) {
            $rowsXml .= '<c r="' . export_col_letter($c) . $r . '" s="1" t="inlineStr"><is><t>' . export_xml((string) $label) . '</t></is></c>';
        }
        $rowsXml .= '</row>';
        $headerRow = $r;

        foreach ($sheet['rows'] as $row) {
            $r++;
            $rowsXml .= '<row r="' . $r . '">';
            $c = 0;
            foreach ($row as $k => $v) {
                $v   = export_prettify((string) $k, $v);
                $ref = export_col_letter($c++) . $r;
                if (is_int($v) || (is_string($v) && preg_match('/^-?\d{1,15}$/', $v) && $k !== 'id' && stripos((string) $k, 'id') === false && $v[0] !== '0')) {
                    $rowsXml .= '<c r="' . $ref . '"><v>' . (int) $v . '</v></c>';
                } else {
                    $rowsXml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . export_xml(export_cell($v)) . '</t></is></c>';
                }
            }
            $rowsXml .= '</row>';
        }

        $lastCol = export_col_letter(max(count($cols), 1) - 1);
        $widths  = '';
        foreach ($cols as $c => $label) {
            $w = in_array($label, ['Title', 'Purpose'], true) ? 48 : max(14, min(34, strlen((string) $label) + 6));
            $widths .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $files["xl/worksheets/sheet$n.xml"] =
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
          . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
          . '<cols>' . $widths . '</cols><sheetData>' . $rowsXml . '</sheetData>'
          . ($sheet['rows'] ? '<autoFilter ref="A' . $headerRow . ':' . $lastCol . $r . '"/>' : '')
          . '</worksheet>';

        $ct  .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb  .= '<sheet name="' . export_xml($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $total = count($sheets);
    $rel  .= '<Relationship Id="rId' . ($total + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

    // Styles: 0 default, 1 bold white on CJC maroon (header), 2 bold, 3 italic grey note.
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><i/><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF7A1218"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $files['[Content_Types].xml']        = $ct . '</Types>';
    $files['_rels/.rels']                = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $files['xl/workbook.xml']            = $wb . '</sheets></workbook>';
    $files['xl/_rels/workbook.xml.rels'] = $rel;
    $files['xl/styles.xml']              = $styles;

    // [Content_Types].xml must come first in the archive.
    $ordered = ['[Content_Types].xml' => $files['[Content_Types].xml']];
    foreach ($files as $k => $v) if ($k !== '[Content_Types].xml') $ordered[$k] = $v;
    return export_zip($ordered);
}

function export_xlsx_download(string $filename, array $sheets, string $note = ''): void {
    $bin = export_xlsx_build($sheets, $note);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $bin;
}
