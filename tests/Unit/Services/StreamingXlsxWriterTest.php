<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\System\Exports\{StreamingXlsxWriter};
use DOMDocument;
use DOMXPath;
use PhpOffice\PhpSpreadsheet\{IOFactory};
use PhpOffice\PhpSpreadsheet\Cell\{DataType};
use PHPUnit\Framework\{TestCase};
use RuntimeException;
use ZipArchive;

final class StreamingXlsxWriterTest extends TestCase {

    private string $directory;

    protected function setUp(): void {

        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'blapos-streaming-xlsx-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->directory, 0700));

    }

    protected function tearDown(): void {

        if(is_dir($this->directory)) {

            foreach(array_merge(glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [], [$this->directory.DIRECTORY_SEPARATOR.'.lock']) as $file) if(is_file($file) || is_link($file)) unlink($file);
            rmdir($this->directory);

        }
        parent::tearDown();

    }

    public function test_real_xlsx_preserves_unicode_zeros_whitespace_dates_and_formula_like_text(): void {

        $headers = ['Tipo', 'Documento', 'Nombre', 'Correo', 'Celular', 'Género', 'Nacimiento', 'Estado'];
        $state = StreamingXlsxWriter::begin($this->directory, $headers, ['A' => 23, 'C' => 38]);
        $row = ['DNI', '00000031', ' Ágata Ñandú 李 😀 ', '=HYPERLINK("https://example.invalid")', '+900000031', '', '1990-04-15', 'Activo'];
        $state = StreamingXlsxWriter::append($this->directory, $state, [$row]);
        $result = StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        self::assertSame(1, $result['rows']);
        self::assertSame(1, $result['sheets']);
        self::assertSame(filesize($this->directory.'/customers.xlsx'), $result['bytes']);
        self::assertSame(hash_file('sha256', $this->directory.'/customers.xlsx'), $result['sha256']);
        $book = IOFactory::load($this->directory.'/customers.xlsx');
        try {

            self::assertSame([$headers, $row], $book->getActiveSheet()->toArray(null, false, false, false));
            self::assertSame(DataType::TYPE_INLINE, $book->getActiveSheet()->getCell('B2')->getDataType());
            self::assertSame(DataType::TYPE_INLINE, $book->getActiveSheet()->getCell('D2')->getDataType());
            self::assertSame('A2', $book->getActiveSheet()->getFreezePane());
            self::assertSame('A1:H2', $book->getActiveSheet()->getAutoFilter()->getRange());
            self::assertSame('FF1A1A35', $book->getActiveSheet()->getStyle('A1')->getFill()->getStartColor()->getARGB());

        }finally { $book->disconnectWorksheets(); }
        $sheet = $this->zipPart('xl/worksheets/sheet1.xml');
        self::assertStringNotContainsString('<f', $sheet);
        self::assertStringNotContainsString('sharedStrings', $this->zipPart('[Content_Types].xml'));

    }

    public function test_rotation_restarts_the_header_and_uses_a_real_workbook_relationship_for_every_sheet(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Código', 'Nombre'], ['A' => 22], 2);
        $rows = [['01', 'Uno'], ['02', 'Dos'], ['03', 'Tres'], ['04', 'Cuatro'], ['05', 'Cinco']];
        $state = StreamingXlsxWriter::append($this->directory, $state, $rows);
        self::assertSame(5, $state['rows']);
        self::assertSame([2, 2, 1], array_column($state['sheets'], 'rows'));
        self::assertSame([true, true, false], array_column($state['sheets'], 'closed'));
        StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        $book = IOFactory::load($this->directory.'/customers.xlsx');
        try {

            self::assertSame(['Clientes 1', 'Clientes 2', 'Clientes 3'], $book->getSheetNames());
            foreach([0 => array_slice($rows, 0, 2), 1 => array_slice($rows, 2, 2), 2 => array_slice($rows, 4)] as $index => $batch) {

                self::assertSame([['Código', 'Nombre'], ...$batch], $book->getSheet($index)->toArray(null, false, false, false));
                self::assertSame('A2', $book->getSheet($index)->getFreezePane());

            }

        }finally { $book->disconnectWorksheets(); }

    }

    public function test_recovery_discards_uncommitted_rows_and_future_sheets_and_replays_the_original_checkpoint(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Documento'], [], 2);
        $checkpoint = StreamingXlsxWriter::append($this->directory, $state, [['01']]);
        StreamingXlsxWriter::append($this->directory, $checkpoint, [['uncommitted-2'], ['uncommitted-3'], ['uncommitted-4']]);
        self::assertFileExists($this->directory.'/sheet-2.xml');
        file_put_contents($this->directory.'/keep.txt', 'Keep this unrelated file.');
        StreamingXlsxWriter::recover($this->directory, $checkpoint);
        self::assertFileDoesNotExist($this->directory.'/sheet-2.xml');
        self::assertSame($checkpoint['sheets'][0]['offset'], filesize($this->directory.'/sheet-1.xml'));
        $state = StreamingXlsxWriter::append($this->directory, $checkpoint, [['02'], ['03']]);
        StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        $book = IOFactory::load($this->directory.'/customers.xlsx');
        try {

            self::assertSame([['Documento'], ['01'], ['02']], $book->getSheet(0)->toArray(null, false, false, false));
            self::assertSame([['Documento'], ['03']], $book->getSheet(1)->toArray(null, false, false, false));

        }finally { $book->disconnectWorksheets(); }
        self::assertSame('Keep this unrelated file.', file_get_contents($this->directory.'/keep.txt'));

    }

