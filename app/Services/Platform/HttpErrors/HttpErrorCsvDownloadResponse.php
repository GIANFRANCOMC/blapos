<?php

declare(strict_types=1);

namespace App\Services\Platform\HttpErrors;

use Symfony\Component\HttpFoundation\{BinaryFileResponse};

/** Retain the stable shared lock through native streaming, including HEAD, Range and aborted sends. */
final class HttpErrorCsvDownloadResponse extends BinaryFileResponse {

    private mixed $artifactLock = null;

    public function __construct(string $path, $lock) {

        parent::__construct($path, 200, ["Content-Type" => "text/csv; charset=UTF-8", "X-Content-Type-Options" => "nosniff"], false);
        $this->artifactLock = $lock;

    }

    public function sendContent(): static {

        try {

            return parent::sendContent();

        }finally {

            $this->releaseLock();

        }

    }

    public function __destruct() {

        $this->releaseLock();

    }

    private function releaseLock(): void {

        HttpErrorCsvFile::releaseDownloadLock($this->artifactLock);
        $this->artifactLock = null;

    }

}
