<?php

namespace App\Support;

use ZipArchive;

/**
 * Just enough of the .xlsx format to hand a table to Excel: one or more
 * sheets of rows, a bold header row, numbers stored as numbers. Saves pulling
 * in PhpSpreadsheet for what is a CSV with manners.
 *
 *     (new SimpleXlsx)->sheet('Invoices', $header, $rows)->download('invoices.xlsx');
 */
class SimpleXlsx
{
    protected $sheets = [];

    /**
     * @param  array  $header  column titles
     * @param  iterable  $rows  each an array of scalars; ints and floats are written as numbers
     * @param  array  $footer  an optional bold last row, for totals
     */
    public function sheet($name, array $header, iterable $rows, array $footer = [])
    {
        // Excel refuses sheet names over 31 characters or with []:*?/\ in them.
        $name = mb_substr(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name), 0, 31) ?: 'Sheet'.(count($this->sheets) + 1);

        $this->sheets[] = compact('name', 'header', 'rows', 'footer');

        return $this;
    }

    public function download($filename)
    {
        $path = $this->save(tempnam(sys_get_temp_dir(), 'xlsx'));

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function save($path)
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());

        foreach ($this->sheets as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->worksheet($sheet));
        }

        $zip->close();

        return $path;
    }

    protected function contentTypes()
    {
        $sheets = '';

        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheets
            .'</Types>';
    }

    protected function workbook()
    {
        $sheets = '';

        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    protected function workbookRels()
    {
        $rels = '';

        foreach ($this->sheets as $index => $sheet) {
            $rels .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }

        $styles = count($this->sheets) + 1;

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'<Relationship Id="rId'.$styles.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /**
     * Style 0 plain, 1 bold header on a tint, 2 number with two decimals,
     * 3 bold number for the totals row, 4 bold text for the totals row.
     */
    protected function styles()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8F1FF"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="164" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs></styleSheet>';
    }

    protected function worksheet(array $sheet)
    {
        $rows = [];
        $rows[] = $this->row(1, $sheet['header'], true);

        $number = 2;
        $widths = array_map(fn ($title) => mb_strlen((string) $title), $sheet['header']);

        foreach ($sheet['rows'] as $row) {
            $row = array_values((array) $row);
            foreach ($row as $i => $value) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strlen((string) $value));
            }
            $rows[] = $this->row($number++, $row);
        }

        if ($sheet['footer']) {
            $rows[] = $this->row($number, $sheet['footer'], true);
        }

        $cols = '';
        foreach ($widths as $i => $width) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.min(60, max(10, $width + 3)).'" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.implode('', $rows).'</sheetData></worksheet>';
    }

    protected function row($number, array $values, $bold = false)
    {
        $cells = '';

        foreach (array_values($values) as $i => $value) {
            $ref = $this->column($i).$number;

            if (is_int($value) || is_float($value)) {
                $cells .= '<c r="'.$ref.'" s="'.($bold ? 3 : 2).'"><v>'.$value.'</v></c>';
            } elseif ($value === null || $value === '') {
                $cells .= $bold ? '<c r="'.$ref.'" s="4"/>' : '';
            } else {
                $cells .= '<c r="'.$ref.'" t="inlineStr"'.($bold ? ' s="'.($number === 1 ? 1 : 4).'"' : '').'><is><t xml:space="preserve">'
                    .$this->escape((string) $value).'</t></is></c>';
            }
        }

        return '<row r="'.$number.'">'.$cells.'</row>';
    }

    protected function column($index)
    {
        $name = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26).$name;
        }

        return $name;
    }

    protected function escape($value)
    {
        // Strip the control characters XML 1.0 cannot carry at all.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
