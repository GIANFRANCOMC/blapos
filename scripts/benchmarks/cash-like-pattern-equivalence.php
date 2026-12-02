<?php

declare(strict_types=1);

/** Opt-in MySQL proof. All SQL data lives in TEMPORARY tables; product mappings are never generated or modified. */
use App\Services\System\Finance\{CashLikePattern};
use Illuminate\Support\Facades\{DB};

$options = getopt("", ["run", "report:"]);
$root = dirname(__DIR__, 2);

if(!isset($options["run"]) || is_file($root."/bootstrap/cache/config.php")) {

    fwrite(STDERR, "Use --run with uncached configuration. Only existing local blapos_testing is permitted.\n");
    exit(1);

}

$reportPath = (string) ($options["report"] ?? $root."/storage/logs/cash-like-pattern-equivalence.json");

$reportDirectory = realpath(dirname($reportPath));
$allowedDirectory = realpath($root."/storage/logs");

if($reportDirectory === false || $allowedDirectory === false || strcasecmp($reportDirectory, $allowedDirectory) !== 0 || !str_ends_with($reportPath, ".json")) {

    fwrite(STDERR, "The JSON report must be directly under storage/logs. No database was connected.\n");
    exit(1);

}

foreach(["APP_ENV" => "testing", "DB_CONNECTION" => "mysql", "DB_DATABASE" => "blapos_testing", "CACHE_DRIVER" => "array", "SESSION_DRIVER" => "array"] as $key => $value) {

    putenv($key."=".$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;

}
require $root."/vendor/autoload.php";

$app = require $root."/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(["database.connections.mysql.url" => null]);
DB::purge("mysql");
$connection = DB::connection();

if($connection->getDatabaseName() !== "blapos_testing" || !in_array((string) $connection->getConfig("host"), ["127.0.0.1", "localhost", "::1"], true)) {

    fwrite(STDERR, "Only existing local blapos_testing is permitted. No SQL was executed.\n");
    exit(1);

}

final class CashLikePatternEquivalence {

    private const TABLES = ["cash_like_proof_ascii", "cash_like_proof_unicode", "cash_like_proof_patterns", "cash_like_proof_samples"];
    private const SOURCES = [
        "UCA400 maxchar FFFF" => "https://github.com/mysql/mysql-server/blob/mysql-8.0.30/strings/ctype-uca.cc#L59-L84",
        "Weight lookup outside maxchar" => "https://github.com/mysql/mysql-server/blob/mysql-8.0.30/strings/ctype-uca.cc#L1735-L1741",
        "Per-codepoint LIKE comparison and wildcard consumption" => "https://github.com/mysql/mysql-server/blob/mysql-8.0.30/strings/ctype-uca.cc#L2016-L2189",
        "Official LIKE per-character contract" => "https://dev.mysql.com/doc/refman/8.0/en/string-comparison-functions.html",
    ];

    private int $checks = 0;

    private function check(bool $condition, string $label): void {

        $this->checks++;

        if(!$condition) throw new RuntimeException($label);

    }

    private function staticMappings(): array {

        $class = new ReflectionClass(CashLikePattern::class);
        $safe = $class->getConstant("ASCII_EQUIVALENTS");
        $unsafe = $class->getConstant("UNSAFE_ASCII_EQUIVALENTS");
        $this->check(is_array($safe) && is_array($unsafe), "The committed mapping tables are unavailable.");
        ksort($safe, SORT_NUMERIC);
        ksort($unsafe, SORT_NUMERIC);

        return [$safe, $unsafe];

    }

    /** SQL oracle for literal codepoints, independent of the committed helper tables. */
    private function literalMatrix(array $safe, array $unsafe): array {

        foreach(array_slice(self::TABLES, 0, 2) as $table) {

            DB::statement("CREATE TEMPORARY TABLE ".$table." (cp INT UNSIGNED PRIMARY KEY, character_value VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL) ENGINE=InnoDB");

        }
        $ascii = [];

        for($code = 0; $code < 128; $code++) $ascii[] = ["cp" => $code, "character_value" => chr($code)];
        DB::table(self::TABLES[0])->insert($ascii);
        $chunk = [];
        $scalars = 0;

        for($code = 0; $code <= 65535; $code++) {

            if($code >= 0xD800 && $code <= 0xDFFF) continue;
            $character = mb_chr($code, "UTF-8");
            $this->check($character !== false, "Invalid BMP scalar.");
            $chunk[] = ["cp" => $code, "character_value" => $character];
            $scalars++;

            if(count($chunk) === 500) {

                DB::table(self::TABLES[1])->insert($chunk);
                $chunk = [];

            }

        }

        if($chunk) DB::table(self::TABLES[1])->insert($chunk);

        // A custom escape before each codepoint makes percent, underscore and the escape itself literal.

        $rows = DB::select("SELECT u.cp,GROUP_CONCAT(DISTINCT CASE WHEN a.cp BETWEEN 65 AND 90 THEN a.cp+32 ELSE a.cp END ORDER BY CASE WHEN a.cp BETWEEN 65 AND 90 THEN a.cp+32 ELSE a.cp END SEPARATOR ',') AS folded_ascii FROM cash_like_proof_unicode u JOIN cash_like_proof_ascii a ON a.character_value LIKE CONCAT('=',u.character_value) COLLATE utf8mb4_unicode_ci ESCAPE '=' GROUP BY u.cp ORDER BY u.cp");

        $expectedSafe = [];
        $expectedUnsafe = [];
        $nonAsciiMatches = 0;

        foreach($rows as $row) {

            $code = (int) $row->cp;
            $codes = array_map("intval", explode(",", $row->folded_ascii));

            if($code < 128) {

                if($code >= 32 && $code <= 126) $this->check($codes === [($code >= 65 && $code <= 90) ? $code + 32 : $code], "Printable ASCII has an unexpected collation equivalence.");

                continue;

            }
            $nonAsciiMatches++;

            if(count($codes) === 1 && $codes[0] >= 32 && $codes[0] <= 126 && !in_array($codes[0], [37, 92, 95], true)) $expectedSafe[$code] = $codes[0];
            else $expectedUnsafe[$code] = true;

        }
        ksort($expectedSafe, SORT_NUMERIC);
        ksort($expectedUnsafe, SORT_NUMERIC);
        $this->check($expectedSafe === $safe, "The committed exact map differs from the exhaustive SQL oracle.");
        $this->check($expectedUnsafe === $unsafe, "The committed unsafe set differs from the exhaustive SQL oracle.");
        $this->check($scalars === 63488, "Incomplete valid-BMP domain.");

        for($code = 0; $code <= 65535; $code++) {

            if($code >= 0xD800 && $code <= 0xDFFF) continue;

            $expected = $code < 128
                ? (($code < 32 || $code === 127 || $code === 92) ? null : "%".chr($code >= 65 && $code <= 90 ? $code + 32 : $code)."%")
                : (isset($expectedSafe[$code]) ? "%".chr($expectedSafe[$code])."%" : (isset($expectedUnsafe[$code]) ? null : false));

            $this->check(CashLikePattern::asciiContains(mb_chr($code, "UTF-8")) === $expected, "The helper classification differs from the literal SQL oracle.");

        }

        $supplementary = [0x10000, 0x10400, 0x1D400, 0x1D41A, 0x1D7CE, 0x1F600, 0x10FFFF];

        foreach($supplementary as $code) {

            $count = (int) DB::selectOne("SELECT COUNT(*) AS n FROM cash_like_proof_ascii a WHERE a.character_value LIKE CONCAT('=',?) COLLATE utf8mb4_unicode_ci ESCAPE '='", [mb_chr($code, "UTF-8")])->n;
            $this->check($count === 0, "Unexpected supplementary/ASCII literal equivalence.");

        }

        return ["valid_bmp_scalars" => $scalars, "ascii_values" => 128, "literal_comparisons" => $scalars * 128, "unicode_with_ascii_equivalent" => $nonAsciiMatches,
            "exact_map_entries" => count($safe), "unsafe_entries" => count($unsafe), "map_differences" => 0, "supplementary_spot_comparisons" => count($supplementary) * 128,
            "supplementary_coverage" => "Seven scalar spot checks supplement the pinned MySQL UCA400 source proof: maxchar FFFF, null weight outside it, then literal codepoint inequality against ASCII. This is not an exhaustive SQL scan of supplementary scalars."];

    }

    private function contextualMatrix(array $safe): array {

        DB::statement("CREATE TEMPORARY TABLE cash_like_proof_patterns (id INT PRIMARY KEY, original_pattern VARCHAR(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL, ascii_pattern VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NULL, pattern_mode VARCHAR(12) CHARACTER SET ascii NOT NULL) ENGINE=InnoDB");
        DB::statement("CREATE TEMPORARY TABLE cash_like_proof_samples (id INT PRIMARY KEY, original_value VARCHAR(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, ascii_value VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NULL) ENGINE=InnoDB");
        $patterns = [];
        $modes = ["exact" => 0, "impossible" => 0, "original" => 0];
        $patternId = 0;
        $append = static function(string $term) use (&$patterns, &$modes, &$patternId): void {

            $mapped = CashLikePattern::asciiContains($term);
            $mode = is_string($mapped) ? "exact" : ($mapped === false ? "impossible" : "original");
            $modes[$mode]++;
            $patterns[] = ["id" => ++$patternId, "original_pattern" => "%".$term."%", "ascii_pattern" => is_string($mapped) ? $mapped : null, "pattern_mode" => $mode];

            if(count($patterns) === 500) {

                DB::table(self::TABLES[2])->insert($patterns);
                $patterns = [];

            }

        };

        for($code = 0; $code <= 65535; $code++) {

            if($code >= 0xD800 && $code <= 0xDFFF) continue;
            $append("A".mb_chr($code, "UTF-8")."B");

        }

        foreach($safe as $code => $target) {

            $character = mb_chr($code, "UTF-8");

            foreach([$character."%_", "_%".$character, "x_".$character."%y"] as $term) $append($term);

        }
        $selected = ["café", "CAFÉ", "José", "NIÑO", "Straße", "ß", "Æ", "ﬁ", "Kelvin", "İstanbul", "cafe\u{0301}", "\u{0301}", "漢", "😀", "１００％", "＿", "＼", "abc\\", "A".chr(0)."B", "", "0"];

        $classification = [];

        foreach($selected as $term) {

            $append($term);
            $classification[$term] = CashLikePattern::asciiContains($term);

        }
        $this->check(CashLikePattern::asciiContains("\xC3\x28") === null, "Invalid UTF-8 must retain the original path.");

        if($patterns) DB::table(self::TABLES[2])->insert($patterns);

        $samples = [];
        $sampleId = 0;

        for($code = 0; $code < 128; $code++) {

            foreach([chr($code), "A".chr($code)."B"] as $value) $samples[] = ["id" => ++$sampleId, "original_value" => $value, "ascii_value" => strtr($value, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")];

        }

        foreach(["Cafe", "CAFE", "JOSE", "NINO", "strasse", "ss", "ae", "fi", "Kelvin", "Istanbul", "100%", "100XYZ", "_", "X", "\\", "abc%", "abcX", "cafe".chr(0), "before cafe after", "AxBy", "A B", null] as $value) {

            $samples[] = ["id" => ++$sampleId, "original_value" => $value, "ascii_value" => $value === null ? null : strtr($value, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")];

        }
        DB::table(self::TABLES[3])->insert($samples);

        $result = DB::selectOne("SELECT COUNT(*) AS comparisons,SUM(CASE WHEN COALESCE(s.original_value LIKE p.original_pattern COLLATE utf8mb4_unicode_ci,0) <> CASE WHEN p.pattern_mode='exact' THEN COALESCE(s.ascii_value LIKE p.ascii_pattern COLLATE ascii_bin,0) ELSE 0 END THEN 1 ELSE 0 END) AS differences FROM cash_like_proof_patterns p JOIN cash_like_proof_samples s ON 1=1 WHERE p.pattern_mode <> 'original'");
        $this->check((int) $result->differences === 0, "Contextual LIKE truth differs from the original.");

        $long = "LONG_PREFIX_MATCH ".str_repeat("x", 60000)." TAIL CAFE JOSE NINO";
        $longChecks = 0;

        foreach($selected as $term) {

            $mapped = CashLikePattern::asciiContains($term);

            if($mapped === null) continue;
            $actual = $mapped === false ? 0 : (int) DB::selectOne("SELECT CONVERT(? USING ascii) COLLATE ascii_bin LIKE CONVERT(? USING ascii) COLLATE ascii_bin AS matched", [strtr($long, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), $mapped])->matched;
            $expected = (int) DB::selectOne("SELECT CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci AS matched", [$long, "%".$term."%"])->matched;
            $this->check($actual === $expected, "Complete long-note LIKE differs from the original.");
            $longChecks++;

        }

        return ["bmp_contexts" => 63488, "pattern_count" => $patternId, "sample_count" => $sampleId, "pattern_modes" => $modes,
            "contextual_comparisons" => (int) $result->comparisons, "differences" => (int) $result->differences,
            "long_note_bytes" => strlen($long), "long_note_comparisons" => $longChecks, "invalid_utf8_original" => true,
            "classification" => $classification, "coverage" => "All valid BMP scalars appear in A<scalar>B contexts, plus wildcard contexts for all exact-map entries and selected words. Optimized and impossible patterns are compared with the original LIKE against ASCII/NULL samples. Original-path cases are not claimed as optimized comparisons."];

    }

    public function run(): array {

        $started = microtime(true);
        [$safe, $unsafe] = $this->staticMappings();
        $literal = $this->literalMatrix($safe, $unsafe);
        $context = $this->contextualMatrix($safe);

        return ["result" => "PASS", "checks" => $this->checks, "literal_matrix" => $literal, "context_matrix" => $context,
            "map_sha256" => hash("sha256", json_encode(["safe" => $safe, "unsafe" => $unsafe], JSON_THROW_ON_ERROR)),
            "elapsed_seconds" => round(microtime(true) - $started, 3), "sources" => self::SOURCES,
            "methodology" => "Independent SQL derives an oracle for the committed static dictionaries and original LIKE results. It never writes a product map, creates a permanent table or touches operational rows. This semantic proof is not a service/API latency or concurrency benchmark."];

    }

    public static function cleanup(): void {

        foreach(self::TABLES as $table) DB::statement("DROP TEMPORARY TABLE IF EXISTS ".$table);

    }

}

$report = ["recorded_at" => gmdate(DATE_ATOM), "database" => $connection->getDatabaseName(),
    "helper_source_sha256" => hash_file("sha256", $root."/app/Services/System/Finance/CashLikePattern.php"),
    "proof_source_sha256" => hash_file("sha256", __FILE__)];

$failed = false;
$connection->beginTransaction();

try {

    $report["mysql_version"] = DB::selectOne("SELECT VERSION() AS version")->version;
    $report += (new CashLikePatternEquivalence)->run();

}catch(Throwable $exception) {

    $failed = true;
    $report += ["result" => "FAIL", "error" => get_class($exception).": ".$exception->getMessage()];

}finally {

    CashLikePatternEquivalence::cleanup();

    while($connection->transactionLevel() > 0) $connection->rollBack();
    $report["temporary_tables_dropped"] = true;
    $report["rolled_back"] = true;

}
$encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;

$written = file_put_contents($reportPath, $encoded, LOCK_EX);

if($written === false || $written !== strlen($encoded)) throw new RuntimeException("The semantic proof report could not be written.");
fwrite(STDOUT, $encoded);
exit($failed ? 1 : 0);
