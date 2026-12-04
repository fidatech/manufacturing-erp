<?php

namespace App\Support;


/**
 * A designed Excel sheet without any library: styled cells, merged cells, formulas with their values,
 * column widths, frozen rows, conditional colours and an A4 print setup.
 *
 *   $x = new XlsxSheet('Materials', rtl: false);
 *   $x->widths([5, 30, 12])->set('A1', 'Title', 'title')->merge('A1:C1')->height(1, 30);
 *   $x->set('C5', '80', 'input', number: true);
 *   $x->formula('D9', 'C9*$C$5', '120', 'qty');
 *   return $x->bytes();
 *
 * Style names are listed in STYLES below; each is one entry of the file's cellXfs, in that order.
 */
class XlsxSheet
{
    /** Style name => [font, fill, border, number format, horizontal (null: start of the line), wrap, vertical] */
    private const STYLES = [
        'normal' => [0, 0, 0, 0, null, false, 'center'],
        'title' => [2, 2, 0, 0, null, false, 'center'],
        'subtitle' => [3, 3, 0, 0, null, false, 'center'],
        'label' => [1, 4, 1, 0, null, true, 'center'],
        'value' => [1, 0, 1, 0, null, true, 'center'],
        'value_num' => [1, 0, 1, 164, 'right', false, 'center'],
        'value_money' => [1, 0, 1, 165, 'right', false, 'center'],
        'input' => [5, 5, 2, 164, 'right', false, 'center'],
        'head' => [4, 2, 1, 0, 'center', true, 'center'],
        'text' => [0, 0, 1, 0, null, true, 'center'],
        'center' => [0, 0, 1, 0, 'center', false, 'center'],
        'qty' => [0, 0, 1, 164, 'right', false, 'center'],
        'money' => [0, 0, 1, 165, 'right', false, 'center'],
        'qty_bold' => [1, 0, 1, 164, 'right', false, 'center'],
        'muted' => [6, 0, 1, 0, null, false, 'center'],
        'muted_qty' => [6, 0, 1, 164, 'right', false, 'center'],
        'total_label' => [1, 6, 3, 0, 'right', false, 'center'],
        'total_money' => [1, 6, 3, 165, 'right', false, 'center'],
        'total_blank' => [1, 6, 3, 0, null, false, 'center'],
        'note' => [6, 0, 0, 0, null, true, 'center'],
        'good' => [7, 7, 1, 0, 'center', false, 'center'],
        'bad' => [8, 8, 1, 0, 'center', false, 'center'],
        'link' => [9, 0, 0, 0, null, false, 'center'],
        'link_box' => [9, 0, 1, 0, null, true, 'center'],
        'kpi_label' => [3, 4, 1, 0, null, true, 'center'],
        'kpi_money' => [10, 0, 1, 165, 'right', false, 'center'],
        'kpi_num' => [10, 0, 1, 164, 'right', false, 'center'],
        'section' => [5, 3, 0, 0, null, false, 'center'],
        'pct' => [0, 0, 1, 166, 'right', false, 'center'],
        'pct_bold' => [1, 0, 1, 166, 'right', false, 'center'],
        'money_bold' => [1, 0, 1, 165, 'right', false, 'center'],
        'text_bold' => [1, 0, 1, 0, null, true, 'center'],
        'date' => [0, 0, 1, 0, 'center', false, 'center'],
        'total_num' => [1, 6, 3, 164, 'right', false, 'center'],
        'total_pct' => [1, 6, 3, 166, 'right', false, 'center'],
        'back' => [9, 0, 0, 0, 'right', false, 'center'],
    ];

    private array $cells = [];

    private array $widths = [];

    private array $heights = [];

    private array $merges = [];

    private array $conditions = [];

    private array $links = [];

    private array $bars = [];

    private int $freezeRow = 0;

    private ?string $printTitles = null;

    public function __construct(private string $name, private bool $rtl = false, private bool $landscape = true) {}

    /** @param  list<float|int>  $widths  in characters, from column A */
    public function widths(array $widths): self
    {
        $this->widths = $widths;

        return $this;
    }

