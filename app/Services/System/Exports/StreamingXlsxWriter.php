<?php

declare(strict_types=1);

namespace App\Services\System\Exports;

use PhpOffice\PhpSpreadsheet\Shared\{StringHelper};
use RuntimeException;
use Stringable;
use XMLWriter;
use ZipArchive;

/** Bounded XLSX generation. The caller owns the private directory and its exclusive lock. */
final class StreamingXlsxWriter {

    public const MAX_DATA_ROWS = 1048575;
    private const BUFFER_BYTES = 262144;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const ZIP_TIME = 315532800;

    public static function begin(string $directory, array $headers, array $widths = [], int $maxDataRowsPerSheet = self::MAX_DATA_ROWS): array {

        $directory = self::directory($directory);
        if(!$headers || count($headers) > 16384 || $maxDataRowsPerSheet < 1 || $maxDataRowsPerSheet > self::MAX_DATA_ROWS) throw new RuntimeException('xlsx_invalid_layout');
        $headers = array_values($headers);
        foreach($headers as $header) if(!is_string($header) || $header === '') throw new RuntimeException('xlsx_invalid_header');
        foreach($widths as $column => $width) if(!preg_match('/\A[A-Z]{1,3}\z/D', (string) $column) || !is_numeric($width) || !is_finite((float) $width) || $width <= 0 || $width > 255) throw new RuntimeException('xlsx_invalid_width');
        $state = ['v' => 1, 'headers' => $headers, 'widths' => $widths, 'max_rows' => $maxDataRowsPerSheet, 'rows' => 0, 'sheets' => []];
        $state['layout'] = self::layout($state);
        // A failed first checkpoint can leave only uncommitted worksheet files.
        self::removeFutureSheets($directory, 0);
        $state['sheets'][] = self::startSheet($directory, 1, $state);
        return $state;

    }

    /** Returns only after all worksheet bytes belonging to this checkpoint are flushed. */
    public static function append(string $directory, array $state, iterable $rows): array {

        $directory = self::directory($directory);
        self::recover($directory, $state);
        $last = count($state['sheets']) - 1;
        if($state['sheets'][$last]['closed']) throw new RuntimeException('xlsx_state_closed');
        $handle = self::openSheet($directory, $state['sheets'][$last]);
        $buffer = '';
        $letters = self::letters(count($state['headers']));

        try {

            foreach($rows as $row) {

                if(!is_array($row) || count($row) !== count($letters)) throw new RuntimeException('xlsx_invalid_row');
                if($state['sheets'][$last]['rows'] === $state['max_rows']) {

                    self::write($handle, $buffer.self::sheetTail($state['sheets'][$last]['rows'], end($letters)));
                    $buffer = '';
                    $state['sheets'][$last]['offset'] = self::checkpoint($handle);
                    $state['sheets'][$last]['closed'] = true;
                    fclose($handle);
                    $handle = null;
                    $state['sheets'][] = self::startSheet($directory, $last + 2, $state);
                    $last++;
                    $handle = self::openSheet($directory, $state['sheets'][$last]);

                }

                $buffer .= self::rowXml(array_values($row), $state['sheets'][$last]['rows'] + 2, $letters);
                $state['sheets'][$last]['rows']++;
                $state['rows']++;
                if(strlen($buffer) >= self::BUFFER_BYTES) { self::write($handle, $buffer); $buffer = ''; }

            }
            self::write($handle, $buffer);
            $state['sheets'][$last]['offset'] = self::checkpoint($handle);
            return $state;

        }finally {

            if(is_resource($handle)) fclose($handle);

        }

    }

    /** Replays safely after writes completed but the caller's SQL checkpoint did not commit. */
    public static function recover(string $directory, array $state): void {

        $directory = self::directory($directory);
        self::validateState($state);
        foreach($state['sheets'] as $sheet) {

            $path = self::sheetPath($directory, $sheet['index']);
            self::regularFile($path);
            clearstatcache(true, $path);
            if(filesize($path) < $sheet['offset']) throw new RuntimeException('xlsx_artifact_incomplete');
            $handle = fopen($path, 'r+b');
            if($handle === false) throw new RuntimeException('xlsx_storage_unavailable');
            try {

                if(!ftruncate($handle, $sheet['offset'])) throw new RuntimeException('xlsx_storage_unavailable');
                self::checkpoint($handle);

            }finally { fclose($handle); }

        }
        self::removeFutureSheets($directory, count($state['sheets']));

    }

