<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Platform\HttpErrors\{HttpErrorCsvDownloadResponse, HttpErrorCsvFile, HttpErrorExportFailure};
use Illuminate\Support\{Str};
use PHPUnit\Framework\Attributes\{DataProvider};
use Tests\{TestCase};
use Symfony\Component\HttpFoundation\{Request};

final class PlatformHttpErrorCsvFileTest extends TestCase {

    private string $directory;

    protected function setUp(): void {

        parent::setUp();
        $this->directory = storage_path("framework/testing/http-error-csv-".Str::uuid());
        config(["http-error-exports.path" => $this->directory]);

    }

    protected function tearDown(): void {

        foreach(glob($this->directory.DIRECTORY_SEPARATOR."*") ?: [] as $path) if(is_file($path)) unlink($path);
        if(is_dir($this->directory)) rmdir($this->directory);
        parent::tearDown();

    }

    public static function formulaCells(): array {

        return ["equals" => ["=1+1"], "plus" => ["+SUM(1;2)"], "minus" => ["-2+3"], "at" => ["@SUM(A1)"],
            "tab" => ["\ttexto"], "return" => ["\rtexto"], "newline" => ["\ntexto"], "space formula" => ["  =cmd"],
            "unicode space" => ["\u{00A0}\u{2003}=x"], "format control" => ["\u{200B}=x"], "null prefix" => ["\0=x"]];

    }

    #[DataProvider("formulaCells")]
    public function test_spreadsheet_formulas_are_neutralized_without_destroying_the_text(string $text): void {

        $this->assertSame("'".$text, HttpErrorCsvFile::safeCell($text));

    }

    public function test_csv_round_trips_unicode_quotes_semicolons_and_multiline_text(): void {

        $files = new HttpErrorCsvFile;
        $uuid = (string) Str::uuid();
        $handle = $files->acquire($uuid);

        try {

            $files->recover($handle, 0);
            $files->begin($handle);
            $record = $this->record(["route_name" => "Árbol; 中文 \"café\"\nsegunda línea", "route_template" => "=1+1"]);
            $bytes = $files->append($handle, [$record], null, "America/Lima", 10000);
            $this->assertSame($bytes, filesize($files->path($uuid)));
            $content = file_get_contents($files->path($uuid));
            $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
            $this->assertStringEndsWith("\r\n", $content);
            $reader = fopen("php://temp", "w+b");
            fwrite($reader, substr($content, 3)); rewind($reader);
            $this->assertSame(HttpErrorCsvFile::HEADERS, fgetcsv($reader, 0, ";", '"', ""));
            $row = fgetcsv($reader, 0, ";", '"', "");
            fclose($reader);
            $this->assertCount(11, $row);
            $this->assertSame("central", $row[0]);
            $this->assertSame("2026-12-01 15:12:13.123456 UTC", $row[3]);
            $this->assertSame("2026-12-01 10:12:13.123456 America/Lima", $row[4]);
            $this->assertSame($record["route_name"], $row[6]);
            $this->assertSame("'=1+1", $row[7]);
            $this->assertSame("", $row[8]);

        }finally { $files->close($handle); }

    }

    public function test_retry_discards_only_uncommitted_tail_and_keeps_lock_stable_through_rename(): void {

        $files = new HttpErrorCsvFile;
        $uuid = (string) Str::uuid();
        $handle = $files->acquire($uuid);
        $files->recover($handle, 0);
        $files->begin($handle);
        $offset = $files->checkpoint($handle);
        fwrite($handle, "uncommitted-tail");
        $files->close($handle);
        $handle = $files->acquire($uuid);

        try {

            $files->recover($handle, $offset);
            clearstatcache(true, $files->path($uuid));
            $this->assertSame($offset, filesize($files->path($uuid)));
            $files->publish($uuid, $handle);
            $this->assertFileExists($files->path($uuid, true));
            $other = new HttpErrorCsvFile;
            $this->assertNull($other->acquire($uuid));
            $this->assertFalse($other->remove($uuid));

        }finally { $files->close($handle); }

        $handle = $files->acquire($uuid);
        $files->recover($handle, $offset);
        $this->assertSame($offset, $files->checkpoint($handle));
        $files->close($handle);
        $this->assertTrue($files->remove($uuid));
        $files->forgetLock($uuid);
        $this->assertFileDoesNotExist($files->lockPath($uuid));

    }