    public function height(int $row, float $points): self
    {
        $this->heights[$row] = $points;

        return $this;
    }

    public function set(string $ref, string|int|float|null $value, string $style = 'normal', bool $number = false): self
    {
        $this->cells[$ref] = ['v' => $value === null ? null : (string) $value, 's' => $style, 'n' => $number];

        return $this;
    }

    /** A formula and the value it gives now (Excel shows it before recalculating). */
    public function formula(string $ref, string $formula, string|int|float|null $value, string $style = 'normal', bool $text = false): self
    {
        $this->cells[$ref] = ['f' => $formula, 'v' => $value === null ? null : (string) $value, 's' => $style, 'n' => ! $text];

        return $this;
    }

    /** Merge a range and give every cell of it the same style (so borders and fills cover all of it). */
    public function merge(string $range, ?string $style = null): self
    {
        $this->merges[] = $range;
        if ($style) {
            [$from, $to] = explode(':', $range);
            [$c1, $r1] = self::split($from);
            [$c2, $r2] = self::split($to);
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    $ref = self::column($c).$r;
                    $this->cells[$ref] ??= ['v' => null, 's' => $style, 'n' => false];
                    $this->cells[$ref]['s'] = $style;
                }
            }
        }

        return $this;
    }

    /** Colour a range when a formula is true, e.g. ('A10:K20', '$H10>0', 'bad_row'). */
    public function when(string $range, string $formula, string $look): self
    {
        $this->conditions[] = [$range, $formula, $look];

        return $this;
    }

    /** A cell that opens another sheet of the same file when clicked: link('A5', 'Sales', 'A1'). */
    public function link(string $ref, string $sheet, string $cell = 'A1', ?string $tip = null): self
    {
        $this->links[$ref] = ["'".str_replace("'", "''", self::sheetName($sheet))."'!".$cell, $tip];

        return $this;
    }

    /** A bar inside each cell of a range, as long as its value (a small chart in the table). */
    public function bars(string $range, string $rgb = 'FF60A5FA'): self
    {
        $this->bars[] = [$range, $rgb];

        return $this;
    }

    public function name(): string
    {
        return self::sheetName($this->name);
    }

    /** Rows above this one stay in view while scrolling, and the last of them prints on every page. */
    public function freezeAbove(int $row): self
    {
        $this->freezeRow = $row;
        $this->printTitles = '$'.($row - 1).':$'.($row - 1);

        return $this;
    }

    public function bytes(): string
    {
        return (new XlsxBook([$this]))->bytes();
    }

    /** "'Sales'!$9:$9" for the workbook's print titles, or null. */
    public function printTitles(): ?string
    {
        return $this->printTitles ? "'".str_replace("'", "''", $this->name())."'!".$this->printTitles : null;
    }

    public function sheet(): string
    {
        $styleIndex = array_flip(array_keys(self::STYLES));
        $rows = [];
        foreach ($this->cells as $ref => $cell) {
            [$c, $r] = self::split($ref);
            $rows[$r][$c] = $cell + ['ref' => $ref];
        }
        ksort($rows);

        $data = '';
        foreach ($rows as $r => $cells) {
            ksort($cells);
            $data .= '<row r="'.$r.'"'.(isset($this->heights[$r]) ? ' ht="'.$this->heights[$r].'" customHeight="1"' : '').'>';
            foreach ($cells as $cell) {
                $s = ' s="'.($styleIndex[$cell['s']] ?? 0).'"';
                if (isset($cell['f'])) {
                    $data .= '<c r="'.$cell['ref'].'"'.$s.($cell['n'] ? '' : ' t="str"').'><f>'.self::escape($cell['f']).'</f>'
                        .($cell['v'] !== null && $cell['v'] !== '' ? '<v>'.self::escape($cell['v']).'</v>' : '').'</c>';
                } elseif ($cell['v'] === null || $cell['v'] === '') {
                    $data .= '<c r="'.$cell['ref'].'"'.$s.'/>';
                } elseif ($cell['n'] && is_numeric($cell['v'])) {
                    $data .= '<c r="'.$cell['ref'].'"'.$s.'><v>'.$cell['v'].'</v></c>';
                } else {
                    $data .= '<c r="'.$cell['ref'].'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::escape($cell['v']).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }

        $cols = '';
        foreach ($this->widths as $i => $width) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
        }
        $pane = $this->freezeRow > 1
            ? '<pane ySplit="'.($this->freezeRow - 1).'" topLeftCell="A'.$this->freezeRow.'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A'.$this->freezeRow.'" sqref="A'.$this->freezeRow.'"/>'
            : '';
        $merges = $this->merges ? '<mergeCells count="'.count($this->merges).'">'.implode('', array_map(fn ($m) => '<mergeCell ref="'.$m.'"/>', $this->merges)).'</mergeCells>' : '';

        $looks = array_flip(array_keys(self::LOOKS));
        $conditional = '';
        foreach ($this->conditions as $i => [$range, $formula, $look]) {
            $conditional .= '<conditionalFormatting sqref="'.$range.'"><cfRule type="expression" dxfId="'.($looks[$look] ?? 0).'" priority="'.($i + 1).'"><formula>'.self::escape($formula).'</formula></cfRule></conditionalFormatting>';
        }
        foreach ($this->bars as $i => [$range, $rgb]) {
            $conditional .= '<conditionalFormatting sqref="'.$range.'"><cfRule type="dataBar" priority="'.(count($this->conditions) + $i + 1).'"><dataBar><cfvo type="min"/><cfvo type="max"/><color rgb="'.$rgb.'"/></dataBar></cfRule></conditionalFormatting>';
        }
        $hyperlinks = '';
        foreach ($this->links as $ref => [$location, $tip]) {
            $hyperlinks .= '<hyperlink ref="'.$ref.'" location="'.self::escape($location).'"'.($tip ? ' tooltip="'.self::escape($tip).'"' : '').' display="'.self::escape((string) ($this->cells[$ref]['v'] ?? '')).'"/>';
        }
        $hyperlinks = $hyperlinks !== '' ? '<hyperlinks>'.$hyperlinks.'</hyperlinks>' : '';

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"'.($this->rtl ? ' rightToLeft="1"' : '').'>'.$pane.'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '')
            .'<sheetData>'.$data.'</sheetData>'.$merges.$conditional.$hyperlinks
            .'<printOptions horizontalCentered="1"/>'
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="'.($this->landscape ? 'landscape' : 'portrait').'" fitToWidth="1" fitToHeight="0"/>'
            .'<headerFooter><oddFooter>&amp;L&amp;8'.self::escape($this->name).'&amp;R&amp;8&amp;P / &amp;N</oddFooter></headerFooter>'
            .'</worksheet>';
    }

    /** Conditional looks (dxfs): a whole row light red, bold red text. */
    public const LOOKS = [
        'bad_row' => '<dxf><font><color rgb="FF9F1239"/></font><fill><patternFill patternType="solid"><bgColor rgb="FFFFF1F2"/></patternFill></fill></dxf>',
        'bad' => '<dxf><font><b/><color rgb="FFB91C1C"/></font><fill><patternFill patternType="solid"><bgColor rgb="FFFEE2E2"/></patternFill></fill></dxf>',
        'good' => '<dxf><font><b/><color rgb="FF166534"/></font><fill><patternFill patternType="solid"><bgColor rgb="FFDCFCE7"/></patternFill></fill></dxf>',
    ];

    public static function styles(): string
    {
        $navy = 'FF1E3A8A';
        $line = 'FFCBD5E1';
        $fonts = [
            '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>',              // 0 body
            '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>',          // 1 bold
            '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',          // 2 title
            '<font><sz val="10"/><color rgb="FF334155"/><name val="Calibri"/><family val="2"/></font>',              // 3 subtitle
            '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',          // 4 head
            '<font><b/><sz val="12"/><color rgb="FF1E3A8A"/><name val="Calibri"/><family val="2"/></font>',          // 5 input
            '<font><i/><sz val="9"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font>',           // 6 muted
            '<font><b/><sz val="10"/><color rgb="FF166534"/><name val="Calibri"/><family val="2"/></font>',          // 7 good
            '<font><b/><sz val="10"/><color rgb="FFB91C1C"/><name val="Calibri"/><family val="2"/></font>',          // 8 bad
            '<font><u/><sz val="10"/><color rgb="FF2563EB"/><name val="Calibri"/><family val="2"/></font>',          // 9 link
            '<font><b/><sz val="15"/><color rgb="FF1E3A8A"/><name val="Calibri"/><family val="2"/></font>',         // 10 big figure
        ];
        $solid = fn (string $rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        $fills = [
            '<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>',
            $solid($navy),       // 2 title and table head
            $solid('FFE0E7FF'),  // 3 subtitle band
            $solid('FFF1F5F9'),  // 4 labels
            $solid('FFFEF3C7'),  // 5 the box to type in
            $solid('FFE2E8F0'),  // 6 total
            $solid('FFDCFCE7'),  // 7 good
            $solid('FFFEE2E2'),  // 8 bad
        ];
        $thin = '<left style="thin"><color rgb="'.$line.'"/></left><right style="thin"><color rgb="'.$line.'"/></right><top style="thin"><color rgb="'.$line.'"/></top><bottom style="thin"><color rgb="'.$line.'"/></bottom><diagonal/>';
        $borders = [
            '<border><left/><right/><top/><bottom/><diagonal/></border>',
            '<border>'.$thin.'</border>',
            '<border><left style="medium"><color rgb="FFD97706"/></left><right style="medium"><color rgb="FFD97706"/></right><top style="medium"><color rgb="FFD97706"/></top><bottom style="medium"><color rgb="FFD97706"/></bottom><diagonal/></border>',
            '<border><left style="thin"><color rgb="'.$line.'"/></left><right style="thin"><color rgb="'.$line.'"/></right><top style="medium"><color rgb="'.$navy.'"/></top><bottom style="medium"><color rgb="'.$navy.'"/></bottom><diagonal/></border>',
        ];

        $xfs = '';
        foreach (self::STYLES as [$font, $fill, $border, $format, $horizontal, $wrap, $vertical]) {
            $xfs .= '<xf numFmtId="'.$format.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1">'
                // a little room inside the cell at the side the text or number leans to
                .'<alignment'.($horizontal ? ' horizontal="'.$horizontal.'"' : '').' vertical="'.$vertical.'"'.($wrap ? ' wrapText="1"' : '').($horizontal !== 'center' ? ' indent="1"' : '').'/></xf>';
        }

        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.####;-#,##0.####;&quot;–&quot;"/><numFmt numFmtId="165" formatCode="#,##0.00;-#,##0.00;&quot;–&quot;"/><numFmt numFmtId="166" formatCode="0.0%;-0.0%;&quot;–&quot;"/></numFmts>'
            .'<fonts count="'.count($fonts).'">'.implode('', $fonts).'</fonts>'
            .'<fills count="'.count($fills).'">'.implode('', $fills).'</fills>'
            .'<borders count="'.count($borders).'">'.implode('', $borders).'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count(self::STYLES).'">'.$xfs.'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'<dxfs count="'.count(self::LOOKS).'">'.implode('', self::LOOKS).'</dxfs>'
            .'</styleSheet>';
    }

    /** "C12" becomes [3, 12] (A = 1). */
    private static function split(string $ref): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
        $c = 0;
        foreach (str_split($m[1]) as $ch) {
            $c = $c * 26 + (ord($ch) - 64);
        }

        return [$c, (int) $m[2]];
    }

    /** 1 becomes A, 27 becomes AA. */
    public static function column(int $index): string
    {
        $name = '';
        for (; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + (($index - 1) % 26)).$name;
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function sheetName(string $name): string
    {
        $name = trim(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $name) ?? '');

        return mb_substr($name !== '' ? $name : 'Sheet1', 0, 31);
    }
}