    /** Compression streams files through libzip; it never builds the complete workbook in PHP memory. */
    public static function finish(string $directory, array $state, string $outputPath): array {

        $directory = self::directory($directory);
        self::recover($directory, $state);
        $outputPath = self::outputPath($directory, $outputPath);
        $last = count($state['sheets']) - 1;
        if(!$state['sheets'][$last]['closed']) {

            $handle = self::openSheet($directory, $state['sheets'][$last]);
            try {

                self::write($handle, self::sheetTail($state['sheets'][$last]['rows'], self::column(count($state['headers']))));
                $state['sheets'][$last]['offset'] = self::checkpoint($handle);
                $state['sheets'][$last]['closed'] = true;

            }finally { fclose($handle); }

        }

        $part = $outputPath.'.part';
        if(is_link($part) || is_link($outputPath)) throw new RuntimeException('xlsx_unsafe_path');
        // Finalizing checkpoints have no downloadable artifact yet; reclaim a prior attempt before rebuilding.
        if(is_file($outputPath) && !unlink($outputPath)) throw new RuntimeException('xlsx_storage_unavailable');
        $zip = new ZipArchive;
        if($zip->open($part, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('xlsx_storage_unavailable');
        $opened = true;
        try {

            foreach(self::packageParts($state) as $name => $contents) {

                if(!$zip->addFromString($name, $contents)) throw new RuntimeException('xlsx_storage_unavailable');
                self::zipOptions($zip, $name);

            }
            foreach($state['sheets'] as $sheet) {

                $name = 'xl/worksheets/sheet'.$sheet['index'].'.xml';
                if(!$zip->addFile(self::sheetPath($directory, $sheet['index']), $name)) throw new RuntimeException('xlsx_storage_unavailable');
                self::zipOptions($zip, $name);

            }
            if(!$zip->close()) throw new RuntimeException('xlsx_storage_unavailable');
            $opened = false;
            $handle = fopen($part, 'r+b');
            if($handle === false) throw new RuntimeException('xlsx_storage_unavailable');
            try { self::checkpoint($handle); }finally { fclose($handle); }
            if(!rename($part, $outputPath)) throw new RuntimeException('xlsx_storage_unavailable');
            clearstatcache(true, $outputPath);
            return ['state' => $state, 'bytes' => filesize($outputPath), 'sha256' => hash_file('sha256', $outputPath), 'rows' => $state['rows'], 'sheets' => count($state['sheets'])];

        }finally {

            if($opened) $zip->close();

        }

    }

    private static function startSheet(string $directory, int $index, array $state): array {

        $path = self::sheetPath($directory, $index);
        if(is_link($path)) throw new RuntimeException('xlsx_unsafe_path');
        $handle = fopen($path, 'w+b');
        if($handle === false) throw new RuntimeException('xlsx_storage_unavailable');
        try {

            $writer = new XMLWriter;
            $writer->openMemory();
            $writer->startDocument('1.0', 'UTF-8', 'yes');
            $writer->startElement('worksheet'); $writer->writeAttribute('xmlns', self::NS);
            $writer->startElement('sheetViews'); $writer->startElement('sheetView'); $writer->writeAttribute('workbookViewId', '0');
            $writer->startElement('pane'); foreach(['ySplit'=>'1', 'topLeftCell'=>'A2', 'activePane'=>'bottomLeft', 'state'=>'frozen'] as $key=>$value) $writer->writeAttribute($key,$value);
            $writer->endElement(); $writer->endElement(); $writer->endElement();
            if($state['widths']) {

                $writer->startElement('cols');
                foreach(self::letters(count($state['headers'])) as $position => $letter) {

                    if(!array_key_exists($letter, $state['widths'])) continue;
                    $writer->startElement('col'); foreach(['min'=>$position+1, 'max'=>$position+1, 'width'=>$state['widths'][$letter], 'customWidth'=>'1'] as $key=>$value) $writer->writeAttribute($key,(string)$value);
                    $writer->endElement();

                }
                $writer->endElement();

            }
            $writer->startElement('sheetData');
            $writer->writeRaw("\n");
            self::write($handle, $writer->outputMemory(true));
            self::write($handle, self::rowXml($state['headers'], 1, self::letters(count($state['headers'])), true));
            return ['index' => $index, 'rows' => 0, 'offset' => self::checkpoint($handle), 'closed' => false];

        }finally { fclose($handle); }

    }

    private static function rowXml(array $values, int $number, array $letters, bool $header = false): string {

        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startElement('row'); $writer->writeAttribute('r', (string) $number);
        if($header) { $writer->writeAttribute('ht', '24'); $writer->writeAttribute('customHeight', '1'); }
        foreach($values as $index => $value) {

            if($value !== null && !is_scalar($value) && !$value instanceof Stringable) throw new RuntimeException('xlsx_invalid_cell');
            if(is_float($value) && !is_finite($value)) throw new RuntimeException('xlsx_invalid_cell');
            $text = (string) ($value ?? '');
            if(!mb_check_encoding($text, 'UTF-8')) throw new RuntimeException('xlsx_invalid_utf8');
            if(strlen($text) > 32767 && strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) > 65534) throw new RuntimeException('xlsx_cell_too_long');
            // Protect literal OOXML escape-looking text before encoding real controls.
            $text = preg_replace('/_(x[0-9a-fA-F]{4}_)/', '_x005F_$1', $text);
            $text = StringHelper::controlCharacterPHP2OOXML($text);
            $text = str_replace(["\u{FFFE}", "\u{FFFF}"], ['_xFFFE_', '_xFFFF_'], $text);
            $writer->startElement('c'); $writer->writeAttribute('r', $letters[$index].$number); $writer->writeAttribute('t', 'inlineStr');
            if($header) $writer->writeAttribute('s', '1');
            $writer->startElement('is'); $writer->startElement('t'); $writer->writeAttribute('xml:space', 'preserve'); $writer->text($text);
            $writer->endElement(); $writer->endElement(); $writer->endElement();

        }
        $writer->endElement();
        return $writer->outputMemory(true);

    }

    private static function sheetTail(int $rows, string $lastColumn): string {

        return '</sheetData><autoFilter ref="A1:'.$lastColumn.($rows + 1).'"/></worksheet>';

    }

    private static function packageParts(array $state): array {

        $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><bookViews><workbookView/></bookViews><sheets>';
        $relationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach($state['sheets'] as $sheet) {

            $index = $sheet['index'];
            $types .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbook .= '<sheet name="Clientes '.$index.'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
            $relationships .= '<Relationship Id="rId'.$index.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';

        }
        $relationships .= '<Relationship Id="rIdStyles" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>';
        return [
            '[Content_Types].xml' => $types.'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $workbook.'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $relationships,
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="'.self::NS.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1A1A35"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];

    }

    private static function validateState(array $state): void {

        if(($state['v'] ?? null) !== 1 || !is_array($state['headers'] ?? null) || !$state['headers'] || !array_is_list($state['headers']) || count($state['headers']) > 16384 || !is_array($state['widths'] ?? null)
            || !is_int($state['max_rows'] ?? null) || $state['max_rows'] < 1 || $state['max_rows'] > self::MAX_DATA_ROWS
            || !is_int($state['rows'] ?? null) || $state['rows'] < 0 || empty($state['sheets']) || !is_array($state['sheets']) || !array_is_list($state['sheets'])
            || !is_string($state['layout'] ?? null) || !hash_equals(self::layout($state), $state['layout'])) throw new RuntimeException('xlsx_invalid_state');
        $sum = 0;
        foreach(array_values($state['sheets']) as $position => $sheet) {

            if(!is_array($sheet) || ($sheet['index'] ?? null) !== $position + 1 || !is_int($sheet['rows'] ?? null) || $sheet['rows'] < 0 || $sheet['rows'] > $state['max_rows']
                || !is_int($sheet['offset'] ?? null) || $sheet['offset'] < 1 || !is_bool($sheet['closed'] ?? null)
                || ($position < count($state['sheets']) - 1 && (!$sheet['closed'] || $sheet['rows'] !== $state['max_rows']))) throw new RuntimeException('xlsx_invalid_state');
            $sum += $sheet['rows'];

        }
        if($sum !== $state['rows']) throw new RuntimeException('xlsx_invalid_state');

    }

    /** Retains the completed workbook; the owner must already have committed ready state. */
    public static function removeWorksheets(string $directory): void {

        self::removeFutureSheets(self::directory($directory), 0);

    }

    /** Caller holds its exclusive lock. Other files, including .lock, remain untouched. */
    public static function cleanup(string $directory): void {

        $directory = self::directory($directory);
        self::removeFutureSheets($directory, 0);
        foreach(glob($directory.DIRECTORY_SEPARATOR.'*.xlsx*') ?: [] as $path) {

            if(!preg_match('/\A[A-Za-z0-9_-]+\.xlsx(?:\.part)?\z/D', basename($path))) continue;
            if(is_link($path)) throw new RuntimeException('xlsx_unsafe_path');
            if(!is_file($path) || !unlink($path)) throw new RuntimeException('xlsx_storage_unavailable');

        }

    }

    private static function layout(array $state): string {

        return hash('sha256', json_encode([$state['headers'], $state['widths'], $state['max_rows']], JSON_THROW_ON_ERROR));

    }

    private static function openSheet(string $directory, array $sheet) {

        $path = self::sheetPath($directory, $sheet['index']); self::regularFile($path);
        $handle = fopen($path, 'r+b');
        if($handle === false || fseek($handle, $sheet['offset']) !== 0) { if(is_resource($handle)) fclose($handle); throw new RuntimeException('xlsx_storage_unavailable'); }
        return $handle;

    }

    private static function checkpoint($handle): int {

        if(!fflush($handle) || !fsync($handle)) throw new RuntimeException('xlsx_storage_unavailable');
        $position = ftell($handle);
        if($position === false) throw new RuntimeException('xlsx_storage_unavailable');
        return $position;

    }

    private static function write($handle, string $contents): void {

        for($position = 0, $length = strlen($contents); $position < $length;) {

            $written = fwrite($handle, substr($contents, $position));
            if($written === false || $written === 0) throw new RuntimeException('xlsx_storage_unavailable');
            $position += $written;

        }

    }

    private static function directory(string $directory): string {

        if(is_link($directory) || ($resolved = realpath($directory)) === false || !is_dir($resolved) || !is_writable($resolved)) throw new RuntimeException('xlsx_unsafe_path');
        return $resolved;

    }

    private static function sheetPath(string $directory, int $index): string {

        if($index < 1) throw new RuntimeException('xlsx_invalid_state');
        return $directory.DIRECTORY_SEPARATOR.'sheet-'.$index.'.xml';

    }

    private static function regularFile(string $path): void {

        if(is_link($path) || !is_file($path)) throw new RuntimeException('xlsx_artifact_incomplete');

    }

    private static function removeFutureSheets(string $directory, int $count): void {

        foreach(glob($directory.DIRECTORY_SEPARATOR.'sheet-*.xml') ?: [] as $path) {

            if(!preg_match('/\Asheet-([1-9][0-9]*)\.xml\z/D', basename($path), $match) || (int) $match[1] <= $count) continue;
            if(is_link($path)) throw new RuntimeException('xlsx_unsafe_path');
            if(!is_file($path) || !unlink($path)) throw new RuntimeException('xlsx_storage_unavailable');

        }

    }

    private static function outputPath(string $directory, string $path): string {

        if(realpath(dirname($path)) !== $directory || !preg_match('/\A[A-Za-z0-9_-]+\.xlsx\z/D', basename($path))) throw new RuntimeException('xlsx_unsafe_path');
        return $directory.DIRECTORY_SEPARATOR.basename($path);

    }

    private static function zipOptions(ZipArchive $zip, string $name): void {

        if(!$zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 1) || !$zip->setMtimeName($name, self::ZIP_TIME)) throw new RuntimeException('xlsx_storage_unavailable');

    }

    private static function letters(int $count): array {

        return array_map(self::column(...), range(1, $count));

    }

    private static function column(int $number): string {

        $column = '';
        while($number > 0) { $number--; $column = chr(65 + $number % 26).$column; $number = intdiv($number, 26); }
        return $column;

    }

}
