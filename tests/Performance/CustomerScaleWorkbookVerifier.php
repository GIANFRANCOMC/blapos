<?php

declare(strict_types=1);

namespace Tests\Performance;

use ArrayIterator;
use Generator;
use Iterator;
use IteratorIterator;
use PDO;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Explicit scale evidence, outside the normal suites. Never connects to a database itself.
 * The caller must check its owned tenant/nonce before supplying a PDO or expected rows.
 */
final class CustomerScaleWorkbookVerifier {

    /** The supplied SELECT must return the complete ordered, filtered tenant projection. */
    public static function unbuffered(PDO $pdo, string $sql, array $bindings = [], ?callable $map = null): Generator {

        if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !preg_match('/\ASELECT\s/i', ltrim($sql))) throw new RuntimeException('Expected an owned MySQL SELECT.');
        $buffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $statement = null;
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $statement = $pdo->prepare($sql);
            if($statement === false || !$statement->execute($bindings)) throw new RuntimeException('Could not execute the expected-row query.');
            while(($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                yield $map === null ? array_values($row) : $map($row);
            }
        }finally {
            $statement?->closeCursor();
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }

    }

    /** Compares every cell and its position; only one row and one XML parser are retained. */
    public static function verify(string $path, iterable $expectedRows, array $headers, int $expectedCount, int $maxRowsPerSheet = 1048575): array {

        $started = hrtime(true);
        $memory = memory_get_usage(true);
        $path = realpath($path) ?: throw new RuntimeException('Workbook not found.');
        if(str_contains($path, '#') || !$headers || $expectedCount < 0 || $maxRowsPerSheet < 1 || $maxRowsPerSheet > 1048575) throw new RuntimeException('Invalid verifier input.');
        $expected = self::iterator($expectedRows);
        $expected->rewind();
        $zip = new ZipArchive;
        if($zip->open($path, ZipArchive::RDONLY) !== true) throw new RuntimeException('Workbook ZIP cannot be read.');
        $count = 0;
        $sheets = [];
        $digest = hash_init('sha256');
        try {
            for($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if(preg_match('~\Axl/worksheets/sheet([1-9][0-9]*)\.xml\z~D', $name, $match)) $sheets[(int) $match[1]] = $name;
            }
            ksort($sheets, SORT_NUMERIC);
            $expectedSheets = max(1, (int) ceil($expectedCount / $maxRowsPerSheet));
            if(count($sheets) !== $expectedSheets || array_keys($sheets) !== range(1, $expectedSheets)) throw new RuntimeException('Workbook worksheet count/order differs.');
            foreach($sheets as $number => $name) {
                $reader = new XMLReader;
                $priorErrors = libxml_use_internal_errors(true);
                libxml_clear_errors();
                $rowNumber = 0;
                $dataRows = 0;
                $freeze = false;
                $filter = null;
                $closed = false;
                try {
                    if(!$reader->open('zip://'.$path.'#'.$name, null, LIBXML_NONET | LIBXML_COMPACT)) throw new RuntimeException('Worksheet stream cannot be opened.');
                    $reader->setParserProperty(XMLReader::LOADDTD, false);
                    $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
                    while($reader->read()) {
                        if($reader->nodeType === XMLReader::DOC_TYPE) throw new RuntimeException('Unexpected worksheet DTD.');
                        if($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'worksheet' && $reader->depth === 0) $closed = true;
                        if($reader->nodeType !== XMLReader::ELEMENT) continue;
                        if($reader->localName === 'pane' && $reader->getAttribute('state') === 'frozen' && $reader->getAttribute('topLeftCell') === 'A2' && $reader->getAttribute('ySplit') === '1') $freeze = true;
                        if($reader->localName === 'autoFilter') $filter = $reader->getAttribute('ref');
                        if($reader->localName !== 'row') continue;
                        $rowNumber++;
                        if($reader->getAttribute('r') !== (string) $rowNumber) throw new RuntimeException('Worksheet row sequence differs.');
                        $actual = self::row($reader, $rowNumber, count($headers));
                        if($rowNumber === 1) {
                            if($actual !== array_values($headers)) throw new RuntimeException('Worksheet headings differ.');

                            continue;
                        }
                        if(!$expected->valid()) throw new RuntimeException('Workbook contains an unexpected extra data row.');
                        $wanted = $expected->current();
                        if(!is_array($wanted) || count($wanted) !== count($headers)) throw new RuntimeException('Expected-row projection differs.');
                        $wanted = array_map(static fn($value): string => (string) ($value ?? ''), array_values($wanted));
                        if($actual !== $wanted) {
                            $column = 0;
                            while($column < count($headers) && $actual[$column] === $wanted[$column]) $column++;
                            // Do not put customer PII into a failing diagnostic.
                            throw new RuntimeException('Cell mismatch at data row '.($count + 1).', column '.($column + 1).'.');
                        }
                        $serialized = json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        hash_update($digest, pack('N', strlen($serialized)).$serialized);
                        $count++;
                        $dataRows++;
                        $expected->next();
                    }
                    if(!$closed || libxml_get_errors()) throw new RuntimeException('Worksheet XML is incomplete or invalid.');
                }finally {
                    $reader->close();
                    libxml_clear_errors();
                    libxml_use_internal_errors($priorErrors);
                }
                $expectedSheetRows = min($maxRowsPerSheet, max(0, $expectedCount - ($number - 1) * $maxRowsPerSheet));
                if($rowNumber !== $dataRows + 1 || $dataRows !== $expectedSheetRows || !$freeze || $filter !== 'A1:'.self::column(count($headers)).($dataRows + 1)) throw new RuntimeException('Worksheet layout, count, freeze pane or filter differs.');
            }
            if($expected->valid() || $count !== $expectedCount) throw new RuntimeException('Workbook is missing expected data rows.');

            return ['verified_rows' => $count, 'verified_cells' => $count * count($headers), 'sheets' => count($sheets), 'rows_sha256' => hash_final($digest), 'xlsx_sha256' => hash_file('sha256', $path), 'xlsx_bytes' => filesize($path), 'seconds' => (hrtime(true) - $started) / 1e9, 'memory_growth_bytes' => max(0, memory_get_usage(true) - $memory), 'process_peak_bytes' => memory_get_peak_usage(true)];
        }finally {
            $zip->close();
        }

    }

    private static function row(XMLReader $reader, int $rowNumber, int $columns): array {

        $depth = $reader->depth;
        $values = [];
        $text = '';
        $cell = false;
        while($reader->read()) {
            if($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row' && $reader->depth === $depth) break;
            if($reader->nodeType === XMLReader::ELEMENT) {
                if($reader->localName === 'f') throw new RuntimeException('Export contains a formula.');
                if($reader->localName === 'c') {
                    if($cell || count($values) >= $columns || $reader->getAttribute('t') !== 'inlineStr' || $reader->getAttribute('r') !== self::column(count($values) + 1).$rowNumber) throw new RuntimeException('Worksheet cell type or sequence differs.');
                    $cell = true;
                    $text = '';
                }elseif($reader->localName === 't' && $cell) $text .= $reader->readString();
            }elseif($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'c') {
                if(!$cell) throw new RuntimeException('Unexpected worksheet cell end.');
                // A single pass restores escaped controls and literal _xHHHH_ strings.
                $values[] = preg_replace_callback('/_x([a-fA-F0-9]{4})_/', static fn(array $match): string => mb_chr(hexdec($match[1]), 'UTF-8'), $text);
                $cell = false;
            }
        }
        if($cell || count($values) !== $columns) throw new RuntimeException('Worksheet column count differs.');

        return $values;

    }

    private static function iterator(iterable $rows): Iterator {

        if(is_array($rows)) return new ArrayIterator($rows);

        return $rows instanceof Iterator ? $rows : new IteratorIterator($rows);

    }

    private static function column(int $number): string {

        $column = '';
        while($number > 0) {
            $number--;
            $column = chr(65 + $number % 26).$column;
            $number = intdiv($number, 26);
        }

        return $column;

    }

}
