<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\System\Exports\{StreamingXlsxWriter};
use PHPUnit\Framework\{TestCase};
use RuntimeException;
use Tests\Performance\{CustomerScaleWorkbookVerifier};

final class CustomerScaleWorkbookVerifierTest extends TestCase {

    public function test_streaming_verifier_compares_all_cells_and_rotated_sheets_with_controls(): void {

        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'blapos-xlsx-verifier-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($directory, 0700));
        try {
            $headers = ['Código', 'Nombre'];
            $rows = [['00001', 'Ágata 李 😀'], ['=1+1', "Original _x0001_ / actual \x01"], ['', " A\r\nB\tC "]];
            $state = StreamingXlsxWriter::begin($directory, $headers, [], 2);
            $state = StreamingXlsxWriter::append($directory, $state, $rows);
            StreamingXlsxWriter::finish($directory, $state, $directory.'/customers.xlsx');
            $generator = (static function() use ($rows) { foreach($rows as $row) yield $row; })();
            $result = CustomerScaleWorkbookVerifier::verify($directory.'/customers.xlsx', $generator, $headers, 3, 2);
            self::assertSame(3, $result['verified_rows']);
            self::assertSame(6, $result['verified_cells']);
            self::assertSame(2, $result['sheets']);
            self::assertSame(hash_file('sha256', $directory.'/customers.xlsx'), $result['xlsx_sha256']);
            self::assertLessThan(2 * 1024 ** 2, $result['memory_growth_bytes']);
            try {
                CustomerScaleWorkbookVerifier::verify($directory.'/customers.xlsx', [['00001', 'Different']], $headers, 3, 2);
                self::fail('A mismatched cell must be rejected.');
            }catch(RuntimeException $exception) { self::assertSame('Cell mismatch at data row 1, column 2.', $exception->getMessage()); }
        }finally {
            foreach(glob($directory.'/*') ?: [] as $path) unlink($path);
            rmdir($directory);
        }

    }

    public function test_streaming_verifier_accepts_a_header_only_workbook(): void {

        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'blapos-xlsx-verifier-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($directory, 0700));
        try {
            $state = StreamingXlsxWriter::begin($directory, ['Código']);
            StreamingXlsxWriter::finish($directory, $state, $directory.'/customers.xlsx');
            $result = CustomerScaleWorkbookVerifier::verify($directory.'/customers.xlsx', [], ['Código'], 0);
            self::assertSame(0, $result['verified_rows']);
            self::assertSame(1, $result['sheets']);
        }finally {
            foreach(glob($directory.'/*') ?: [] as $path) unlink($path);
            rmdir($directory);
        }

    }

}