    public function test_missing_confirmed_bytes_fail_instead_of_silently_truncating_the_export(): void {

        $files = new HttpErrorCsvFile;
        $handle = $files->acquire((string) Str::uuid());
        $this->expectException(HttpErrorExportFailure::class);
        $this->expectExceptionMessage("artifact_incomplete");

        try { $files->recover($handle, 500); }finally { $files->close($handle); }

    }

    public function test_size_limit_is_a_failure_not_a_successfully_truncated_csv(): void {

        $files = new HttpErrorCsvFile;
        $handle = $files->acquire((string) Str::uuid());
        $files->recover($handle, 0);
        $files->begin($handle);
        $this->expectException(HttpErrorExportFailure::class);
        $this->expectExceptionMessage("size_limit");

        try { $files->append($handle, [$this->record()], null, "America/Lima", 10); }finally { $files->close($handle); }

    }

    public function test_artifact_paths_cannot_be_selected_by_the_client(): void {

        $this->expectException(HttpErrorExportFailure::class);
        (new HttpErrorCsvFile)->path("../../credentials");

    }

    public function test_native_head_response_keeps_the_artifact_locked_until_send_finishes(): void {

        [$files, $uuid] = $this->readyArtifact();
        $response = new HttpErrorCsvDownloadResponse($files->path($uuid, true), $files->acquireDownloadLock($uuid));
        $this->assertFalse($files->remove($uuid));
        $response->prepare(Request::create("/download", "HEAD"));
        ob_start();
        try { $response->sendContent(); $body = ob_get_contents(); }finally { ob_end_clean(); }
        $this->assertSame("", $body);
        $this->assertTrue($files->remove($uuid));

    }

    public function test_native_range_response_releases_the_shared_lock_after_streaming_only_requested_bytes(): void {

        [$files, $uuid] = $this->readyArtifact();
        $expected = substr(file_get_contents($files->path($uuid, true)), 3, 13);
        $response = new HttpErrorCsvDownloadResponse($files->path($uuid, true), $files->acquireDownloadLock($uuid));
        $response->prepare(Request::create("/download", "GET", [], [], [], ["HTTP_RANGE" => "bytes=3-15"]));
        $this->assertSame(206, $response->getStatusCode());
        $this->assertFalse($files->remove($uuid));
        ob_start();
        try { $response->sendContent(); $body = ob_get_contents(); }finally { ob_end_clean(); }
        $this->assertSame($expected, $body);
        $this->assertTrue($files->remove($uuid));

    }

    public function test_abandoned_native_response_releases_its_shared_lock_on_destruction(): void {

        [$files, $uuid] = $this->readyArtifact();
        $response = new HttpErrorCsvDownloadResponse($files->path($uuid, true), $files->acquireDownloadLock($uuid));
        $this->assertFalse($files->remove($uuid));
        unset($response);
        $this->assertTrue($files->remove($uuid));

    }

    private function readyArtifact(): array {

        $files = new HttpErrorCsvFile;
        $uuid = (string) Str::uuid();
        $handle = $files->acquire($uuid);
        $files->recover($handle, 0);
        $files->begin($handle);
        $files->append($handle, [$this->record()], null, "America/Lima", 10000);
        $files->publish($uuid, $handle);
        $files->close($handle);

        return [$files, $uuid];

    }

    private function record(array $overrides = []): array {

        return $overrides + ["uuid" => (string) Str::uuid(), "status" => 500, "occurred_at" => "2026-12-01T15:12:13.123456Z", "method" => "GET",
            "route_name" => null, "route_template" => "/products/{id}", "exception_class" => null, "source_file" => "app/Test.php", "source_line" => 25];

    }

}