    public function test_finish_is_idempotent_even_when_the_sql_ready_checkpoint_did_not_commit(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        $state = StreamingXlsxWriter::append($this->directory, $state, [['Ágata'], ['Beta']]);
        $first = StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        $second = StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        self::assertSame($first, $second);
        $third = StreamingXlsxWriter::finish($this->directory, $second['state'], $this->directory.'/customers.xlsx');
        self::assertSame($first, $third);
        self::assertSame(1, substr_count($this->zipPart('xl/worksheets/sheet1.xml'), '</worksheet>'));

    }

    public function test_header_only_export_is_a_valid_xlsx_and_real_controls_use_ooxml_escaping(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        $book = IOFactory::load($this->directory.'/customers.xlsx');
        try { self::assertSame([['Nombre']], $book->getActiveSheet()->toArray(null, false, false, false)); }finally { $book->disconnectWorksheets(); }

        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        $state = StreamingXlsxWriter::append($this->directory, $state, [["A\x01B\r\nC\tD"], ['literal _x0001_']]);
        StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        $xml = $this->zipPart('xl/worksheets/sheet1.xml');
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($xml));
        $xpath = new DOMXPath($document); $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        self::assertSame("A_x0001_B\r\nC\tD", $xpath->evaluate('string(//s:c[@r="A2"]/s:is/s:t)'));
        self::assertSame('literal _x005F_x0001_', $xpath->evaluate('string(//s:c[@r="A3"]/s:is/s:t)'));

    }

    public function test_missing_committed_bytes_invalid_layout_and_output_outside_the_job_are_rejected(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        file_put_contents($this->directory.'/sheet-1.xml', 'short');
        try { StreamingXlsxWriter::recover($this->directory, $state); self::fail('A committed file cannot be shorter than its checkpoint.'); }catch(RuntimeException $failure) { self::assertSame('xlsx_artifact_incomplete', $failure->getMessage()); }
        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        try { StreamingXlsxWriter::finish($this->directory, $state, dirname($this->directory).'/outside.xlsx'); self::fail('An output path must remain in the owned job.'); }catch(RuntimeException $failure) { self::assertSame('xlsx_unsafe_path', $failure->getMessage()); }
        $state['rows'] = 1;
        try { StreamingXlsxWriter::recover($this->directory, $state); self::fail('State must account for each worksheet row.'); }catch(RuntimeException $failure) { self::assertSame('xlsx_invalid_state', $failure->getMessage()); }
        foreach([0, 1048576] as $limit) {

            try { StreamingXlsxWriter::begin($this->directory, ['Nombre'], [], $limit); self::fail('The Excel sheet limit cannot be exceeded.'); }catch(RuntimeException $failure) { self::assertSame('xlsx_invalid_layout', $failure->getMessage()); }

        }

    }

    public function test_an_incomplete_append_can_be_retried_and_cleanup_preserves_the_owners_lock(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Nombre']);
        try { StreamingXlsxWriter::append($this->directory, $state, [['Primera'], [['invalid-object']]]); self::fail('Invalid cells must fail, not silently coerce.'); }catch(RuntimeException $failure) { self::assertSame('xlsx_invalid_cell', $failure->getMessage()); }
        $state = StreamingXlsxWriter::append($this->directory, $state, [['Correcta']]);
        StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        file_put_contents($this->directory.'/.lock', 'lock');
        file_put_contents($this->directory.'/keep.txt', 'keep');
        StreamingXlsxWriter::removeWorksheets($this->directory);
        self::assertFileDoesNotExist($this->directory.'/sheet-1.xml');
        self::assertFileExists($this->directory.'/customers.xlsx');
        StreamingXlsxWriter::cleanup($this->directory);
        self::assertFileDoesNotExist($this->directory.'/customers.xlsx');
        self::assertFileExists($this->directory.'/.lock');
        self::assertFileExists($this->directory.'/keep.txt');

    }

    public function test_a_large_generator_keeps_memory_bounded_and_writes_every_row(): void {

        $state = StreamingXlsxWriter::begin($this->directory, ['Código', 'Nombre']);
        $before = memory_get_usage(true);
        $generator = static function(): \Generator { for($index = 1; $index <= 50000; $index++) yield [str_pad((string) $index, 8, '0', STR_PAD_LEFT), 'Cliente '.$index]; };
        $state = StreamingXlsxWriter::append($this->directory, $state, $generator());
        self::assertSame(50000, $state['rows']);
        self::assertLessThan(12 * 1024 * 1024, memory_get_usage(true) - $before);
        $result = StreamingXlsxWriter::finish($this->directory, $state, $this->directory.'/customers.xlsx');
        self::assertGreaterThan(100000, $result['bytes']);
        $zip = new ZipArchive; self::assertTrue($zip->open($this->directory.'/customers.xlsx') === true);
        try {

            $stream = $zip->getStream('xl/worksheets/sheet1.xml');
            self::assertIsResource($stream); $rows = 0; $tail = '';
            while(!feof($stream)) { $chunk = $tail.fread($stream, 65536); $rows += substr_count($chunk, '<row '); $tail = substr($chunk, -4); }
            fclose($stream);
            self::assertSame(50001, $rows);

        }finally { $zip->close(); }

    }

    private function zipPart(string $name): string {

        $zip = new ZipArchive;
        self::assertTrue($zip->open($this->directory.'/customers.xlsx') === true);
        try { $data = $zip->getFromName($name); self::assertIsString($data); return $data; }finally { $zip->close(); }

    }

}
