<?php

namespace App\Support;

use ZipArchive;

/**
 * An Excel file of one or more designed sheets (App\Support\XlsxSheet), sharing one set of styles.
 * Cells can link to other sheets of the file (XlsxSheet::link).
 */
class XlsxBook
{
    /** @param  list<XlsxSheet>  $sheets */
    public function __construct(private array $sheets) {}

    public function bytes(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($this->files() as $file => $content) {
            $zip->addFromString($file, $content);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $sheetType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml';

        $overrides = '';
        $sheets = '';
        $rels = '';
        $defined = '';
        $files = [];
        $used = [];
        foreach ($this->sheets as $i => $sheet) {
            $n = $i + 1;
            $name = $sheet->name();
            // sheet names must differ
            while (isset($used[mb_strtolower($name)])) {
                $name = mb_substr($name, 0, 28).' '.$n;
            }
            $used[mb_strtolower($name)] = true;
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="'.$sheetType.'"/>';
            $sheets .= '<sheet name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            if ($titles = $sheet->printTitles()) {
                $defined .= '<definedName name="_xlnm.Print_Titles" localSheetId="'.$i.'">'.htmlspecialchars($titles, ENT_XML1, 'UTF-8').'</definedName>';
            }
            $files['xl/worksheets/sheet'.$n.'.xml'] = $head.$sheet->sheet();
        }
        $count = count($this->sheets);

        return [
            '[Content_Types].xml' => $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .$overrides
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $head.'<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><workbookPr/><bookViews><workbookView activeTab="0"/></bookViews>'
                .'<sheets>'.$sheets.'</sheets>'.($defined !== '' ? '<definedNames>'.$defined.'</definedNames>' : '').'<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
            'xl/_rels/workbook.xml.rels' => $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .$rels.'<Relationship Id="rId'.($count + 1).'" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $head.XlsxSheet::styles(),
        ] + $files;
    }
}
